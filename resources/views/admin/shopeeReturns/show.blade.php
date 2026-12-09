@extends('layouts.app')

@section('title', 'Detail Retur Shopee')

@section('content')
    @include('layouts.includes.messages')

    @php
        $projectUrl = $shopeeReturn->projectMp
            ? route('projectmp.detail', $shopeeReturn->project_mp_id)
            : null;
    @endphp

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h5 class="mb-0">Retur {{ $shopeeReturn->return_sn }}</h5>
                <span class="badge {{ $shopeeReturn->status_badge }}">{{ $shopeeReturn->status_label }}</span>
            </div>
            <a href="{{ route('shopeeReturn.index') }}" class="btn btn-outline-secondary btn-sm">Kembali</a>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="text-secondary small">Order Shopee</div>
                    @if ($projectUrl)
                        <a href="{{ $projectUrl }}">{{ $shopeeReturn->order_sn ?: $shopeeReturn->nota }}</a>
                    @else
                        {{ $shopeeReturn->order_sn ?: '-' }}
                    @endif
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Toko</div>
                    {{ $shopeeReturn->marketplace->nama ?? '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Pembeli</div>
                    {{ $shopeeReturn->buyer_username ?: '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Dibuat di Shopee</div>
                    {{ $shopeeReturn->shopee_create_time?->format('d-m-Y H:i') ?? '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Update Terakhir Shopee</div>
                    {{ $shopeeReturn->shopee_update_time?->format('d-m-Y H:i') ?? '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Batas Tanggap</div>
                    {{ $shopeeReturn->due_date?->format('d-m-Y H:i') ?? '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Nilai Refund</div>
                    @if ($shopeeReturn->refund_amount !== null)
                        <strong class="text-danger">
                            Rp {{ number_format((float) $shopeeReturn->refund_amount, 0, ',', '.') }}
                            {{ $shopeeReturn->currency }}
                        </strong>
                    @else
                        -
                    @endif
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Jenis Pengajuan</div>
                    {{ $shopeeReturn->return_refund_request_type ?: '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Tipe Validasi</div>
                    {{ $shopeeReturn->validation_type ?: '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Solusi Retur</div>
                    {{ $shopeeReturn->return_solution ?: '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">No. Resi Balik</div>
                    {{ $shopeeReturn->tracking_number ?: '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Status Logistik</div>
                    {{ $shopeeReturn->logistics_status ?: '-' }}
                </div>
                <div class="col-md-4">
                    <div class="text-secondary small">Sinkron Terakhir</div>
                    {{ $shopeeReturn->last_synced_at?->format('d-m-Y H:i') ?? '-' }}
                </div>
                <div class="col-12">
                    <div class="text-secondary small">Alasan Retur</div>
                    {{ $shopeeReturn->reason ?: '-' }}
                </div>
                @if ($shopeeReturn->text_reason)
                    <div class="col-12">
                        <div class="text-secondary small">Keterangan dari Pembeli</div>
                        {{ $shopeeReturn->text_reason }}
                    </div>
                @endif
            </div>

            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <h6 class="mb-0">Produk Retur</h6>
                <div class="text-secondary small">
                    Total {{ number_format($shopeeReturn->total_quantity, 0, ',', '.') }} pcs
                </div>
            </div>
            <div class="table-responsive mb-4">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Produk</th>
                            <th>SKU</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Harga</th>
                            <th class="text-end pe-3">Refund</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($shopeeReturn->items ?? [] as $item)
                            <tr>
                                <td class="ps-3 small">
                                    <div class="fw-semibold">{{ $item['item_name'] ?? '-' }}</div>
                                    @if (!empty($item['model_name']))
                                        <div class="text-muted">{{ $item['model_name'] }}</div>
                                    @endif
                                </td>
                                <td class="small">{{ $item['model_sku'] ?: ($item['item_sku'] ?: '-') }}</td>
                                <td class="text-center">{{ number_format((int) ($item['quantity'] ?? 0), 0, ',', '.') }}</td>
                                <td class="text-end text-nowrap small">
                                    Rp {{ number_format((float) ($item['item_price'] ?? 0), 0, ',', '.') }}
                                </td>
                                <td class="text-end pe-3 text-nowrap small">
                                    Rp {{ number_format((float) ($item['refund_amount'] ?? 0), 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-3">
                                    Detail item belum tersinkron. Jalankan sync retur untuk mengambil detail.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-top pt-3">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="text-secondary small">Status Pengembalian Stok</div>
                        @if ($shopeeReturn->stock_restored_at)
                            <span class="badge bg-success">Stok sudah masuk</span>
                            <span class="text-muted small">
                                {{ $shopeeReturn->stock_restored_at->format('d-m-Y H:i') }}
                            </span>
                        @elseif ($shopeeReturn->is_refund_only)
                            <span class="badge bg-info text-dark">Refund saja</span>
                            <div class="text-muted small mt-1">Tanpa pengembalian barang, stok tidak ditambah.</div>
                        @elseif ($shopeeReturn->is_completed)
                            <span class="badge bg-danger">Belum masuk</span>
                        @else
                            <span class="badge bg-secondary">Menunggu retur selesai</span>
                        @endif
                        @if ($shopeeReturn->stock_restore_note)
                            <div class="text-muted small mt-1">{{ $shopeeReturn->stock_restore_note }}</div>
                        @endif
                    </div>
                    <div class="col-md-6 text-md-end">
                        @if ($projectUrl)
                            <a href="{{ $projectUrl }}" class="btn btn-outline-primary btn-sm">
                                Buka Detail Order
                            </a>
                        @endif
                        <a href="{{ route('shopeeReturn.index', ['q' => $shopeeReturn->order_sn]) }}"
                            class="btn btn-outline-secondary btn-sm">
                            Semua Retur Order Ini
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if (!empty($shopeeReturn->raw_payload))
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <details>
                    <summary class="fw-semibold">Payload mentah dari Shopee</summary>
                    <pre class="mt-3 mb-0 small" style="max-height: 420px; overflow: auto;">{{ json_encode($shopeeReturn->raw_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                </details>
            </div>
        </div>
    @endif
@endsection
