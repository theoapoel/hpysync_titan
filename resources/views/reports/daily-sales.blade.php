@extends('layouts.app')
@section('title', 'Laporan Penjualan Harian')

@section('content')
<style>
    #dataWrap td.money, #dataWrap td[style*="text-align:right"] { white-space: nowrap; }
    .src-badge { display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; }
    .src-Kasir { background:#E6F4EA; color:#137333; }
    .src-DO { background:#FEF7E0; color:#B06000; }
    .src-Retur { background:#FCE8E6; color:#C5221F; }
</style>
<div class="page-header">
    <div>
        <div class="page-title"><i class="fas fa-calendar-day text-blue"></i> Laporan Penjualan Harian (Kasir + DO)</div>
        <div class="page-subtitle">Kasir dari report Daily POS Sales V2 · DO dari Sales Order HPY · retur non-kasir. Per tanggal &times; item, dengan HPP &amp; profit.</div>
    </div>
</div>

{{-- Filter --}}
<div class="card mb-4">
    <div class="card-body">
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto;gap:12px;align-items:flex-end">
            <div class="form-group" style="margin-bottom:0">
                <label class="form-label">Dari Tanggal</label>
                <input type="date" id="dateFrom" class="form-control"
                    value="{{ $dateLocked ? today()->format('Y-m-d') : now()->startOfMonth()->format('Y-m-d') }}"
                    @disabled($dateLocked)>
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label class="form-label">Sampai Tanggal</label>
                <input type="date" id="dateTo" class="form-control"
                    value="{{ now()->format('Y-m-d') }}" @disabled($dateLocked)>
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label class="form-label">Sumber</label>
                <select id="source" class="form-control">
                    <option value="all">Semua (Kasir + DO)</option>
                    <option value="pos">Kasir saja</option>
                    <option value="do">DO + retur saja</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label class="form-label">POS Profile</label>
                <input type="text" id="posProfile" class="form-control" value="{{ $posProfile }}">
            </div>
            <button id="btnFetch" onclick="fetchReport()" class="btn btn-primary" style="height:42px;border-radius:8px">
                <i class="fas fa-search"></i> Tampilkan
            </button>
        </div>

        @if($dateLocked)
        <p style="margin:12px 0 0;font-size:12px;color:var(--text3)">
            <i class="fas fa-lock"></i> Laporan dikunci ke tanggal hari ini ({{ today()->format('d/m/Y') }}).
        </p>
        @else
        <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">
            <button onclick="setRange('today')" class="btn btn-ghost btn-sm">Hari Ini</button>
            <button onclick="setRange('yesterday')" class="btn btn-ghost btn-sm">Kemarin</button>
            <button onclick="setRange('week')" class="btn btn-ghost btn-sm">7 Hari Terakhir</button>
            <button onclick="setRange('month')" class="btn btn-ghost btn-sm">Bulan Ini</button>
            <button onclick="setRange('last_month')" class="btn btn-ghost btn-sm">Bulan Lalu</button>
        </div>
        @endif
    </div>
</div>

<div id="loadingState" style="display:none;text-align:center;padding:60px 0">
    <div style="width:48px;height:48px;border:4px solid #E8F0FE;border-top-color:#4285F4;border-radius:50%;animation:spin .8s linear infinite;margin:0 auto 16px"></div>
    <div style="color:#5F6368;font-size:15px">Mengambil data penjualan dari ERP HPY...</div>
    <div style="color:#80868B;font-size:13px;margin-top:4px">Mungkin membutuhkan beberapa saat</div>
</div>

<div id="errorState" style="display:none">
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <span id="errorMsg">Terjadi kesalahan</span></div>
</div>

<div id="resultArea" style="display:none">
    <div id="emptyState" class="card" style="display:none">
        <div class="card-body" style="text-align:center;padding:48px 0;color:#80868B">
            <i class="fas fa-inbox" style="font-size:32px;margin-bottom:12px;display:block"></i>
            Tidak ada penjualan pada rentang tanggal ini.
        </div>
    </div>

    <div id="dataWrap" style="display:none">
        <div id="summary" class="stat-grid" style="margin-bottom:16px"></div>
        <div id="notes"></div>

        {{-- Rekap per tanggal --}}
        <div class="card" style="margin-bottom:20px">
            <div class="card-header">
                <div class="card-title"><i class="fas fa-table text-blue"></i> Rekap per Tanggal</div>
                <span class="text-sm text-muted" id="rangeLabel"></span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr>
                        <th>Tanggal</th>
                        <th style="text-align:right">Kasir</th>
                        <th style="text-align:right">DO</th>
                        <th style="text-align:right">Retur</th>
                        <th style="text-align:right">Net</th>
                        <th style="text-align:right">COGS Value</th>
                        <th style="text-align:right">Profit</th>
                        <th style="text-align:right">%</th>
                    </tr></thead>
                    <tbody id="dateBody"></tbody>
                    <tfoot id="dateFoot"></tfoot>
                </table>
            </div>
        </div>

        {{-- Detail per tanggal × item --}}
        <div class="card">
            <div class="card-header" style="flex-wrap:wrap;gap:8px">
                <div class="card-title"><i class="fas fa-list text-blue"></i> Rincian per Tanggal &times; Item</div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    <input type="text" id="search" class="form-control" placeholder="Cari item / kode / ref..." oninput="renderRows()" style="width:210px;height:34px">
                    <select id="srcFilter" class="form-control" onchange="renderRows()" style="width:140px;height:34px">
                        <option value="">Semua sumber</option>
                        <option>Kasir</option><option>DO</option><option>Retur</option>
                    </select>
                    <button class="btn btn-ghost btn-sm" onclick="exportCsv()"><i class="fas fa-file-csv"></i> Export CSV</button>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr>
                        <th>Tanggal</th><th>Sumber</th><th>Ref</th><th>Item Code</th><th>Item Name</th><th>Group</th>
                        <th style="text-align:right">Qty</th>
                        <th style="text-align:right">COGS</th>
                        <th style="text-align:right">Price</th>
                        <th style="text-align:right">Disc</th>
                        <th style="text-align:right">Net</th>
                        <th style="text-align:right">COGS Value</th>
                        <th style="text-align:right">Profit</th>
                        <th style="text-align:right">%</th>
                    </tr></thead>
                    <tbody id="rowBody"></tbody>
                    <tfoot id="rowFoot"></tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
let lastData = null;

function fmt(n) { return 'Rp ' + Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 }); }
function num(n) { return Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 }); }
function esc(v) { return String(v ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
function pct(profit, net) { return net ? (profit / net * 100).toFixed(2) : '-'; }
function fmtDate(d) {
    return new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
}

function setRange(range) {
    const today = new Date();
    const pad = n => String(n).padStart(2, '0');
    const iso = d => d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate());
    let from, to;
    if (range === 'today') { from = to = iso(today); }
    else if (range === 'yesterday') { const y = new Date(today); y.setDate(y.getDate()-1); from = to = iso(y); }
    else if (range === 'week') { const w = new Date(today); w.setDate(w.getDate()-6); from = iso(w); to = iso(today); }
    else if (range === 'month') { from = iso(new Date(today.getFullYear(), today.getMonth(), 1)); to = iso(today); }
    else if (range === 'last_month') {
        from = iso(new Date(today.getFullYear(), today.getMonth()-1, 1));
        to   = iso(new Date(today.getFullYear(), today.getMonth(), 0));
    }
    document.getElementById('dateFrom').value = from;
    document.getElementById('dateTo').value = to;
}

async function fetchReport() {
    const body = {
        date_from: document.getElementById('dateFrom').value,
        date_to: document.getElementById('dateTo').value,
        source: document.getElementById('source').value,
        pos_profile: document.getElementById('posProfile').value.trim(),
    };
    if (!body.date_from || !body.date_to) { alert('Pilih rentang tanggal terlebih dahulu.'); return; }

    document.getElementById('loadingState').style.display = 'block';
    document.getElementById('resultArea').style.display = 'none';
    document.getElementById('errorState').style.display = 'none';
    const btn = document.getElementById('btnFetch');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> Mengambil...';

    try {
        const res = await fetch('{{ route("daily-sales-report.fetch") }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify(body),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.error || json.message || 'Gagal mengambil data dari ERP HPY.');
        lastData = json;
        renderResult();
    } catch (e) {
        document.getElementById('errorMsg').textContent = e.message;
        document.getElementById('errorState').style.display = 'block';
    } finally {
        document.getElementById('loadingState').style.display = 'none';
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-search"></i> Tampilkan';
    }
}

function statCard(color, icon, value, label) {
    return `<div class="stat-card">
        <div class="stat-icon" style="background:${color}1A;color:${color}"><i class="fas ${icon}"></i></div>
        <div><div class="stat-value money" style="color:${color}">${value}</div><div class="stat-label">${label}</div></div>
    </div>`;
}

function renderResult() {
    const d = lastData;
    document.getElementById('resultArea').style.display = 'block';
    const empty = !(d.rows || []).length;
    document.getElementById('emptyState').style.display = empty ? 'block' : 'none';
    document.getElementById('dataWrap').style.display = empty ? 'none' : 'block';
    if (empty) return;

    document.getElementById('rangeLabel').textContent = d.date_from + ' — ' + d.date_to;
    const t = d.totals, s = t.by_source;
    let html = statCard('#4285F4', 'fa-coins', fmt(t.net), 'Net penjualan (Kasir + DO − retur)');
    html += statCard('#34A853', 'fa-cash-register', fmt(s.Kasir.net), 'Kasir');
    html += statCard('#FBBC04', 'fa-truck', fmt(s.DO.net), 'Delivery Order');
    if (s.Retur.net) html += statCard('#EA4335', 'fa-undo', fmt(s.Retur.net), 'Retur non-kasir');
    html += statCard('#A142F4', 'fa-chart-line', fmt(t.profit), `Profit · margin ${t.percent ?? '-'}% · COGS ${fmt(t.cogs_value)}`);
    document.getElementById('summary').innerHTML = html;

    let notes = '';
    if ((d.cancelled_do || []).length) {
        const list = d.cancelled_do.map(c => `${esc(c.order_no)} (${esc(c.customer)}, ${fmt(c.net)})`).join(', ');
        notes += `<div class="alert alert-warning" style="margin-bottom:12px"><i class="fas fa-ban"></i>
            ${d.cancelled_do.length} DO sudah dibatalkan di HPYSync tetapi Sales Order-nya masih terbuka di ERP HPY — tidak dihitung: ${list}</div>`;
    }
    if (t.qty_estimated > 0) {
        notes += `<div class="alert alert-info" style="margin-bottom:12px"><i class="fas fa-info-circle"></i>
            ${num(t.qty_estimated)} qty DO belum dikirim (belum ada Delivery Note) — HPP-nya memakai tarif cadangan seperti report V2.</div>`;
    }
    if (d.do_not_in_hpysync) {
        notes += `<div class="alert alert-info" style="margin-bottom:12px"><i class="fas fa-info-circle"></i>
            ${d.do_not_in_hpysync} Sales Order tidak ditemukan nomor DO-nya di HPYSync — tetap dihitung.</div>`;
    }
    document.getElementById('notes').innerHTML = notes;

    renderDates();
    renderRows();
}

function renderDates() {
    let body = '';
    const sum = { Kasir: 0, DO: 0, Retur: 0, net: 0, cogs: 0 };
    lastData.by_date.forEach(r => {
        sum.Kasir += r.Kasir; sum.DO += r.DO; sum.Retur += r.Retur; sum.net += r.net; sum.cogs += r.cogs_value;
        const profit = r.net - r.cogs_value;
        body += `<tr><td class="font-medium" style="white-space:nowrap">${fmtDate(r.date)}</td>`
            + `<td style="text-align:right" class="money">${r.Kasir ? fmt(r.Kasir) : '-'}</td>`
            + `<td style="text-align:right" class="money">${r.DO ? fmt(r.DO) : '-'}</td>`
            + `<td style="text-align:right;color:#C5221F" class="money">${r.Retur ? fmt(r.Retur) : '-'}</td>`
            + `<td style="text-align:right" class="money font-medium">${fmt(r.net)}</td>`
            + `<td style="text-align:right" class="money">${fmt(r.cogs_value)}</td>`
            + `<td style="text-align:right" class="money">${fmt(profit)}</td>`
            + `<td style="text-align:right" class="text-muted">${pct(profit, r.net)}</td></tr>`;
    });
    document.getElementById('dateBody').innerHTML = body;
    document.getElementById('dateFoot').innerHTML = `<tr style="border-top:2px solid #DADCE0;font-weight:600"><td>Total</td>`
        + `<td style="text-align:right" class="money">${fmt(sum.Kasir)}</td><td style="text-align:right" class="money">${fmt(sum.DO)}</td>`
        + `<td style="text-align:right;color:#C5221F" class="money">${fmt(sum.Retur)}</td>`
        + `<td style="text-align:right" class="money text-blue">${fmt(sum.net)}</td><td style="text-align:right" class="money">${fmt(sum.cogs)}</td>`
        + `<td style="text-align:right" class="money">${fmt(sum.net - sum.cogs)}</td><td style="text-align:right" class="text-muted">${pct(sum.net - sum.cogs, sum.net)}</td></tr>`;
}

function filteredRows() {
    const q = document.getElementById('search').value.trim().toLowerCase();
    const src = document.getElementById('srcFilter').value;
    return lastData.rows.filter(r => (!src || r.source === src) &&
        (!q || [r.item_name, r.item_code, r.ref, r.item_group].some(v => String(v || '').toLowerCase().includes(q))));
}

function refLabel(r) {
    return esc(r.ref) + (r.ref_count > 1 ? ` <span class="text-muted">+${r.ref_count - 1}</span>` : '');
}

function renderRows() {
    const list = filteredRows();
    let body = '';
    const sum = { qty: 0, disc: 0, net: 0, cogs: 0 };
    list.forEach(r => {
        sum.qty += r.qty; sum.disc += r.disc; sum.net += r.net; sum.cogs += r.cogs_value;
        const est = r.qty_estimated > 0 ? ` <i class="fas fa-asterisk text-muted" style="font-size:9px" title="${num(r.qty_estimated)} qty belum dikirim — HPP tarif cadangan"></i>` : '';
        body += `<tr><td style="white-space:nowrap">${esc(r.date)}</td>`
            + `<td><span class="src-badge src-${r.source}">${r.source}</span></td>`
            + `<td class="text-muted" style="white-space:nowrap">${refLabel(r)}</td>`
            + `<td class="text-muted" style="white-space:nowrap">${esc(r.item_code)}</td><td class="font-medium" style="min-width:180px">${esc(r.item_name)}</td><td class="text-muted" style="white-space:nowrap">${esc(r.item_group)}</td>`
            + `<td style="text-align:right">${num(r.qty)}</td>`
            + `<td style="text-align:right" class="money">${fmt(r.cogs)}${est}</td>`
            + `<td style="text-align:right" class="money">${fmt(r.price)}</td>`
            + `<td style="text-align:right" class="money">${r.disc ? fmt(r.disc) : '-'}</td>`
            + `<td style="text-align:right" class="money font-medium">${fmt(r.net)}</td>`
            + `<td style="text-align:right" class="money">${fmt(r.cogs_value)}</td>`
            + `<td style="text-align:right" class="money">${fmt(r.profit)}</td>`
            + `<td style="text-align:right" class="text-muted">${r.percent ?? '-'}</td></tr>`;
    });
    document.getElementById('rowBody').innerHTML = body ||
        '<tr><td colspan="14" style="text-align:center;padding:16px" class="text-muted">Tidak ada baris yang cocok</td></tr>';
    const label = list.length === lastData.rows.length ? `Total (${list.length} baris)` : `Total tersaring (${list.length} dari ${lastData.rows.length} baris)`;
    document.getElementById('rowFoot').innerHTML = `<tr style="border-top:2px solid #DADCE0;font-weight:600"><td colspan="6">${label}</td>`
        + `<td style="text-align:right">${num(sum.qty)}</td><td></td><td></td>`
        + `<td style="text-align:right" class="money">${fmt(sum.disc)}</td>`
        + `<td style="text-align:right" class="money text-blue">${fmt(sum.net)}</td>`
        + `<td style="text-align:right" class="money">${fmt(sum.cogs)}</td>`
        + `<td style="text-align:right" class="money">${fmt(sum.net - sum.cogs)}</td>`
        + `<td style="text-align:right" class="text-muted">${pct(sum.net - sum.cogs, sum.net)}</td></tr>`;
}

function exportCsv() {
    if (!lastData) return;
    const sep = ';';
    const q = v => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const lines = [];
    lines.push(['Tanggal', 'Sumber', 'Ref', 'Jumlah Ref', 'Item Code', 'Item Name', 'Group', 'Qty', 'COGS', 'Price', 'Disc', 'Net',
        'COGS Value', 'Profit Value', 'Percent', 'Qty HPP Cadangan'].map(q).join(sep));
    lastData.rows.forEach(r => lines.push([r.date, r.source, r.ref, r.ref_count ?? '', r.item_code, r.item_name, r.item_group,
        r.qty, r.cogs, r.price, r.disc, r.net, r.cogs_value, r.profit, r.percent ?? '', r.qty_estimated].map(q).join(sep)));
    lines.push('');
    lines.push(['Tanggal', 'Kasir', 'DO', 'Retur', 'Net', 'COGS Value', 'Profit'].map(q).join(sep));
    lastData.by_date.forEach(r => lines.push([r.date, r.Kasir, r.DO, r.Retur, r.net, r.cogs_value, r.net - r.cogs_value].map(q).join(sep)));
    if ((lastData.cancelled_do || []).length) {
        lines.push('');
        lines.push(['DO dibatalkan (tidak dihitung)', 'Sales Order', 'Pelanggan', 'Tanggal SO', 'Net'].map(q).join(sep));
        lastData.cancelled_do.forEach(c => lines.push([c.order_no, c.sales_order, c.customer, c.date, c.net].map(q).join(sep)));
    }
    const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `penjualan-harian_${lastData.date_from}_${lastData.date_to}.csv`;
    a.click();
    URL.revokeObjectURL(url);
}
</script>
@endpush
