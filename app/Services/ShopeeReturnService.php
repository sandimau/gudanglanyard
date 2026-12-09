<?php

namespace App\Services;

use App\Http\Controllers\Traits\ShopeeApi;
use App\Models\Marketplace;
use App\Models\Produk;
use App\Models\ProdukMarketplace;
use App\Models\ProjectMp;
use App\Models\ShopeeReturn;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ShopeeReturnService
{
    use ShopeeApi;

    /**
     * Shopee membatasi rentang waktu get_return_list maksimal 15 hari.
     */
    public const MAX_SYNC_DAYS = 15;

    /**
     * @return array{marketplaces: int, returns: int, created: int, updated: int, details: int, stock_restored: int, stock_skipped: int, failed: int, errors: array<int, string>}
     */
    public function syncAll(int $days = 7, ?int $marketplaceId = null): array
    {
        $summary = [
            'marketplaces' => 0,
            'returns' => 0,
            'created' => 0,
            'updated' => 0,
            'details' => 0,
            'stock_restored' => 0,
            'stock_skipped' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        $query = Marketplace::withoutGlobalScope('cabang')
            ->where('marketplace', 'shopee')
            ->whereNotNull('shop_id');

        if ($marketplaceId) {
            $query->where('id', $marketplaceId);
        }

        foreach ($query->orderBy('id')->get() as $marketplace) {
            $summary['marketplaces']++;
            $result = $this->syncMarketplace($marketplace, $days);

            foreach (['returns', 'created', 'updated', 'details', 'stock_restored', 'stock_skipped', 'failed'] as $key) {
                $summary[$key] += $result[$key];
            }

            foreach ($result['errors'] as $error) {
                if (count($summary['errors']) >= 10) {
                    break;
                }
                $summary['errors'][] = $error;
            }
        }

        return $summary;
    }

    /**
     * @return array{returns: int, created: int, updated: int, details: int, stock_restored: int, stock_skipped: int, failed: int, errors: array<int, string>}
     */
    public function syncMarketplace(Marketplace $marketplace, int $days = 7): array
    {
        $summary = [
            'returns' => 0,
            'created' => 0,
            'updated' => 0,
            'details' => 0,
            'stock_restored' => 0,
            'stock_skipped' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        $days = max(1, min(self::MAX_SYNC_DAYS, $days));
        $to = now()->timestamp;
        $from = now()->subDays($days)->timestamp;
        $page = 1;
        $maxPages = 20;

        do {
            $response = $this->callApi($marketplace, 'returns/get_return_list', [
                'page_no' => $page,
                'page_size' => 100,
                'update_time_from' => $from,
                'update_time_to' => $to,
            ]);

            if (!is_array($response) || !empty($response['error'])) {
                $message = is_array($response)
                    ? ($response['error'] ?? 'response API kosong')
                    : 'response API tidak valid';
                $summary['failed']++;
                $summary['errors'][] = 'Toko ' . ($marketplace->nama ?? $marketplace->id) . ': ' . $message;
                $this->log($marketplace, 'gagal mengambil daftar retur', ['response' => $response]);
                break;
            }

            $rows = $response['response']['return']
                ?? $response['response']['return_list']
                ?? [];

            if (!is_array($rows)) {
                break;
            }

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $summary['returns']++;
                $result = $this->syncReturnRow($marketplace, $row);

                $summary['created'] += $result['created'] ? 1 : 0;
                $summary['updated'] += $result['updated'] ? 1 : 0;
                $summary['details'] += $result['detail'] ? 1 : 0;
                $summary['stock_restored'] += $result['restored'];
                $summary['stock_skipped'] += $result['skipped'];

                if ($result['error']) {
                    $summary['failed']++;
                    if (count($summary['errors']) < 10) {
                        $summary['errors'][] = $result['error'];
                    }
                }
            }

            $more = (bool) ($response['response']['more'] ?? false);
            $page++;
        } while ($more && $page <= $maxPages);

        // Baris yang masuk lewat webhook belum punya detail (item) untuk
        // pengembalian stok. Ambil detailnya di sini supaya webhook tetap cepat.
        $summary = $this->syncPendingDetails($marketplace, $summary);

        return $summary;
    }

    /**
     * Sinkronisasi satu retur berdasarkan return_sn (dipakai webhook/manual).
     */
    public function syncReturnBySn(Marketplace $marketplace, string $returnSn): ?ShopeeReturn
    {
        $returnSn = trim($returnSn);

        if ($returnSn === '') {
            return null;
        }

        $existing = ShopeeReturn::withoutGlobalScope('cabang')
            ->where('return_sn', $returnSn)
            ->first();

        $result = $this->syncReturnRow($marketplace, [
            'return_sn' => $returnSn,
            'order_sn' => $existing?->order_sn,
            'status' => $existing?->status,
        ]);

        return $result['return'];
    }

    /**
     * Update flag project_mps.retur / retur_status berdasarkan data lokal.
     * Dipanggil dari sync maupun webhook push.
     */
    public function refreshProjectReturnFlag(?string $orderSn): void
    {
        $orderSn = trim((string) $orderSn);

        if ($orderSn === '') {
            return;
        }

        $project = ProjectMp::withoutGlobalScope('cabang')
            ->where('nota', $orderSn)
            ->first();

        if (!$project) {
            return;
        }

        $returns = ShopeeReturn::withoutGlobalScope('cabang')
            ->where('order_sn', $orderSn)
            ->get();

        $excluded = $returns->contains(
            fn (ShopeeReturn $return) => in_array(
                strtoupper((string) $return->status),
                ShopeeReturn::OMZET_EXCLUDED_STATUSES,
                true
            )
        );

        $latest = $returns->sortByDesc(
            fn (ShopeeReturn $return) => $return->shopee_update_time?->timestamp ?? 0
        )->first();

        $status = $latest?->status ? mb_substr(strtoupper((string) $latest->status), 0, 10) : null;

        $project->forceFill([
            'retur' => $excluded ? 1 : 0,
            'retur_status' => $status,
        ])->save();
    }

    /**
     * @return array{return: ?ShopeeReturn, created: bool, updated: bool, detail: bool, restored: int, skipped: int, error: ?string}
     */
    protected function syncReturnRow(Marketplace $marketplace, array $row): array
    {
        $returnSn = trim((string) ($row['return_sn'] ?? ''));

        if ($returnSn === '') {
            return [
                'return' => null,
                'created' => false,
                'updated' => false,
                'detail' => false,
                'restored' => 0,
                'skipped' => 0,
                'error' => null,
            ];
        }

        return with_cabang($marketplace->cabang_id, function () use ($marketplace, $row, $returnSn) {
            $orderSn = $this->orderSnFromRow($row);
            $project = $this->findProject($orderSn);
            $existing = ShopeeReturn::withoutGlobalScope('cabang')
                ->where('return_sn', $returnSn)
                ->first();

            $status = strtoupper(trim((string) ($row['status'] ?? $existing?->status ?? '')));
            $statusChanged = $existing && $status !== '' && strtoupper((string) $existing->status) !== $status;

            $attrs = [
                'cabang_id' => $marketplace->cabang_id ?? $project?->cabang_id ?? $existing?->cabang_id,
                'marketplace_id' => $marketplace->id,
                'project_mp_id' => $project?->id ?? $existing?->project_mp_id,
                'shop_id' => (string) ($marketplace->shop_id ?? ''),
                'order_sn' => $orderSn ?? $existing?->order_sn,
                'nota' => $project?->nota ?? $orderSn ?? $existing?->nota,
                'status' => $status ?: null,
                'return_solution' => $row['return_solution'] ?? $existing?->return_solution,
                'refund_amount' => $row['refund_amount'] ?? $existing?->refund_amount,
                'currency' => $row['currency'] ?? $existing?->currency ?? 'IDR',
                'buyer_username' => $row['buyer_username'] ?? $existing?->buyer_username,
                'tracking_number' => $row['tracking_number'] ?? $existing?->tracking_number,
                'logistics_status' => $row['logistics_status'] ?? $existing?->logistics_status,
                'return_refund_request_type' => $row['return_refund_request_type'] ?? $existing?->return_refund_request_type,
                'validation_type' => $row['validation_type'] ?? $existing?->validation_type,
                'due_date' => $this->toDate($row['due_date'] ?? null) ?? $existing?->due_date,
                'shopee_create_time' => $this->toDate($row['create_time'] ?? null) ?? $existing?->shopee_create_time,
                'shopee_update_time' => $this->toDate($row['update_time'] ?? null) ?? $existing?->shopee_update_time,
                'last_synced_at' => now(),
                'raw_payload' => array_merge($existing?->raw_payload ?? [], ['list' => $row]),
            ];

            if ($statusChanged) {
                $attrs['detail_synced_at'] = null;
            }

            if ($existing) {
                $existing->forceFill($attrs)->save();
                $return = $existing;
            } else {
                $return = ShopeeReturn::withoutGlobalScope('cabang')->create($attrs);
            }

            $detailFetched = false;
            $return = ShopeeReturn::withoutGlobalScope('cabang')->find($return->id);

            if ($return && (!$return->detail_synced_at || empty($return->items))) {
                $detailFetched = $this->fetchDetail($marketplace, $return);
                $return = ShopeeReturn::withoutGlobalScope('cabang')->find($return->id);
            }

            $restored = $return ? $this->restoreStockIfCompleted($return) : 0;

            if ($return) {
                $this->refreshProjectReturnFlag($return->order_sn);
            }

            return [
                'return' => $return,
                'created' => !$existing,
                'updated' => (bool) $existing,
                'detail' => $detailFetched,
                'restored' => $restored,
                'skipped' => $restored === 0 && $return && $return->is_completed && !$return->stock_restored_at ? 1 : 0,
                'error' => null,
            ];
        });
    }

    protected function fetchDetail(Marketplace $marketplace, ShopeeReturn $return): bool
    {
        $response = $this->callApi($marketplace, 'returns/get_return_detail', [
            'return_sn' => $return->return_sn,
        ]);

        if (!is_array($response) || !empty($response['error']) || empty($response['response'])) {
            $this->log($marketplace, 'gagal mengambil detail retur', [
                'return_sn' => $return->return_sn,
                'response' => $response,
            ]);
            $return->forceFill(['last_synced_at' => now()])->save();

            return false;
        }

        $detail = $response['response'];
        $status = strtoupper(trim((string) ($detail['status'] ?? $return->status)));

        $return->forceFill([
            'status' => $status ?: $return->status,
            'return_solution' => $detail['return_solution'] ?? $return->return_solution,
            'reason' => $detail['reason'] ?? $return->reason,
            'text_reason' => $detail['text_reason'] ?? $return->text_reason,
            'buyer_username' => $detail['buyer_username']
                ?? data_get($detail, 'user.username')
                ?? $return->buyer_username,
            'refund_amount' => $detail['refund_amount'] ?? $return->refund_amount,
            'currency' => $detail['currency'] ?? $return->currency,
            'tracking_number' => $detail['tracking_number']
                ?? $detail['return_tracking_number']
                ?? $return->tracking_number,
            'logistics_status' => $detail['logistics_status'] ?? $return->logistics_status,
            'return_refund_request_type' => $detail['return_refund_request_type'] ?? $return->return_refund_request_type,
            'validation_type' => $detail['validation_type'] ?? $return->validation_type,
            'due_date' => $this->toDate($detail['due_date'] ?? null) ?? $return->due_date,
            'shopee_create_time' => $this->toDate($detail['create_time'] ?? null) ?? $return->shopee_create_time,
            'shopee_update_time' => $this->toDate($detail['update_time'] ?? null) ?? $return->shopee_update_time,
            'items' => $this->normalizeItems($detail['item'] ?? $detail['items'] ?? $detail['item_list'] ?? []),
            'raw_payload' => array_merge($return->raw_payload ?? [], ['detail' => $detail]),
            'detail_synced_at' => now(),
            'last_synced_at' => now(),
        ])->save();

        return true;
    }

    /**
     * @return array<int, array{item_id: int, model_id: int, item_name: ?string, model_name: ?string, item_sku: ?string, model_sku: ?string, quantity: int, item_price: float, refund_amount: float}>
     */
    protected function normalizeItems($items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $normalized = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $normalized[] = [
                'item_id' => (int) ($item['item_id'] ?? 0),
                'model_id' => (int) ($item['model_id'] ?? 0),
                'item_name' => $item['item_name'] ?? null,
                'model_name' => $item['model_name'] ?? null,
                'item_sku' => $item['item_sku'] ?? null,
                'model_sku' => $item['model_sku'] ?? null,
                'quantity' => (int) ($item['amount'] ?? $item['quantity'] ?? $item['qty'] ?? 0),
                'item_price' => (float) ($item['item_price'] ?? 0),
                'refund_amount' => (float) ($item['refund_amount'] ?? 0),
            ];
        }

        return $normalized;
    }

    protected function restoreStockIfCompleted(ShopeeReturn $return): int
    {
        if ($return->stock_restored_at) {
            return 0;
        }

        if (!in_array(strtoupper((string) $return->status), ShopeeReturn::STOCK_RESTORE_STATUSES, true)) {
            return 0;
        }

        if ($return->is_refund_only) {
            $return->forceFill([
                'stock_restore_note' => 'Refund tanpa pengembalian barang, stok tidak ditambah.',
            ])->save();

            return 0;
        }

        $items = $return->items ?? [];

        if (empty($items)) {
            return 0;
        }

        $cabangId = (int) ($return->cabang_id ?: resolve_cabang_id());

        if ($cabangId <= 0) {
            $return->forceFill(['stock_restore_note' => 'Cabang tidak diketahui, stok belum dikembalikan.'])->save();

            return 0;
        }

        $plan = [];
        $unresolved = [];

        foreach ($items as $item) {
            $quantity = (int) ($item['quantity'] ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            $resolved = $this->resolveItemProduct((int) $return->marketplace_id, $item);

            if (!$resolved) {
                $unresolved[] = (string) ($item['model_sku'] ?? $item['item_sku'] ?? 'item tanpa SKU');

                continue;
            }

            $plan[] = [
                'produk_id' => $resolved['produk_id'],
                'jumlah' => $quantity * $resolved['paket'],
            ];
        }

        if (!empty($unresolved)) {
            $return->forceFill([
                'stock_restore_note' => 'Belum bisa memetakan produk: ' . implode(', ', array_slice($unresolved, 0, 5)),
            ])->save();

            return 0;
        }

        if (empty($plan)) {
            $return->forceFill([
                'stock_restore_note' => 'Tidak ada item retur dengan jumlah lebih dari 0.',
            ])->save();

            return 0;
        }

        DB::transaction(function () use ($return, $plan, $cabangId) {
            $stokService = app(StokService::class);

            foreach ($plan as $row) {
                $stokService->tambah(
                    $row['produk_id'],
                    $cabangId,
                    $row['jumlah'],
                    'ret',
                    'Retur Shopee ' . $return->return_sn
                );
            }

            $return->forceFill([
                'stock_restored_at' => now(),
                'stock_restore_note' => null,
            ])->save();
        });

        return array_sum(array_column($plan, 'jumlah'));
    }

    /**
     * @return array{produk_id: int, paket: int}|null
     */
    protected function resolveItemProduct(int $marketplaceId, array $item): ?array
    {
        if ($marketplaceId <= 0) {
            return null;
        }

        $itemId = (int) ($item['item_id'] ?? 0);
        $modelId = (int) ($item['model_id'] ?? 0);

        if ($itemId > 0) {
            $query = ProdukMarketplace::where('marketplace_id', $marketplaceId)
                ->where('item_id', $itemId);

            if ($modelId > 0) {
                $query->where('model_id', $modelId);
            }

            $mapping = $query->first();

            if (!$mapping && $modelId <= 0) {
                $mapping = ProdukMarketplace::where('marketplace_id', $marketplaceId)
                    ->where('item_id', $itemId)
                    ->first();
            }

            if ($mapping && Produk::find($mapping->produk_id)) {
                return [
                    'produk_id' => (int) $mapping->produk_id,
                    'paket' => max(1, (int) ($mapping->paket ?: 1)),
                ];
            }
        }

        $sku = trim((string) ($item['model_sku'] ?? $item['item_sku'] ?? ''));

        if ($sku !== '' && strtoupper($sku) !== 'NON_PRODUK') {
            try {
                $parsed = app(ProdukCustomService::class)->parseSku($sku);

                if (Produk::find($parsed['produk_id'])) {
                    return [
                        'produk_id' => (int) $parsed['produk_id'],
                        'paket' => max(1, (int) $parsed['paket']),
                    ];
                }
            } catch (\Throwable $e) {
                // SKU retur bisa berupa SKU lama/format lain; lewati saja.
            }
        }

        return null;
    }

    /**
     * @param  array{returns: int, created: int, updated: int, details: int, stock_restored: int, stock_skipped: int, failed: int, errors: array<int, string>}  $summary
     * @return array{returns: int, created: int, updated: int, details: int, stock_restored: int, stock_skipped: int, failed: int, errors: array<int, string>}
     */
    protected function syncPendingDetails(Marketplace $marketplace, array $summary): array
    {
        $pending = ShopeeReturn::withoutGlobalScope('cabang')
            ->where('marketplace_id', $marketplace->id)
            ->whereNull('detail_synced_at')
            ->orderBy('id')
            ->limit(20)
            ->get();

        foreach ($pending as $return) {
            with_cabang($marketplace->cabang_id, function () use ($marketplace, $return, &$summary) {
                $fetched = $this->fetchDetail($marketplace, $return);
                $summary['details'] += $fetched ? 1 : 0;

                $fresh = ShopeeReturn::withoutGlobalScope('cabang')->find($return->id);

                if (!$fresh) {
                    return;
                }

                $summary['stock_restored'] += $this->restoreStockIfCompleted($fresh);
                $this->refreshProjectReturnFlag($fresh->order_sn);
            });
        }

        return $summary;
    }

    protected function findProject(?string $orderSn): ?ProjectMp
    {
        if (!$orderSn) {
            return null;
        }

        return ProjectMp::withoutGlobalScope('cabang')
            ->where('nota', $orderSn)
            ->first();
    }

    protected function orderSnFromRow(array $row): ?string
    {
        $orderSn = trim((string) ($row['order_sn'] ?? $row['ordersn'] ?? ''));

        return $orderSn !== '' ? $orderSn : null;
    }

    protected function callApi(Marketplace $marketplace, string $path, array $params): ?array
    {
        $response = $this->ambilApi($marketplace, $path, $params);

        if (is_array($response) && $this->isTokenApiError($response)) {
            if ($this->refreshMarketplaceToken($marketplace->id)) {
                $fresh = Marketplace::withoutGlobalScope('cabang')->find($marketplace->id);

                if ($fresh) {
                    $response = $this->ambilApi($fresh, $path, $params);
                }
            }
        }

        return is_array($response) ? $response : null;
    }

    protected function toDate($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value;
        }

        if (is_numeric($value)) {
            return Carbon::createFromTimestamp((int) $value);
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function log(?Marketplace $marketplace, string $message, array $context = []): void
    {
        Log::channel('shopee')->error('[retur] ' . $message, array_merge([
            'marketplace_id' => $marketplace?->id,
            'shop_id' => $marketplace?->shop_id,
        ], $context));
    }
}
