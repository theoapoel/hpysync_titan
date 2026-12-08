<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\StockRequest;
use App\Services\ErpNextService;
use Illuminate\Http\Request;

/**
 * API untuk aplikasi tablet Kitchen Monitor.
 * Autentikasi via header X-API-KEY / X-API-SECRET (middleware mobile.api).
 */
class KitchenApiController extends Controller
{
    public function index()
    {
        $this->activateScheduledOrders();

        $orders = DeliveryOrder::with([
            'customer:id,name,phone',
            'creator:id,name',
            'shipments:id,delivery_order_id,sequence,recipient_phone,shipping_address',
            'items:id,delivery_order_id,product_name,product_sku,qty',
        ])
            ->whereIn('kitchen_status', ['pending', 'preparing', 'ready'])
            ->whereIn('status', ['confirmed', 'delivering', 'completed'])
            ->orderBy('delivery_date')
            ->orderBy('created_at')
            ->get()
            ->map(fn ($o) => [
                'id' => $o->id,
                'type' => 'delivery',
                'doc_no' => $o->order_no,
                'party' => $o->customer?->name ?? '-',
                'created_by' => $o->creator?->name,
                'destinations' => $this->tujuanKirim($o),
                'delivery_date' => $o->delivery_date?->format('Y-m-d'),
                'kitchen_status' => $o->kitchen_status,
                'kitchen_started_at' => $o->kitchen_started_at?->toIso8601String(),
                'kitchen_ready_at' => $o->kitchen_ready_at?->toIso8601String(),
                'created_at' => $o->created_at?->toIso8601String(),
                'notes' => $o->notes,
                'items' => $o->items->map(fn ($i) => [
                    'name' => $i->product_name,
                    'sku' => $i->product_sku,
                    'qty' => (float) $i->qty,
                ])->values(),
            ]);

        $stockRequests = StockRequest::with(['requester:id,name', 'items:id,stock_request_id,item_name,item_code,qty,uom,notes'])
            ->whereIn('kitchen_status', ['requested', 'preparing', 'done'])
            ->untukDapur()
            ->where(fn ($q) => $this->hanyaHariIni($q))
            ->orderBy('needed_date')
            ->orderBy('created_at')
            ->get();

        // Khusus Antrian: tanggal + jam butuh terlama di atas. Diproses & Selesai tidak berubah.
        [$antrian, $lainnya] = $stockRequests->partition(fn ($sr) => $sr->kitchen_status === 'requested');

        $stockRequests = $antrian->sortBy(fn ($sr) => $sr->urutanAntrian())
            ->concat($lainnya)
            ->values()
            ->map(fn ($sr) => [
                'id' => $sr->id,
                'type' => 'fg_request',
                'source' => $sr->isKasir() ? 'kasir' : ($sr->delivery_order_id ? 'delivery_order' : 'manual'),
                'doc_no' => $sr->request_no,
                'party' => $sr->requester?->name ?? '-',
                'created_by' => $sr->requester?->name,
                'needed_date' => $sr->needed_date?->format('Y-m-d'),
                'needed_time' => $sr->needed_time,
                'kitchen_status' => $sr->kitchen_status,
                'kitchen_started_at' => $sr->kitchen_started_at?->toIso8601String(),
                'kitchen_done_at' => $sr->kitchen_done_at?->toIso8601String(),
                'created_at' => $sr->created_at?->toIso8601String(),
                'notes' => $sr->notes,
                'items' => $sr->items->map(fn ($i) => [
                    'name' => $i->item_name,
                    'code' => $i->item_code,
                    'qty' => (float) $i->qty,
                    'uom' => $i->uom,
                    'notes' => $i->notes,
                ])->values(),
            ]);

        return response()->json([
            'success' => true,
            'server_time' => now()->toIso8601String(),
            'delivery_orders' => $orders,
            'stock_requests' => $stockRequests,
        ]);
    }

    public function poll()
    {
        $activated = $this->activateScheduledOrders();

        $counts = DeliveryOrder::whereIn('kitchen_status', ['pending', 'preparing', 'ready'])
            ->whereIn('status', ['confirmed', 'delivering', 'completed'])
            ->selectRaw('kitchen_status, count(*) as cnt')
            ->groupBy('kitchen_status')
            ->pluck('cnt', 'kitchen_status');

        $srCounts = StockRequest::whereIn('kitchen_status', ['requested', 'preparing', 'done'])
            ->untukDapur()
            ->where(fn ($q) => $this->hanyaHariIni($q))
            ->selectRaw('kitchen_status, count(*) as total')
            ->groupBy('kitchen_status')
            ->pluck('total', 'kitchen_status');

        return response()->json([
            'success' => true,
            'server_time' => now()->toIso8601String(),
            'pending' => $counts->get('pending', 0),
            'preparing' => $counts->get('preparing', 0),
            'ready' => $counts->get('ready', 0),
            'sr_requested' => $srCounts->get('requested', 0),
            'sr_preparing' => $srCounts->get('preparing', 0),
            'sr_done' => $srCounts->get('done', 0),
            'newly_activated' => $activated,
        ]);
    }

