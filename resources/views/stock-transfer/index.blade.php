@extends('layouts.app')

@section('title', 'Transfer Barang')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-6px;margin-right:8px;" class="text-blue">
                <path d="M5 12h14M12 5l7 7-7 7"/>
            </svg>
            Transfer Barang
        </h1>
        <p class="page-subtitle">Kirim & terima barang melalui ERP HPY Material Transfer</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="{{ route('stock-transfer.template') }}" class="btn btn-outline" title="Download format CSV untuk upload offline">
            <i class="fas fa-file-csv"></i> Download Template CSV
        </a>
        <button type="button" class="btn btn-outline" onclick="document.getElementById('importCsvModal').style.display='flex'" title="Upload transfer via file CSV">
            <i class="fas fa-upload"></i> Import CSV
        </button>
        <a href="{{ route('stock-transfer.receive.create') }}" class="btn btn-outline">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-3px;margin-right:4px;">
                <path d="M12 5v14M5 12l7 7 7-7"/>
            </svg>
            Terima Barang
        </a>
        <a href="{{ route('stock-transfer.send.create') }}" class="btn btn-primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-3px;margin-right:4px;">
                <path d="M12 19V5M5 12l7-7 7 7"/>
            </svg>
            Kirim Barang
        </a>
    </div>
</div>

{{-- Modal Import CSV --}}
<div id="importCsvModal"
    style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1000;align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:520px;box-shadow:0 8px 40px rgba(0,0,0,.2)">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
            <div style="font-size:16px;font-weight:700"><i class="fas fa-upload text-blue" style="margin-right:8px"></i>Import Transfer via CSV</div>
            <button onclick="document.getElementById('importCsvModal').style.display='none'"
                style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--text3)">&times;</button>
        </div>

        <div class="alert alert-info" style="margin-bottom:16px;font-size:13px">
            <i class="fas fa-info-circle"></i>
            Gunakan fitur ini saat <strong>internet tidak tersedia</strong>. Transfer akan disimpan lokal dan otomatis disinkronkan ke ERP saat kembali online.
            <br>Belum punya template? <a href="{{ route('stock-transfer.template') }}" style="color:var(--blue);font-weight:600">Download Template CSV</a>
        </div>

        <form method="POST" action="{{ route('stock-transfer.import') }}" enctype="multipart/form-data">
            @csrf
            <div class="form-group">
                <label class="form-label">File CSV <span style="color:var(--red)">*</span></label>
                <input type="file" name="csv_file" accept=".csv,.txt" class="form-control" required>
            </div>
            <div class="form-group">
                <label class="form-label">Dari Gudang <span style="color:var(--red)">*</span></label>
                <input type="text" name="from_warehouse" class="form-control"
                    placeholder="Nama gudang asal sesuai ERP" required>
            </div>
            <div class="form-group">
                <label class="form-label">Ke Gudang <span style="color:var(--red)">*</span></label>
                <input type="text" name="to_warehouse" class="form-control"
                    placeholder="Nama gudang tujuan sesuai ERP" required>
            </div>
            <div class="form-group">
                <label class="form-label">Catatan</label>
                <input type="text" name="notes" class="form-control"
                    placeholder="Opsional" maxlength="500">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px">
                <button type="button" class="btn btn-outline"
                    onclick="document.getElementById('importCsvModal').style.display='none'">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-upload"></i> Import Sekarang
                </button>
            </div>
        </form>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success mb-3">{{ session('success') }}</div>
