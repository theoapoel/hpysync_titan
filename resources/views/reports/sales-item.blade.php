@extends('layouts.app')
@section('title', 'Laporan Penjualan Item')

@section('content')
<style>
    #dataWrap td.money, #dataWrap td[style*="text-align:right"] { white-space: nowrap; }
</style>
<div class="page-header">
    <div>
        <div class="page-title"><i class="fas fa-chart-bar text-blue"></i> Laporan Penjualan Item</div>
        <div class="page-subtitle">Penjualan per item dari Sales Invoice HPY (kasir + DO). Nilai = setelah diskon, tanpa ongkir.</div>
    </div>
</div>

{{-- Filter --}}
<div class="card mb-4">
    <div class="card-body">
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:12px;align-items:flex-end">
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
                    <option value="pos">Kasir (konsolidasi POS)</option>
                    <option value="do">Delivery Order / backoffice</option>
                </select>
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

{{-- Loading state --}}
<div id="loadingState" style="display:none;text-align:center;padding:60px 0">
    <div style="width:48px;height:48px;border:4px solid #E8F0FE;border-top-color:#4285F4;border-radius:50%;animation:spin .8s linear infinite;margin:0 auto 16px"></div>
    <div style="color:#5F6368;font-size:15px">Mengambil Sales Invoice dari ERP HPY...</div>
    <div style="color:#80868B;font-size:13px;margin-top:4px">Mungkin membutuhkan beberapa saat</div>
</div>

{{-- Error state --}}
<div id="errorState" style="display:none">
    <div class="alert alert-danger">
        <i class="fas fa-exclamation-circle"></i>
        <span id="errorMsg">Terjadi kesalahan</span>
    </div>
</div>

{{-- Hasil --}}
<div id="resultArea" style="display:none">
    <div id="emptyState" class="card" style="display:none">
        <div class="card-body" style="text-align:center;padding:48px 0;color:#80868B">
            <i class="fas fa-inbox" style="font-size:32px;margin-bottom:12px;display:block"></i>
            Tidak ada Sales Invoice pada rentang tanggal ini.
        </div>
    </div>

    <div id="dataWrap" style="display:none">
        <div id="summary" class="stat-grid" style="margin-bottom:20px"></div>

        {{-- Per Item --}}
        <div class="card">
            <div class="card-header" style="flex-wrap:wrap;gap:8px">
                <div class="card-title"><i class="fas fa-box text-blue"></i> Penjualan per Item</div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    <input type="text" id="search" class="form-control" placeholder="Cari item / kode..." oninput="renderItems()" style="width:200px;height:34px">
                    <select id="groupFilter" class="form-control" onchange="renderItems()" style="width:180px;height:34px"></select>
                    <span class="text-sm text-muted" id="rangeLabel"></span>
                    <button class="btn btn-ghost btn-sm" onclick="exportCsv()"><i class="fas fa-file-csv"></i> Export CSV</button>
                </div>
            </div>
            <div class="text-sm text-muted" style="padding:0 20px 8px">Klik baris item untuk melihat rincian per faktur.</div>
            <div class="table-wrap">
                <table>
                    <thead><tr>
                        <th style="text-align:right">#</th>
                        <th>Item</th>
                        <th>Grup</th>
                        <th style="text-align:right">Faktur</th>
                        <th style="text-align:right">Qty Jual</th>
                        <th style="text-align:right">Retur</th>
                        <th style="text-align:right">Qty Bersih</th>
                        <th>Satuan</th>
                        <th style="text-align:right">Kasir</th>
                        <th style="text-align:right">DO</th>
                        <th style="text-align:right">Penjualan</th>
                        <th style="text-align:right">%</th>
                    </tr></thead>
                    <tbody id="itemBody"></tbody>
                    <tfoot id="itemFoot"></tfoot>
                </table>
            </div>
        </div>

        {{-- Per Grup --}}
        <div class="card" style="margin-top:20px">
            <div class="card-header">
                <div class="card-title"><i class="fas fa-layer-group text-blue"></i> Rekap per Grup Item</div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr>
                        <th>Grup Item</th>
                        <th style="text-align:right">Jumlah Item</th>
                        <th style="text-align:right">Qty Bersih</th>
                        <th style="text-align:right">Penjualan</th>
                        <th style="text-align:right">%</th>
                    </tr></thead>
                    <tbody id="groupBody"></tbody>
                    <tfoot id="groupFoot"></tfoot>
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
const openItems = new Set();

