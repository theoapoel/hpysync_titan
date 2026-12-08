@extends('layouts.app')
@section('title','Buka/Tutup Kasir')
@section('content')
@php $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.'); @endphp
<div class="page-header">
    <div><div class="page-title"><i class="fas fa-door-open text-blue"></i> Buka/Tutup Kasir</div></div>
    @if($enabled)
        @if($shift)
        <button class="btn btn-primary" style="background:var(--red);border-color:var(--red)" onclick="showCloseShift()"><i class="fas fa-lock"></i> Tutup Kasir</button>
        @else
        <button class="btn btn-primary" onclick="showOpenShift()"><i class="fas fa-unlock"></i> Buka Kasir</button>
        @endif
    @endif
</div>

@if(! $enabled)
<div class="card" style="padding:18px">
    <b>Fitur Buka/Tutup Kasir sedang dimatikan.</b>
    <p style="color:var(--text3);font-size:13px;margin-top:6px">Aktifkan "Wajib Buka/Tutup Kasir" di menu Pengaturan Toko.</p>
</div>
@else
<div class="card" style="padding:18px;margin-bottom:16px">
    @if($shift)
    <div style="display:flex;flex-wrap:wrap;gap:24px;align-items:center">
        <div><span class="badge badge-green" style="font-size:13px">KASIR TERBUKA</span></div>
        <div><div style="font-size:11px;color:var(--text3)">Dibuka</div><b>{{ $shift->opened_at->timezone(\App\Models\Setting::get('timezone','Asia/Jakarta') ?: 'Asia/Jakarta')->isoFormat('D MMM YYYY HH:mm') }}</b></div>
        <div><div style="font-size:11px;color:var(--text3)">Oleh</div><b>{{ $shift->user->name ?? '-' }}</b></div>
        <div><div style="font-size:11px;color:var(--text3)">Modal Kas Awal</div><b>{{ $rp($shift->opening_cash) }}</b></div>
        <div><div style="font-size:11px;color:var(--text3)">Transaksi shift ini</div><b>{{ $sales['count'] }} ({{ $rp($sales['total']) }})</b></div>
        <div><div style="font-size:11px;color:var(--text3)">POS Opening Entry</div>
            <b>{{ $shift->erp_opening_entry ?: 'Belum terkirim (dibuka offline)' }}</b></div>
    </div>
    @else
    <div style="display:flex;gap:16px;align-items:center">
        <span class="badge badge-red" style="font-size:13px">KASIR TERTUTUP</span>
        <span style="color:var(--text3);font-size:13px">Buka kasir dan isi modal kas awal untuk mulai bertransaksi.</span>
    </div>
    @endif
    @if($pendingSync > 0)
    <p style="margin-top:12px;font-size:13px;color:var(--red)"><i class="fas fa-exclamation-triangle"></i> {{ $pendingSync }} transaksi belum terkirim ke ERP HPY. Kirim dulu lewat menu Sync sebelum tutup kasir.</p>
    @endif
</div>
@endif

<div class="card">
    <div class="card-header"><b>Riwayat Shift</b></div>
    <div class="table-wrap">
        <table>
            <thead><tr>
                <th>#</th><th>Buka</th><th>Tutup</th><th>Dibuka oleh</th><th>Ditutup oleh</th>
                <th style="text-align:right">Modal Awal</th><th style="text-align:right">Penjualan</th><th style="text-align:right">Trx</th>
                <th style="text-align:right">Kas Sistem</th><th style="text-align:right">Kas Fisik</th><th style="text-align:right">Selisih</th>
                <th>Opening Entry</th><th>Closing Entry</th><th>Aksi</th>
            </tr></thead>
            <tbody>
            @php $tz = \App\Models\Setting::get('timezone','Asia/Jakarta') ?: 'Asia/Jakarta'; @endphp
            @forelse($history as $h)
            <tr>
                <td>{{ $h->id }}</td>
                <td>{{ $h->opened_at->timezone($tz)->isoFormat('D/M/YY HH:mm') }}</td>
                <td>{{ $h->closed_at ? $h->closed_at->timezone($tz)->isoFormat('D/M/YY HH:mm') : '-' }}</td>
                <td>{{ $h->user->name ?? '-' }}</td>
                <td>{{ $h->status === 'closed' ? ($h->closer->name ?? ($h->user->name ?? '-')) : '-' }}</td>
                <td class="money" style="text-align:right">{{ $rp($h->opening_cash) }}</td>
                <td class="money" style="text-align:right">{{ $h->status === 'closed' ? $rp($h->total_sales) : '-' }}</td>
                <td style="text-align:right">{{ $h->status === 'closed' ? $h->invoice_count : '-' }}</td>
                <td class="money" style="text-align:right">{{ $h->status === 'closed' ? $rp($h->expected_cash) : '-' }}</td>
                <td class="money" style="text-align:right">{{ $h->status === 'closed' ? $rp($h->counted_cash) : '-' }}</td>
                <td class="money" style="text-align:right;color:{{ (float) $h->cash_difference < 0 ? 'var(--red)' : 'inherit' }}">
                    {{ $h->status === 'closed' ? ((float) $h->cash_difference < 0 ? '-' : '').$rp(abs((float) $h->cash_difference)) : '-' }}</td>
                <td>{{ $h->erp_opening_entry ?: '-' }}</td>
                <td>{{ $h->erp_closing_entry ?: '-' }}</td>
                <td>
                    @if($h->status === 'closed')
                    <a class="btn btn-outline btn-sm" target="_blank" href="{{ route('pos-shift.receipt', $h) }}"><i class="fas fa-print"></i> Cetak</a>
                    @else
                    <span class="badge badge-green">Terbuka</span>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="14" style="text-align:center;color:var(--text3);padding:24px">Belum ada shift.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div style="padding:12px">{{ $history->links() }}</div>
</div>
@endsection

@push('scripts')
@if($enabled)
<script>
    window.SHIFT_PAGE = true;
    function fmt(n) { return parseFloat(n||0).toLocaleString('id-ID',{minimumFractionDigits:0}); }
    function closeModal(id) { document.getElementById(id).classList.remove('show'); }
    // Modal shift memakai jenis toast 'ok'/'err' milik layar kasir.
    const _toast = toast;
    toast = (msg, type) => _toast(msg, type === 'err' ? 'error' : (type === 'warn' ? 'warning' : 'success'));
</script>
@include('pos._shift')
@endif
@endpush
