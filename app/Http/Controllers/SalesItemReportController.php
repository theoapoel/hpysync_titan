<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\ErpNextService;
use Illuminate\Http\Request;

/**
 * Laporan Penjualan per Item — sumber tunggal Sales Invoice di HPYERP (submitted).
 * Penjualan kasir = Sales Invoice konsolidasi POS (is_pos=1), DO/backoffice = Sales
 * Invoice biasa (is_pos=0). Retur ikut sebagai pengurang. Nilai = net_amount item
 * (sesudah diskon, tanpa ongkir/pajak).
 */
class SalesItemReportController extends Controller
{
    public function index()
    {
        $dateLocked = Setting::reportDateLocked();

        return view('reports.sales-item', compact('dateLocked'));
    }

    public function fetch(Request $request)
    {
        $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'source' => 'nullable|in:all,pos,do',
        ]);

        // Batas rentang tanggal (Pengaturan Toko): bila terkunci, selain admin hanya hari ini.
        $dateFrom = $request->date_from;
        $dateTo = $request->date_to;
        if (Setting::reportDateLocked()) {
            $dateFrom = $dateTo = today()->toDateString();
        }

        $source = $request->input('source', 'all');
        if (! in_array($source, ['all', 'pos', 'do'], true)) {
            $source = 'all';
        }

        $result = (new ErpNextService)->fetchSalesInvoiceItems($dateFrom, $dateTo);
        if (! $result['success']) {
            return response()->json(['success' => false, 'error' => $result['error']], 422);
        }

        $items = [];     // item_code => agregat
        $groups = [];    // item_group => agregat
        $invoices = [];  // nama SI => true (jumlah faktur)
        $returns = [];   // nama SI retur => true
        $totals = [
            'qty_sold' => 0.0, 'qty_return' => 0.0, 'gross' => 0.0, 'net' => 0.0,
            'return_amount' => 0.0, 'pos' => 0.0, 'do' => 0.0,
        ];

        foreach ($result['data'] as $r) {
            $isPos = (int) ($r['is_pos'] ?? 0) === 1;
            if (($source === 'pos' && ! $isPos) || ($source === 'do' && $isPos)) {
                continue;
            }
            $code = $r['item_code'] ?? '';
            if ($code === '') {
                continue;
            }

            $isReturn = (int) ($r['is_return'] ?? 0) === 1;
            $qty = (float) ($r['stock_qty'] ?? 0);
            $gross = (float) ($r['amount'] ?? 0);
            $net = (float) ($r['net_amount'] ?? 0);
            $group = $r['item_group'] ?: 'Tanpa Grup';
            $si = $r['name'];

            if (! isset($items[$code])) {
                $items[$code] = [
                    'item_code' => $code,
                    'item_name' => $r['item_name'] ?? $code,
                    'item_group' => $group,
                    'uom' => $r['stock_uom'] ?? '',
                    'qty_sold' => 0.0, 'qty_return' => 0.0, 'qty_net' => 0.0,
                    'gross' => 0.0, 'net' => 0.0, 'return_amount' => 0.0,
                    'pos' => 0.0, 'do' => 0.0,
                    'invoices' => [],
                    'lines' => [],
                ];
            }
            $it = &$items[$code];

            if ($isReturn) {
                $it['qty_return'] += abs($qty);
                $it['return_amount'] += abs($net);
                $totals['qty_return'] += abs($qty);
                $totals['return_amount'] += abs($net);
                $returns[$si] = true;
            } else {
                $it['qty_sold'] += $qty;
                $totals['qty_sold'] += $qty;
            }
            $it['qty_net'] += $qty;
            $it['gross'] += $gross;
            $it['net'] += $net;
            $it[$isPos ? 'pos' : 'do'] += $net;
            $it['invoices'][$si] = true;

            // Rincian per faktur (dijumlah bila item muncul >1 baris di faktur yang sama).
            $key = $si;
            if (! isset($it['lines'][$key])) {
                $it['lines'][$key] = [
                    'date' => $r['posting_date'],
                    'invoice' => $si,
                    'customer' => $r['customer'] ?? '',
                    'source' => $isPos ? 'Kasir' : 'DO',
                    'is_return' => $isReturn,
                    'qty' => 0.0,
                    'net' => 0.0,
                ];
            }
            $it['lines'][$key]['qty'] += $qty;
            $it['lines'][$key]['net'] += $net;
            unset($it);

            if (! isset($groups[$group])) {
                $groups[$group] = ['item_group' => $group, 'items' => [], 'qty_net' => 0.0, 'net' => 0.0];
            }
            $groups[$group]['items'][$code] = true;
            $groups[$group]['qty_net'] += $qty;
            $groups[$group]['net'] += $net;

            $totals['gross'] += $gross;
            $totals['net'] += $net;
            $totals[$isPos ? 'pos' : 'do'] += $net;
            $invoices[$si] = true;
        }

        $itemRows = array_map(function ($it) {
            $lines = array_values($it['lines']);
            usort($lines, fn ($a, $b) => [$a['date'], $a['invoice']] <=> [$b['date'], $b['invoice']]);
            $it['invoice_count'] = count($it['invoices']);
            $it['lines'] = $lines;
            unset($it['invoices']);

            return $it;
        }, array_values($items));
        // Terbesar nilai penjualan di atas; seri → qty terbanyak → nama.
        usort($itemRows, fn ($a, $b) => [$b['net'], $b['qty_net'], $a['item_name']] <=> [$a['net'], $a['qty_net'], $b['item_name']]);

        $groupRows = array_map(function ($g) {
            $g['item_count'] = count($g['items']);
            unset($g['items']);

            return $g;
        }, array_values($groups));
        usort($groupRows, fn ($a, $b) => $b['net'] <=> $a['net']);

        return response()->json([
            'success' => true,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'items' => $itemRows,
            'groups' => $groupRows,
            'totals' => $totals + [
                'invoice_count' => count($invoices),
                'return_count' => count($returns),
                'item_count' => count($itemRows),
                'discount' => $totals['gross'] - $totals['net'],
            ],
        ]);
    }
}
