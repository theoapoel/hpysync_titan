<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class StockRequest extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'request_no', 'requested_by', 'delivery_order_id', 'transaction_id', 'status',
        'kitchen_status', 'kitchen_started_at', 'kitchen_done_at', 'kitchen_scheduled_at',
        'erp_kitchen_marked_at',
        'erp_material_request', 'erp_sync_status', 'erp_sync_error',
        'needed_date', 'needed_time', 'notes',
    ];

    protected $casts = [
        'needed_date'           => 'date',
        'kitchen_started_at'    => 'datetime',
        'kitchen_done_at'       => 'datetime',
        'kitchen_scheduled_at'  => 'datetime',
        'erp_kitchen_marked_at' => 'datetime',
    ];

    /**
     * Kunci urut kolom Antrian: tanggal + jam "Butuh" seperti tertulis di kartu.
     * Tanpa jam butuh, dipakai jam dibuatnya (atau awal hari bila dibuat sebelum hari butuh).
     */
    public function urutanAntrian(): array
    {
        $dibuat = $this->created_at?->format('Y-m-d H:i:s') ?? '';
        $tanggal = $this->needed_date?->format('Y-m-d');

        if (! $tanggal) {
            $butuh = $dibuat;
        } elseif ($this->needed_time) {
            $butuh = $tanggal.' '.str_pad(substr($this->needed_time, 0, 8), 8, ':00');
        } else {
            $butuh = max($tanggal.' 00:00:00', $dibuat);
        }

        return [$butuh, $dibuat, $this->id];
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function items()
    {
        return $this->hasMany(StockRequestItem::class);
    }

    /** Delivery Order asal — hanya terisi untuk permintaan yang dibuat otomatis dari DO. */
    public function deliveryOrder()
    {
        return $this->belongsTo(DeliveryOrder::class)->withTrashed();
    }

    /**
     * Buat Permintaan FG otomatis untuk satu Delivery Order yang baru dikonfirmasi.
     *
     * DO tidak lagi memicu produksi langsung ke ERP HPY. Ia hanya menitipkan
     * permintaan di sini, lalu produksinya mengikuti alur Permintaan FG biasa:
     * Material Request dibuat Draft, dan baru disahkan saat dapur menekan
     * "Selesai". Dengan begitu pintu produksi hanya satu dan stok tidak bisa
     * terbentuk dua kali tanpa ada orang yang menekan tombol.
     *
     * Idempoten: satu DO hanya punya satu permintaan aktif (yang dibatalkan
     * tidak dihitung).
     *
     * @param  array|null  $producibleCodes  Kode item yang punya BOM aktif di ERP.
     *                                       null = tidak diketahui, semua item DO ikut.
     * @return self|null  null bila DO tidak punya barang yang perlu diproduksi.
     */
    public static function createFromDeliveryOrder(DeliveryOrder $order, ?array $producibleCodes = null, ?int $userId = null): ?self
    {
        $existing = static::where('delivery_order_id', $order->id)
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('id')
            ->first();
        if ($existing) {
            return $existing;
        }

        $order->loadMissing('items.product', 'customer');

        $rows = $order->items
            ->map(fn ($item) => [
                'product_id' => $item->product_id,
                'item_name' => $item->product_name,
                'item_code' => $item->product?->erp_item_code ?? $item->product_sku ?? null,
                'qty' => (float) $item->qty,
                'uom' => $item->product?->unit ?: 'Nos',
            ])
            ->filter(fn ($row) => $row['qty'] > 0);

        if ($producibleCodes !== null) {
            $rows = $rows->filter(fn ($row) => $row['item_code'] && in_array($row['item_code'], $producibleCodes, true));
        }

        if ($rows->isEmpty()) {
            return null;
        }

        // Waktu butuh = jadwal produksi DO (mengikuti jam kirim paling awal),
        // kalau tidak ada pakai tanggal kirim.
        $schedule = $order->kitchen_scheduled_at;
        $neededDate = $schedule
            ? $schedule->format('Y-m-d')
            : ($order->delivery_date ? $order->delivery_date->format('Y-m-d') : now()->format('Y-m-d'));

        return DB::transaction(function () use ($order, $rows, $schedule, $neededDate, $userId) {
            $request = static::create([
                'request_no' => static::generateRequestNo(),
                'requested_by' => $userId ?: (auth()->id() ?: $order->created_by),
                'delivery_order_id' => $order->id,
                'status' => 'submitted',
                'kitchen_status' => 'requested',
                'needed_date' => $neededDate,
                'needed_time' => $schedule ? $schedule->format('H:i') : null,
                'notes' => trim('Auto dari Delivery Order '.$order->order_no
                    .($order->customer?->name ? ' - '.$order->customer->name : '')),
            ]);

            foreach ($rows as $row) {
                StockRequestItem::create(['stock_request_id' => $request->id] + $row);
            }

            return $request;
        });
    }

    /** Transaksi kasir asal — hanya terisi untuk kartu info dari kasir. */
    public function transaction()
    {
        return $this->belongsTo(Transaction::class)->withTrashed();
    }

    /** Kartu info dari transaksi kasir (tanpa Material Request). */
    public function isKasir(): bool
    {
        return $this->transaction_id !== null;
    }

    /** Fitur kartu dapur kasir aktif? (setting `kasir_tunggu_dapur`, bawaan mati) */
    public static function kasirAktif(): bool
    {
        return Setting::get('kasir_tunggu_dapur', '0') === '1';
    }

    /**
     * Kartu yang tampil di Kitchen Monitor. Kartu kasir yang sudah Selesai hanya
     * ditampilkan pada hari ia diselesaikan — jumlahnya puluhan per hari.
     */
    public function scopeUntukDapur($query)
    {
        return $query->where('status', 'submitted')
            ->where(fn ($q) => $q->whereNull('transaction_id')
                ->orWhere('kitchen_status', '!=', 'done')
                ->orWhere('kitchen_done_at', '>=', today()));
    }

    /**
     * Buat kartu info dapur untuk satu transaksi kasir. Hanya barang ber-BOM yang
     * masuk. Kartu TIDAK membuat dokumen apa pun di ERP HPY; POS Invoice transaksinya
     * ditandai "tunggu dapur" sehingga produksi + konsolidasi menunggu tombol Selesai.
     *
     * Idempoten: satu transaksi satu kartu (unique transaction_id).
     *
     * @param  array|null  $producibleCodes  Kode item ber-BOM aktif; null = tidak diketahui, semua item ikut.
     */
    public static function createFromTransaction(Transaction $transaction, ?array $producibleCodes): ?self
    {
        $existing = static::withTrashed()->where('transaction_id', $transaction->id)->first();
        if ($existing) {
            return $existing;
        }

        $transaction->loadMissing('items.product', 'customer');

        $rows = $transaction->items
            ->map(fn ($item) => [
                'product_id' => $item->product_id,
                'item_name' => $item->product_name,
                'item_code' => $item->product?->erp_item_code ?? $item->product_sku,
                'qty' => (float) $item->quantity,
                'uom' => $item->product?->unit ?: 'Nos',
            ])
            ->filter(fn ($row) => $row['qty'] > 0);

        if ($producibleCodes !== null) {
            $rows = $rows->filter(fn ($row) => $row['item_code'] && in_array($row['item_code'], $producibleCodes, true));
        }

        if ($rows->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($transaction, $rows) {
            $card = static::create([
                'request_no' => 'KS-'.$transaction->invoice_no,
                'requested_by' => $transaction->user_id,
                'transaction_id' => $transaction->id,
                'status' => 'submitted',
                'kitchen_status' => 'requested',
                'needed_date' => now()->format('Y-m-d'),
                'needed_time' => now()->format('H:i'),
                'notes' => 'Kasir'.($transaction->customer?->name ? ' - '.$transaction->customer->name : '')
                    .($transaction->table_number ? ' - Meja '.$transaction->table_number : ''),
            ]);

            foreach ($rows as $row) {
                StockRequestItem::create(['stock_request_id' => $card->id] + $row);
            }

            return $card;
        });
    }

    /**
     * Ganti status dapur kartu kasir. Selesai tidak bisa ditarik kembali, dan hanya
     * penekan pertama yang mengubahnya (tekan dua kali = satu kali).
     */
    public function updateKasirKitchenStatus(string $newStatus): array
    {
        $data = ['kitchen_status' => $newStatus];
        if ($newStatus === 'preparing' && ! $this->kitchen_started_at) {
            $data['kitchen_started_at'] = now();
        } elseif ($newStatus === 'done') {
            $data['kitchen_done_at'] = now();
        }

        $changed = static::whereKey($this->id)
            ->where('status', 'submitted')
            ->where('kitchen_status', '!=', 'done')
            ->update($data);
        $this->refresh();

        if (! $changed) {
            if ($this->status === 'submitted' && $this->kitchen_status === 'done' && $newStatus === 'done') {
                return ['success' => true, 'kitchen_status' => 'done', 'duplicate' => true];
            }

            return ['success' => false, 'error' => $this->status !== 'submitted'
                ? 'Kartu ini sudah dibatalkan.'
                : 'Kartu kasir yang sudah Selesai tidak bisa dikembalikan.'];
        }

        $result = ['success' => true, 'kitchen_status' => $newStatus];
        if ($newStatus === 'done') {
            // Gagal kirim tidak menghalangi dapur; dikirim ulang oleh kasir:kirim-selesai.
            try {
                $mark = (new \App\Services\ErpNextService)->markKasirKitchenDone($this);
                $result['erp_marked'] = $mark['success'];
            } catch (\Throwable $e) {
                $result['erp_marked'] = false;
            }
        }

        return $result;
    }

    public static function generateRequestNo(): string
    {
        $prefix = 'FG-' . date('Ymd') . '-';
        $last   = static::withTrashed()->where('request_no', 'like', $prefix . '%')->latest('id')->value('request_no');
        $seq    = $last ? ((int) substr($last, -4)) + 1 : 1;
        return $prefix . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'submitted'  => 'Diajukan',
            'cancelled'  => 'Dibatalkan',
            default      => 'Draft',
        };
    }

    public function getKitchenStatusLabelAttribute(): string
    {
        return match($this->kitchen_status) {
            'requested'  => 'Diminta',
            'preparing'  => 'Dipersiapkan',
            'done'       => 'Selesai',
            default      => '—',
        };
    }
}