@endif
@if(session('warning'))
    <div class="alert alert-warning mb-3">{{ session('warning') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger mb-3">{{ session('error') }}</div>
@endif

<div class="card">
    <div class="card-header" style="padding:16px 20px;">
        <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
            <input type="text" name="search" value="{{ request('search') }}"
                class="form-control" placeholder="Cari no. transfer / gudang..." style="width:260px;">
            <select name="type" class="form-select" style="width:150px;">
                <option value="">Semua Tipe</option>
                <option value="outgoing" @selected(request('type')==='outgoing')>Kirim</option>
                <option value="incoming" @selected(request('type')==='incoming')>Terima</option>
            </select>
            <select name="status" class="form-select" style="width:150px;">
                <option value="">Semua Status</option>
                <option value="draft" @selected(request('status')==='draft')>Draft</option>
                <option value="submitted" @selected(request('status')==='submitted')>Submitted</option>
                <option value="cancelled" @selected(request('status')==='cancelled')>Dibatalkan</option>
            </select>
            <button type="submit" class="btn btn-outline">Filter</button>
            @if(request()->hasAny(['search','type','status']))
                <a href="{{ route('stock-transfer.index') }}" class="btn btn-ghost">Reset</a>
            @endif
        </form>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No. Transfer</th>
                    <th>Tipe</th>
                    <th>Dari Gudang</th>
                    <th>Ke Gudang</th>
                    <th>ERP HPY Entry</th>
                    <th>Status</th>
                    <th>Sync</th>
                    <th>Tanggal</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transfers as $t)
                <tr>
                    <td><strong>{{ $t->transfer_no }}</strong></td>
                    <td>
                        @if($t->type === 'outgoing')
                            <span class="badge badge-blue">
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align:-1px;margin-right:3px;"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
                                Kirim
                            </span>
                        @else
                            <span class="badge badge-green">
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align:-1px;margin-right:3px;"><path d="M12 5v14M5 12l7 7 7-7"/></svg>
                                Terima
                            </span>
                        @endif
                    </td>
                    <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $t->from_warehouse }}">
                        {{ $t->from_warehouse }}
                    </td>
                    <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $t->to_warehouse }}">
                        {{ $t->to_warehouse }}
                    </td>
                    <td>
                        @if($t->erp_stock_entry)
                            <code style="font-size:12px;color:var(--blue);">{{ $t->erp_stock_entry }}</code>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($t->local_status === 'received')
                            <span class="badge badge-green">Diterima</span>
                        @elseif($t->local_status === 'sent')
                            <span class="badge badge-blue">Dikirim</span>
                        @else
                            <span class="badge badge-gray">Draft</span>
                        @endif
                    </td>
                    <td>
                        @if($t->erp_sync_status === 'synced')
                            <span class="badge badge-green">Synced</span>
                        @elseif($t->erp_sync_status === 'failed')
                            <span class="badge badge-red">Failed</span>
                        @else
                            <span class="badge badge-yellow">Pending</span>
                        @endif
                    </td>
                    <td style="white-space:nowrap;color:var(--text2);font-size:13px;">
                        {{ $t->created_at->format('d/m/Y H:i') }}
                    </td>
                    <td>
                        <a href="{{ route('stock-transfer.show', $t) }}" class="btn btn-sm btn-outline">Detail</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" style="text-align:center;padding:48px;color:var(--text2);">
                        Belum ada data transfer barang
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($transfers->hasPages())
    <div class="pagination-wrap">
        <span style="color:var(--text2);font-size:13px;">
            Menampilkan {{ $transfers->firstItem() }}–{{ $transfers->lastItem() }} dari {{ $transfers->total() }}
        </span>
        <div class="pagination">
            @if($transfers->onFirstPage())
                <span class="page-btn disabled">‹</span>
            @else
                <a href="{{ $transfers->previousPageUrl() }}" class="page-btn">‹</a>
            @endif
            @foreach($transfers->getUrlRange(max(1,$transfers->currentPage()-2), min($transfers->lastPage(),$transfers->currentPage()+2)) as $page => $url)
                <a href="{{ $url }}" class="page-btn {{ $page == $transfers->currentPage() ? 'active' : '' }}">{{ $page }}</a>
            @endforeach
            @if($transfers->hasMorePages())
                <a href="{{ $transfers->nextPageUrl() }}" class="page-btn">›</a>
            @else
                <span class="page-btn disabled">›</span>
            @endif
        </div>
    </div>
    @endif
</div>
@endsection