function fmt(n) {
    return 'Rp ' + Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });
}
function num(n) {
    return Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}
function esc(v) {
    return String(v ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
}
function pct(part, whole) {
    return whole ? (part / whole * 100).toFixed(1) + '%' : '-';
}
function dash(v, f) {
    return v ? f(v) : '<span class="text-muted">-</span>';
}

function setRange(range) {
    const today = new Date();
    const pad   = n => String(n).padStart(2, '0');
    const iso   = d => d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate());
    let from, to;
    if (range === 'today') {
        from = to = iso(today);
    } else if (range === 'yesterday') {
        const y = new Date(today); y.setDate(y.getDate()-1);
        from = to = iso(y);
    } else if (range === 'week') {
        const w = new Date(today); w.setDate(w.getDate()-6);
        from = iso(w); to = iso(today);
    } else if (range === 'month') {
        from = iso(new Date(today.getFullYear(), today.getMonth(), 1)); to = iso(today);
    } else if (range === 'last_month') {
        from = iso(new Date(today.getFullYear(), today.getMonth()-1, 1));
        to   = iso(new Date(today.getFullYear(), today.getMonth(), 0));
    }
    document.getElementById('dateFrom').value = from;
    document.getElementById('dateTo').value   = to;
}

async function fetchReport() {
    const dateFrom = document.getElementById('dateFrom').value;
    const dateTo   = document.getElementById('dateTo').value;
    const source   = document.getElementById('source').value;
    if (!dateFrom || !dateTo) { alert('Pilih rentang tanggal terlebih dahulu.'); return; }

    document.getElementById('loadingState').style.display = 'block';
    document.getElementById('resultArea').style.display   = 'none';
    document.getElementById('errorState').style.display   = 'none';
    const btn = document.getElementById('btnFetch');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> Mengambil...';

    try {
        const res = await fetch('{{ route("sales-item-report.fetch") }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ date_from: dateFrom, date_to: dateTo, source: source }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.error || json.message || 'Gagal mengambil data dari ERP HPY.');
        lastData = json;
        openItems.clear();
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

function renderResult() {
    const d = lastData;
    document.getElementById('resultArea').style.display = 'block';
    const empty = !(d.items || []).length;
    document.getElementById('emptyState').style.display = empty ? 'block' : 'none';
    document.getElementById('dataWrap').style.display  = empty ? 'none' : 'block';
    if (empty) return;

    document.getElementById('rangeLabel').textContent = d.date_from + ' — ' + d.date_to;

    const groupSel = document.getElementById('groupFilter');
    groupSel.innerHTML = '<option value="">Semua grup</option>'
        + d.groups.map(g => `<option value="${esc(g.item_group)}">${esc(g.item_group)}</option>`).join('');
    document.getElementById('search').value = '';

    renderSummary();
    renderItems();
    renderGroups();
}

function statCard(color, icon, value, label) {
    return `<div class="stat-card">
        <div class="stat-icon" style="background:${color}1A;color:${color}"><i class="fas ${icon}"></i></div>
        <div><div class="stat-value money" style="color:${color}">${value}</div><div class="stat-label">${label}</div></div>
    </div>`;
}

function renderSummary() {
    const t = lastData.totals;
    let html = statCard('#4285F4', 'fa-coins', fmt(t.net), `Penjualan bersih · ${num(t.invoice_count)} faktur`);
    html += statCard('#34A853', 'fa-cash-register', fmt(t.pos), `Kasir · ${pct(t.pos, t.net)}`);
    html += statCard('#FBBC04', 'fa-truck', fmt(t.do), `Delivery Order / backoffice · ${pct(t.do, t.net)}`);
    html += statCard('#A142F4', 'fa-box', num(t.item_count), `Item berbeda · qty terjual ${num(t.qty_sold)}`);
    if (t.return_count) {
        html += statCard('#EA4335', 'fa-undo', fmt(t.return_amount), `Retur · ${num(t.return_count)} faktur · qty ${num(t.qty_return)}`);
    }
    if (Math.abs(t.discount) >= 1) {
        html += statCard('#FF7043', 'fa-percent', fmt(t.discount), 'Diskon faktur (sudah dikurangkan)');
    }
    document.getElementById('summary').innerHTML = html;
}

function filteredItems() {
    const q = document.getElementById('search').value.trim().toLowerCase();
    const g = document.getElementById('groupFilter').value;
    return lastData.items.filter(it =>
        (!g || it.item_group === g) &&
        (!q || it.item_name.toLowerCase().includes(q) || it.item_code.toLowerCase().includes(q)));
}

function toggleItem(code) {
    openItems.has(code) ? openItems.delete(code) : openItems.add(code);
    renderItems();
}

function renderItems() {
    const list = filteredItems();
    const grand = lastData.totals.net;
    let body = '';
    const sum = { inv: 0, sold: 0, ret: 0, net_qty: 0, pos: 0, do: 0, net: 0 };

    list.forEach((it, i) => {
        sum.sold += it.qty_sold; sum.ret += it.qty_return; sum.net_qty += it.qty_net;
        sum.pos += it.pos; sum.do += it.do; sum.net += it.net;
        const open = openItems.has(it.item_code);
        body += `<tr style="cursor:pointer" data-code="${esc(it.item_code)}" onclick="toggleItem(this.dataset.code)">`
            + `<td style="text-align:right" class="text-muted">${i + 1}</td>`
            + `<td><i class="fas fa-chevron-${open ? 'down' : 'right'} text-muted" style="font-size:10px;margin-right:6px"></i>`
            + `<span class="font-medium">${esc(it.item_name)}</span><div class="text-sm text-muted" style="margin-left:16px">${esc(it.item_code)}</div></td>`
            + `<td class="text-muted">${esc(it.item_group)}</td>`
            + `<td style="text-align:right">${num(it.invoice_count)}</td>`
            + `<td style="text-align:right">${num(it.qty_sold)}</td>`
            + `<td style="text-align:right;color:#EA4335">${dash(it.qty_return, num)}</td>`
            + `<td style="text-align:right" class="font-medium">${num(it.qty_net)}</td>`
            + `<td class="text-muted">${esc(it.uom)}</td>`
            + `<td style="text-align:right" class="money">${dash(it.pos, fmt)}</td>`
            + `<td style="text-align:right" class="money">${dash(it.do, fmt)}</td>`
            + `<td style="text-align:right" class="money font-medium">${fmt(it.net)}</td>`
            + `<td style="text-align:right" class="text-muted">${pct(it.net, grand)}</td></tr>`;

        if (open) {
            let rows = '';
            it.lines.forEach(l => {
                rows += `<tr${l.is_return ? ' style="color:#EA4335"' : ''}><td style="white-space:nowrap">${esc(l.date)}</td>`
                    + `<td>${esc(l.invoice)}${l.is_return ? ' <span class="badge" style="background:#FCE8E6;color:#C5221F">Retur</span>' : ''}</td>`
                    + `<td>${esc(l.customer)}</td><td>${esc(l.source)}</td>`
                    + `<td style="text-align:right">${num(l.qty)}</td>`
                    + `<td style="text-align:right" class="money">${fmt(l.net)}</td></tr>`;
            });
            body += `<tr><td></td><td colspan="11" style="background:#F8F9FA;padding:8px 12px">
                <table style="width:100%;font-size:13px">
                    <thead><tr><th>Tanggal</th><th>Sales Invoice</th><th>Pelanggan</th><th>Sumber</th>
                    <th style="text-align:right">Qty</th><th style="text-align:right">Nilai</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table></td></tr>`;
        }
    });

    document.getElementById('itemBody').innerHTML = body ||
        '<tr><td colspan="12" style="text-align:center;padding:16px" class="text-muted">Tidak ada item yang cocok</td></tr>';

    const label = list.length === lastData.items.length ? `Total (${list.length} item)` : `Total tersaring (${list.length} dari ${lastData.items.length} item)`;
    document.getElementById('itemFoot').innerHTML =
        `<tr style="border-top:2px solid #DADCE0;font-weight:600"><td></td><td colspan="3">${label}</td>`
        + `<td style="text-align:right">${num(sum.sold)}</td>`
        + `<td style="text-align:right;color:#EA4335">${dash(sum.ret, num)}</td>`
        + `<td style="text-align:right">${num(sum.net_qty)}</td><td></td>`
        + `<td style="text-align:right" class="money">${fmt(sum.pos)}</td>`
        + `<td style="text-align:right" class="money">${fmt(sum.do)}</td>`
        + `<td style="text-align:right" class="money text-blue">${fmt(sum.net)}</td>`
        + `<td style="text-align:right" class="text-muted">${pct(sum.net, grand)}</td></tr>`;
}

function renderGroups() {
    const grand = lastData.totals.net;
    let body = '';
    let items = 0, qty = 0;
    lastData.groups.forEach(g => {
        items += g.item_count; qty += g.qty_net;
        body += `<tr><td class="font-medium">${esc(g.item_group)}</td>`
            + `<td style="text-align:right">${num(g.item_count)}</td>`
            + `<td style="text-align:right">${num(g.qty_net)}</td>`
            + `<td style="text-align:right" class="money">${fmt(g.net)}</td>`
            + `<td style="text-align:right" class="text-muted">${pct(g.net, grand)}</td></tr>`;
    });
    document.getElementById('groupBody').innerHTML = body;
    document.getElementById('groupFoot').innerHTML =
        `<tr style="border-top:2px solid #DADCE0;font-weight:600"><td>Total</td>`
        + `<td style="text-align:right">${num(items)}</td><td style="text-align:right">${num(qty)}</td>`
        + `<td style="text-align:right" class="money text-blue">${fmt(grand)}</td><td></td></tr>`;
}

function exportCsv() {
    if (!lastData) return;
    const sep = ';';
    const q   = v => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const lines = [];

    lines.push(['Kode Item', 'Nama Item', 'Grup', 'Faktur', 'Qty Jual', 'Qty Retur', 'Qty Bersih', 'Satuan',
        'Kasir', 'DO', 'Penjualan'].map(q).join(sep));
    lastData.items.forEach(it => lines.push([it.item_code, it.item_name, it.item_group, it.invoice_count,
        it.qty_sold, it.qty_return, it.qty_net, it.uom, it.pos, it.do, it.net].map(q).join(sep)));
    const t = lastData.totals;
    lines.push(['Total', '', '', t.invoice_count, t.qty_sold, t.qty_return, t.qty_sold - t.qty_return, '', t.pos, t.do, t.net].map(q).join(sep));

    lines.push('');
    lines.push(['Grup Item', 'Jumlah Item', 'Qty Bersih', 'Penjualan'].map(q).join(sep));
    lastData.groups.forEach(g => lines.push([g.item_group, g.item_count, g.qty_net, g.net].map(q).join(sep)));

    lines.push('');
    lines.push(['Tanggal', 'Sales Invoice', 'Pelanggan', 'Sumber', 'Retur', 'Kode Item', 'Nama Item', 'Qty', 'Satuan', 'Nilai'].map(q).join(sep));
    lastData.items.forEach(it => it.lines.forEach(l => lines.push([l.date, l.invoice, l.customer, l.source,
        l.is_return ? 'Ya' : '', it.item_code, it.item_name, l.qty, it.uom, l.net].map(q).join(sep))));

    const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    a.href = url;
    a.download = `penjualan-item_${lastData.date_from}_${lastData.date_to}.csv`;
    a.click();
    URL.revokeObjectURL(url);
}
</script>
@endpush
