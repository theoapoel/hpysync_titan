<?php

namespace App\Http\Controllers;

use App\Models\DeliveryOrder;
use App\Models\Setting;
use App\Services\ErpNextService;
use Illuminate\Http\Request;

/**
 * Laporan Penjualan Harian (Kasir + DO) — per tanggal × item, kolom sama dengan report
 * "Daily POS Sales V2" di HPYERP (report itu sendiri tidak diubah, hanya dibaca).
 *
 * - Kasir : baris report Daily POS Sales V2 apa adanya (POS Invoice).
 * - DO    : Sales Order HPYERP (po_no = nomor DO), tanggal = transaction_date SO.
 *           DO yang dibatalkan di HPYSync dikeluarkan walau SO-nya masih terbuka.
 *           HPP = Stock Ledger Delivery Note; qty belum terkirim pakai tarif cadangan V2.
 * - Retur : Sales Invoice retur non-kasir (qty & nilai negatif, HPP dari stok yang kembali).
 */
class DailySalesReportController extends Controller
{
    public function index()
    {
        $posProfile = Setting::get('erpnext_pos_profile', '');
        $dateLocked = Setting::reportDateLocked();

        return view('reports.daily-sales', compact('posProfile', 'dateLocked'));
    }

    public function fetch(Request $request)
    {
        $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'source' => 'nullable|in:all,pos,do',
            'pos_profile' => 'nullable|string|max:255',
        ]);

        $dateFrom = $request->date_from;
        $dateTo = $request->date_to;
        if (Setting::reportDateLocked()) {
            $dateFrom = $dateTo = today()->toDateString();
        }

        $source = $request->input('source', 'all');
        if (! in_array($source, ['all', 'pos', 'do'], true)) {
            $source = 'all';
        }
        $posProfile = trim((string) $request->input('pos_profile', '')) ?: (string) Setting::get('erpnext_pos_profile', '');
        $company = (string) Setting::get('erpnext_company', env('ERPNEXT_COMPANY', ''));

        $erp = new ErpNextService;
        $rows = [];
        $cancelled = [];
        $notInHpySync = 0;

        if ($source !== 'do') {
            if ($posProfile === '' || $company === '') {
                return response()->json(['success' => false, 'error' => 'POS Profile atau Company ERP belum diatur.'], 422);
            }
            $pos = $erp->fetchDailyPosSalesV2($dateFrom, $dateTo, $company, $posProfile);
            if (! $pos['success']) {
                return response()->json(['success' => false, 'error' => $pos['error']], 422);
            }
            foreach ($pos['data'] as $r) {
                $rows[] = [
                    'date' => $r['tanggal'],
                    'source' => 'Kasir',
                    'ref' => $r['pos'] ?? '',
                    'ref_count' => null,
                    'item_code' => $r['item_code'],
                    'item_name' => $r['item_name'],
                    'item_group' => $r['group'] ?? '',
                    'qty' => (float) $r['qty'],
                    'price' => (float) $r['price'],
                    'disc' => (float) $r['disc'],
                    'net' => (float) $r['net'],
                    'cogs_value' => (float) $r['cogs_value'],
                    'qty_estimated' => 0.0,
                ];
            }
        }

        if ($source !== 'pos') {
            $do = $erp->fetchDoSalesLines($dateFrom, $dateTo);
            if (! $do['success']) {
                return response()->json(['success' => false, 'error' => $do['error']], 422);
            }
            $ret = $erp->fetchNonPosReturnLines($dateFrom, $dateTo);
            if (! $ret['success']) {
                return response()->json(['success' => false, 'error' => $ret['error']], 422);
            }

            // Status DO lokal (HPYSync) per nomor order.
            $orderNos = array_values(array_unique(array_filter(array_column($do['data'], 'order_no'))));
            $status = DeliveryOrder::whereIn('order_no', $orderNos)->pluck('status', 'order_no')->all();

            $groups = [];
            $seenNotLocal = [];
            foreach ($do['data'] as $l) {
                $st = $status[$l['order_no']] ?? null;
                if ($st === 'cancelled') {
                    $cancelled[$l['order_no']] ??= [
                        'order_no' => $l['order_no'], 'sales_order' => $l['sales_order'],
                        'customer' => $l['customer'], 'date' => $l['date'], 'net' => 0.0,
                    ];
                    $cancelled[$l['order_no']]['net'] += $l['net'];

                    continue;
                }
                if ($st === null) {
                    $seenNotLocal[$l['sales_order']] = true;
                }
                $key = $l['date'].'|'.$l['item_code'].'|'.$l['price'];
                $g = &$groups[$key];
                $g ??= [
                    'date' => $l['date'], 'source' => 'DO', 'refs' => [],
                    'item_code' => $l['item_code'], 'item_name' => $l['item_name'], 'item_group' => $l['item_group'],
                    'qty' => 0.0, 'price' => $l['price'], 'disc' => 0.0, 'net' => 0.0, 'cogs_value' => 0.0, 'qty_estimated' => 0.0,
                ];
                $g['refs'][$l['order_no'] ?: $l['sales_order']] = true;
                $g['qty'] += $l['qty'];
                $g['disc'] += $l['disc'];
                $g['net'] += $l['net'];
                $g['cogs_value'] += $l['cogs_value'];
                $g['qty_estimated'] += $l['qty_estimated'];
                unset($g);
            }
            $notInHpySync = count($seenNotLocal);

            foreach ($ret['data'] as $l) {
                $key = 'R|'.$l['date'].'|'.$l['item_code'].'|'.$l['price'];
                $g = &$groups[$key];
                $g ??= [
                    'date' => $l['date'], 'source' => 'Retur', 'refs' => [],
                    'item_code' => $l['item_code'], 'item_name' => $l['item_name'], 'item_group' => $l['item_group'],
                    'qty' => 0.0, 'price' => $l['price'], 'disc' => 0.0, 'net' => 0.0, 'cogs_value' => 0.0, 'qty_estimated' => 0.0,
                ];
                $g['refs'][$l['sales_invoice']] = true;
                $g['qty'] += $l['qty'];
                $g['disc'] += $l['disc'];
                $g['net'] += $l['net'];
                $g['cogs_value'] += $l['cogs_value'];
                unset($g);
            }

            foreach ($groups as $g) {
                $refs = array_keys($g['refs']);
                sort($refs);
                $g['ref'] = $refs[0] ?? '';
                $g['ref_count'] = count($refs);
                unset($g['refs']);
                $rows[] = $g;
            }
        }

        // Kolom turunan, rumus sama dengan report V2.
        $order = ['Kasir' => 0, 'DO' => 1, 'Retur' => 2];
        foreach ($rows as &$r) {
            $r['cogs'] = $r['qty'] != 0.0 ? $r['cogs_value'] / $r['qty'] : 0.0;
            $r['profit'] = $r['net'] - $r['cogs_value'];
            $r['percent'] = $r['net'] != 0.0 ? round($r['profit'] / $r['net'] * 100, 2) : null;
        }
        unset($r);
        usort($rows, fn ($a, $b) => [$a['date'], $order[$a['source']], $a['item_name']] <=> [$b['date'], $order[$b['source']], $b['item_name']]);

        // Rekap per tanggal & total per sumber.
        $blank = fn () => ['qty' => 0.0, 'net' => 0.0, 'cogs_value' => 0.0];
        $bySource = ['Kasir' => $blank(), 'DO' => $blank(), 'Retur' => $blank()];
        $byDate = [];
        foreach ($rows as $r) {
            foreach (['qty', 'net', 'cogs_value'] as $f) {
                $bySource[$r['source']][$f] += $r[$f];
            }
            $d = &$byDate[$r['date']];
            $d ??= ['date' => $r['date'], 'Kasir' => 0.0, 'DO' => 0.0, 'Retur' => 0.0, 'net' => 0.0, 'cogs_value' => 0.0];
            $d[$r['source']] += $r['net'];
            $d['net'] += $r['net'];
            $d['cogs_value'] += $r['cogs_value'];
            unset($d);
        }
        ksort($byDate);
        $net = array_sum(array_column($bySource, 'net'));
        $cogs = array_sum(array_column($bySource, 'cogs_value'));

        return response()->json([
            'success' => true,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'pos_profile' => $posProfile,
            'rows' => $rows,
            'by_date' => array_values($byDate),
            'totals' => [
                'by_source' => $bySource,
                'net' => $net,
                'cogs_value' => $cogs,
                'profit' => $net - $cogs,
                'percent' => $net != 0.0 ? round(($net - $cogs) / $net * 100, 2) : null,
                'qty_estimated' => array_sum(array_column($rows, 'qty_estimated')),
            ],
            'cancelled_do' => array_values($cancelled),
            'do_not_in_hpysync' => $notInHpySync,
        ]);
    }
}
