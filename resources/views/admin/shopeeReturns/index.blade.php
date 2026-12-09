@extends('layouts.app')

@section('title')
    Retur Shopee
@endsection

@section('content')
    <div class="shopee-return-page">
        @include('layouts.includes.messages')

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                    <div>
                        <h5 class="mb-1 fw-semibold">Retur Shopee</h5>
                        <div class="text-secondary small">
                            Daftar retur/refund dari Shopee. Saat retur berstatus selesai, stok produk otomatis
                            dikembalikan dan order dikeluarkan dari perhitungan omzet.
                        </div>
                    </div>
                    <form action="{{ route('shopeeReturn.sync') }}" method="post"
                        onsubmit="return confirm('Sinkron retur 15 hari terakhir dari semua toko Shopee sekarang?');">
                        {{ csrf_field() }}
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                            Sync Retur Sekarang
                        </button>
                    </form>
                </div>

                <div class="overflow-auto mb-3">
                    <form action="{{ route('shopeeReturn.index') }}" method="get"
                        class="d-grid gap-2 align-items-end"
                        style="grid-template-columns: minmax(220px, 1fr) 150px 170px 140px 140px auto; min-width: 900px;">
                        <div>
                            <label class="form-label small text-secondary mb-1">Cari</label>
                            <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm w-100"
                                placeholder="Return SN / order / pembeli" style="min-width: 0;">
                        </div>
                        <div>
                            <label class="form-label small text-secondary mb-1">Status</label>
                            <select name="status" class="form-select form-select-sm w-100" style="min-width: 0;">
                                <option value="">Semua status</option>
                                @foreach ($statuses as $statusOption)
                                    <option value="{{ $statusOption }}" {{ $status === $statusOption ? 'selected' : '' }}>
                                        {{ $statusOption }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label small text-secondary mb-1">Toko</label>
                            <select name="marketplace_id" class="form-select form-select-sm w-100" style="min-width: 0;">
                                <option value="">Semua toko</option>
                                @foreach ($marketplaces as $marketplace)
                                    <option value="{{ $marketplace->id }}"
                                        {{ (int) $marketplaceId === (int) $marketplace->id ? 'selected' : '' }}>
                                        {{ $marketplace->nama }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label small text-secondary mb-1">Dari</label>
                            <input type="date" name="dari" value="{{ $dari }}" class="form-control form-control-sm w-100">
                        </div>
                        <div>
                            <label class="form-label small text-secondary mb-1">Sampai</label>
                            <input type="date" name="sampai" value="{{ $sampai }}"
                                class="form-control form-control-sm w-100">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap">Filter</button>
                    </form>
                </div>

                <div class="row g-2">
                    <div class="col-6 col-md-3 col-xl">
                        <div class="border rounded p-2 h-100">
                            <div class="text-secondary small">Total Retur</div>
                            <div class="fs-5 fw-semibold">{{ number_format($stats['total'], 0, ',', '.') }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <div class="border rounded p-2 h-100">
                            <div class="text-secondary small">Perlu Proses</div>
                            <div class="fs-5 fw-semibold text-warning">
                                {{ number_format($stats['requested'], 0, ',', '.') }}
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <div class="border rounded p-2 h-100">
                            <div class="text-secondary small">Selesai</div>
                            <div class="fs-5 fw-semibold text-success">
                                {{ number_format($stats['completed'], 0, ',', '.') }}
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <div class="border rounded p-2 h-100">
                            <div class="text-secondary small">Refund Selesai</div>
                            <div class="fs-5 fw-semibold text-danger">
                                Rp {{ number_format((float) $stats['refund'], 0, ',', '.') }}
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <div class="border rounded p-2 h-100">
                            <div class="text-secondary small">Stok Belum Masuk</div>
                            <div class="fs-5 fw-semibold {{ $stats['belum_stok'] > 0 ? 'text-danger' : 'text-success' }}">
                                {{ number_format($stats['belum_stok'], 0, ',', '.') }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Tanggal</th>
                                <th>Return / Order</th>
                                <th>Toko</th>
                                <th>Pembeli</th>
                                <th>Status</th>
                                <th class="text-end">Refund</th>
                                <th>Stok</th>
                                <th class="text-end pe-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($returns as $return)
                                @php
                                    $projectUrl = $return->projectMp
                                        ? route('projectmp.detail', $return->project_mp_id)
                                        : null;
                                    $tanggal = $return->shopee_create_time ?: $return->created_at;
                                @endphp
                                <tr>
                                    <td class="ps-3 text-nowrap small">
                                        {{ $tanggal?->format('d-m-Y H:i') ?? '-' }}
                                    </td>
                                    <td class="small">
                                        <a href="{{ route('shopeeReturn.show', $return) }}"
                                            class="fw-semibold text-decoration-none">
                                            {{ $return->return_sn }}
                                        </a>
                                        <div class="text-muted">
                                            @if ($projectUrl)
                                                <a href="{{ $projectUrl }}" class="text-muted text-decoration-none">
                                                    {{ $return->order_sn ?: $return->nota ?: '-' }}
                                                </a>
                                            @else
                                                {{ $return->order_sn ?: $return->nota ?: '-' }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="small">{{ $return->marketplace->nama ?? '-' }}</td>
                                    <td class="small">{{ $return->buyer_username ?: '-' }}</td>
                                    <td>
                                        <span class="badge {{ $return->status_badge }}">
                                            {{ $return->status_label }}
                                        </span>
                                        @if ($return->return_refund_request_type)
                                            <div class="text-muted small text-nowrap">
                                                {{ $return->return_refund_request_type }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap small">
                                        @if ($return->refund_amount !== null)
                                            Rp {{ number_format((float) $return->refund_amount, 0, ',', '.') }}
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="small text-nowrap">
                                        @if ($return->stock_restored_at)
                                            <span class="badge bg-success">Masuk</span>
                                            <div class="text-muted">
                                                {{ $return->stock_restored_at->format('d-m-Y H:i') }}
                                            </div>
                                        @elseif ($return->is_refund_only)
                                            <span class="badge bg-info text-dark">Refund saja</span>
                                            <div class="text-muted">Tanpa pengembalian barang</div>
                                        @elseif ($return->is_completed)
                                            <span class="badge bg-danger">Belum masuk</span>
                                            @if ($return->stock_restore_note)
                                                <div class="text-muted" style="max-width: 220px; white-space: normal;">
                                                    {{ $return->stock_restore_note }}
                                                </div>
                                            @endif
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-3 text-nowrap">
                                        <a href="{{ route('shopeeReturn.show', $return) }}"
                                            class="btn btn-outline-secondary btn-sm">Detail</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">
                                        Belum ada retur Shopee. Klik "Sync Retur Sekarang" untuk mengambil data terbaru.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($returns->hasPages())
                <div class="card-footer bg-white border-0">
                    {{ $returns->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