    public function updateOrderStatus(Request $request, DeliveryOrder $order)
    {
        $request->validate([
            'kitchen_status' => 'required|in:pending,preparing,ready',
        ]);

        $newStatus = $request->kitchen_status;
        $data = ['kitchen_status' => $newStatus];

        if ($newStatus === 'preparing' && ! $order->kitchen_started_at) {
            $data['kitchen_started_at'] = now();
        } elseif ($newStatus === 'ready' && ! $order->kitchen_ready_at) {
            $data['kitchen_ready_at'] = now();
        }

        $order->update($data);

        return response()->json(['success' => true, 'kitchen_status' => $newStatus]);
    }

    public function updateStockRequestStatus(Request $request, StockRequest $stockRequest)
    {
        $request->validate([
            'kitchen_status' => 'required|in:requested,preparing,done',
        ]);

        // Kartu kasir hanya info: tidak pernah membuat Material Request.
        if ($stockRequest->isKasir()) {
            $result = $stockRequest->updateKasirKitchenStatus($request->kitchen_status);

            return response()->json($result, $result['success'] ? 200 : 422);
        }

        $newStatus = $request->kitchen_status;
        $data = ['kitchen_status' => $newStatus];

        if ($newStatus === 'preparing' && ! $stockRequest->kitchen_started_at) {
            $data['kitchen_started_at'] = now();
        } elseif ($newStatus === 'done' && ! $stockRequest->kitchen_done_at) {
            $data['kitchen_done_at'] = now();
        }

        $stockRequest->update($data);

        // Saat selesai: submit Material Request di ERP HPY (sama seperti alur web).
        // Bila MR belum sempat terbuat, buat dulu supaya "Selesai" tetap membentuk stok.
        if ($newStatus === 'done') {
            try {
                $erp = new ErpNextService;
                if ($erp->isConfigured()) {
                    if (! $stockRequest->erp_material_request) {
                        $stockRequest->load('items.product');
                        $erp->createMaterialRequest($stockRequest);
                        $stockRequest->refresh();
                    }
                    if ($stockRequest->erp_material_request) {
                        $erp->submitMaterialRequest($stockRequest);
                    }
                }
            } catch (\Exception $e) {
                // silent — jangan block perubahan status kitchen
            }
        }

        return response()->json(['success' => true, 'kitchen_status' => $newStatus]);
    }

    /**
     * Tablet dapur hanya menampilkan permintaan hari ini:
     * - belum selesai: tanggal butuh hari ini atau sudah lewat (yang terlewat tidak
     *   boleh hilang dari layar, kalau hilang tidak bisa ditekan Selesai);
     * - selesai: hanya yang diselesaikan hari ini.
     */
    private function hanyaHariIni($query): void
    {
        $query->where(fn ($q) => $q->where('kitchen_status', '!=', 'done')
            ->where(fn ($w) => $w->whereNull('needed_date')
                ->orWhereDate('needed_date', '<=', today())))
            ->orWhere(fn ($q) => $q->where('kitchen_status', 'done')
                ->where('kitchen_done_at', '>=', today()));
    }

    /**
     * Tujuan kirim DO untuk tiket dapur: satu elemen per pengiriman (urut sequence),
     * telepon penerima jatuh ke telepon customer. Kosong dan duplikat dibuang.
     * DO tanpa pengiriman memakai alamat tagih + telepon customer.
     */
    private function tujuanKirim(DeliveryOrder $order): array
    {
        $rapikan = function ($nilai): ?string {
            $teks = trim(preg_replace('/\s+/u', ' ', (string) $nilai) ?? '');

            return $teks === '' ? null : $teks;
        };
        $teleponCustomer = $rapikan($order->customer?->phone);

        $baris = $order->shipments->isEmpty()
            ? [['address' => $rapikan($order->billing_address), 'phone' => $teleponCustomer]]
            : $order->shipments->map(fn ($s) => [
                'address' => $rapikan($s->shipping_address),
                'phone' => $rapikan($s->recipient_phone) ?? $teleponCustomer,
            ])->all();

        return collect($baris)
            ->reject(fn ($t) => $t['address'] === null && $t['phone'] === null)
            ->unique(fn ($t) => json_encode([$t['address'], $t['phone']]))
            ->values()
            ->all();
    }

    private function activateScheduledOrders(): int
    {
        $toActivate = DeliveryOrder::whereNull('kitchen_status')
            ->whereIn('status', ['confirmed', 'delivering'])
            ->whereNotNull('kitchen_scheduled_at')
            ->whereNotNull('kitchen_confirmed_at')
            ->where('kitchen_scheduled_at', '<=', now())
            ->get();

        foreach ($toActivate as $order) {
            $order->update(['kitchen_status' => 'pending']);
        }

        return $toActivate->count();
    }
}
