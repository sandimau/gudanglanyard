<?php

namespace App\Http\Controllers\Webhook;

use App\Models\Marketplace;
use App\Models\ProjectMp;
use App\Models\ShopeeReturn;
use App\Services\ShopeeReturnService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ShopeeApi;

class ShopeeLivePushController extends Controller
{
    use ShopeeApi;
    /**
     * Handle Shopee Live Push callback
     *
     * Endpoint ini menerima notifikasi dari Shopee Live Push
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle(Request $request)
    {
        // Log semua request untuk debugging
        Log::channel('shopee')->info('Shopee Live Push Received', [
            'headers' => $request->headers->all(),
            'body' => $request->all(),
            'ip' => $request->ip(),
        ]);

        try {
            // Ambil data dari request
            $data = $request->all();

            // Verifikasi signature jika diperlukan (opsional)
            // $this->verifySignature($request);

            // Proses berdasarkan tipe event
            $eventType = $data['type'] ?? $data['event_type'] ?? null;

            switch ($eventType) {
                case 'live_start':
                    $this->handleLiveStart($data);
                    break;

                case 'live_end':
                    $this->handleLiveEnd($data);
                    break;

                case 'live_order':
                    $this->handleLiveOrder($data);
                    break;

                case 'live_product':
                    $this->handleLiveProduct($data);
                    break;

                default:
                    Log::channel('shopee')->info('Unknown event type', ['type' => $eventType, 'data' => $data]);
                    break;
            }

            // Shopee mengharapkan response 200 OK
            return response()->json([
                'code' => 0,
                'message' => 'success'
            ], 200);
        } catch (\Exception $e) {
            Log::channel('shopee')->error('Shopee Live Push Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Tetap return 200 agar Shopee tidak retry terus-menerus
            return response()->json([
                'code' => 0,
                'message' => 'received'
            ], 200);
        }
    }

    /**
     * Handle live streaming dimulai
     */
    protected function handleLiveStart(array $data)
    {
        Log::channel('shopee')->info('Live Started', $data);

        // Tambahkan logic Anda di sini
        // Contoh: kirim notifikasi, update status, dll
    }

    /**
     * Handle live streaming berakhir
     */
    protected function handleLiveEnd(array $data)
    {
        Log::channel('shopee')->info('Live Ended', $data);

        // Tambahkan logic Anda di sini
        // Contoh: update statistik, simpan ringkasan, dll
    }

    /**
     * Handle order dari live streaming
     */
    protected function handleLiveOrder(array $data)
    {
        Log::channel('shopee')->info('Live Order Received', $data);

        // Tambahkan logic Anda di sini
        // Contoh: buat order baru, update stok, dll
    }

    /**
     * Handle update produk dari live streaming
     */
    protected function handleLiveProduct(array $data)
    {
        Log::channel('shopee')->info('Live Product Update', $data);

        // Tambahkan logic Anda di sini
    }

    /**
     * Verifikasi signature dari Shopee (opsional)
     * Gunakan Live Push Partner Key untuk verifikasi
     */
    protected function verifySignature(Request $request): bool
    {
        $partnerKey = config('services.shopee.live_push_partner_key');

        if (empty($partnerKey)) {
            return true; // Skip verification jika key tidak diset
        }

        $signature = $request->header('X-Shopee-Signature') ?? $request->header('signature');
        $timestamp = $request->header('X-Shopee-Timestamp') ?? $request->header('timestamp');
        $body = $request->getContent();

        // Buat expected signature
        $expectedSignature = hash_hmac('sha256', $timestamp . $body, $partnerKey);

        if (!hash_equals($expectedSignature, $signature)) {
            Log::channel('shopee')->warning('Invalid signature', [
                'expected' => $expectedSignature,
                'received' => $signature
            ]);
            throw new \Exception('Invalid signature');
        }

        return true;
    }

    public function auth()
    {
        $id = request()->route('id') ?? request()->get('id');
        $code = request()->input('code'); // Authorization code received from Shopee
        $shopId = (int)request()->input('shop_id');

        $config = Marketplace::withoutGlobalScope('cabang')->find($id);

        if (!$config) {
            Log::channel('shopee')->error('Shopee auth callback - marketplace tidak ditemukan', [
                'id' => $id,
                'shop_id' => $shopId,
                'query' => request()->all(),
            ]);
            return redirect()->route('marketplaces.index')
                ->with('error', 'Otorisasi Shopee gagal: data marketplace (id) tidak ditemukan.');
        }

        if (!$code || !$shopId) {
            Log::channel('shopee')->error('Shopee auth callback - code/shop_id kosong', [
                'id' => $id,
                'code' => $code,
                'shop_id' => $shopId,
            ]);
            return redirect()->route('marketplaces.index')
                ->with('error', 'Otorisasi Shopee gagal: code atau shop_id tidak diterima dari Shopee.');
        }

        // Exchange authorization code for access token and refresh token
        $tokens = $this->ambilTokenPertama($code, $shopId);

        if (!$tokens) {
            return redirect()->route('marketplaces.index')
                ->with('error', 'Gagal mendapatkan token dari Shopee. Silakan coba otorisasi ulang.');
        }

        $accessToken = $tokens['access_token'];
        $refreshToken = $tokens['refresh_token'];
        $accessExpired = $tokens['access_expired'];

        $config->update(
            [
                'shop_id' => $shopId,
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'access_expired' => $accessExpired,
            ]
        );

        $toko = $this->ambilApi($config->fresh(), "shop/get_shop_info");

        if (isset($toko['expire_time'])) {
            $expired = date('Y-m-d H:i:s', $toko['expire_time']);

            $config->update(
                [
                    'autosinkron' => $toko['shop_name'],
                    'autosinkron_expired' => $expired,
                ]
            );
        }

        return redirect()->route('marketplaces.index')->with('success', 'Berhasil terhubung dengan Shopee: ' . ($toko['shop_name'] ?? 'Unknown'));
    }

    public function push()
    {
        $hasil = request()->all();

        try {
            // Push retur punya bentuk data berbeda dari push order. Kalau
            // diproses sebagai order, status buffer order bisa rusak.
            if ($this->handleReturnPush($hasil)) {
                return response('', 200);
            }
        } catch (\Exception $e) {
            Log::channel('shopee')->error('Shopee Return Push Error', [
                'error' => $e->getMessage(),
                'body' => $hasil,
            ]);

            return response('', 500);
        }

        try {
            $nota = $hasil['data']['ordersn'] ?? null;

            if ($nota) {
                DB::table('marketplace_buffers')->upsert([[
                    'shop_id' => $hasil['shop_id'] ?? null,
                    'nota' => $nota,
                    'mp' => 'shopee',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'status' => $hasil['data']['status'] ?? null,
                ]], ['nota'], ['updated_at', 'status']);
            }
        } catch (\Exception $e) {
            Log::channel('shopee')->error('Shopee Push Error', [
                'error' => $e->getMessage(),
                'body' => $hasil,
            ]);
        }

        // Shopee mengharapkan response 2xx dengan body kosong
        return response('', 200);
    }

    /**
     * Simpan notifikasi return_updates_push. Detail item & pengembalian stok
     * dikerjakan cron shopee:sync-returns supaya webhook tetap cepat.
     */
    private function handleReturnPush(array $hasil): bool
    {
        $data = $hasil['data'] ?? null;

        if (!is_array($data)) {
            return false;
        }

        $returnSn = trim((string) ($data['return_sn'] ?? $data['returnsn'] ?? ''));

        if ($returnSn === '') {
            return false;
        }

        $shopId = $hasil['shop_id'] ?? ($data['shop_id'] ?? null);
        $marketplace = Marketplace::withoutGlobalScope('cabang')
            ->where('shop_id', $shopId)
            ->first();

        $orderSn = trim((string) ($data['order_sn'] ?? $data['ordersn'] ?? ''));
        $orderSn = $orderSn !== '' ? $orderSn : null;
        $statusUpdate = collect($data['updated_values'] ?? [])
            ->where('update_field', 'return_status')
            ->sortByDesc('update_time', SORT_NUMERIC)
            ->first();
        $status = strtoupper(trim((string) ($statusUpdate['new_value'] ?? $data['status'] ?? '')));
        $updateTime = $this->pushTimestamp($statusUpdate['update_time'] ?? $data['update_time'] ?? $hasil['timestamp'] ?? null);

        $project = $orderSn
            ? ProjectMp::withoutGlobalScope('cabang')->where('nota', $orderSn)->first()
            : null;

        $existing = ShopeeReturn::withoutGlobalScope('cabang')
            ->where('return_sn', $returnSn)
            ->first();

        if ($updateTime && $existing?->shopee_update_time?->gt($updateTime)) {
            return true;
        }

        $statusChanged = $existing && $status !== ''
            && strtoupper((string) $existing->status) !== $status;

        $attrs = [
            'return_sn' => $returnSn,
            'cabang_id' => $marketplace?->cabang_id ?? $project?->cabang_id ?? $existing?->cabang_id,
            'marketplace_id' => $marketplace?->id ?? $existing?->marketplace_id,
            'project_mp_id' => $project?->id ?? $existing?->project_mp_id,
            'shop_id' => $shopId ?? $existing?->shop_id,
            'order_sn' => $orderSn ?? $existing?->order_sn,
            'nota' => $project?->nota ?? $orderSn ?? $existing?->nota,
            'status' => $status ?: $existing?->status,
            'return_solution' => $data['return_solution'] ?? $existing?->return_solution,
            'refund_amount' => $data['refund_amount'] ?? $existing?->refund_amount,
            'currency' => $data['currency'] ?? $existing?->currency,
            'buyer_username' => $data['buyer_username'] ?? $existing?->buyer_username,
            'tracking_number' => $data['tracking_number'] ?? $existing?->tracking_number,
            'logistics_status' => $data['logistics_status'] ?? $existing?->logistics_status,
            'shopee_update_time' => $updateTime ?? $existing?->shopee_update_time,
            'last_synced_at' => now(),
        ];

        if (!$existing) {
            $attrs['shopee_create_time'] = $this->pushTimestamp($data['create_time'] ?? null);
        }

        if ($statusChanged) {
            // Minta cron mengambil detail terbaru sebelum stok dikembalikan.
            $attrs['detail_synced_at'] = null;
        }

        $raw = $existing?->raw_payload ?? [];
        $raw['push'] = $hasil;
        $attrs['raw_payload'] = $raw;

        DB::transaction(function () use ($existing, $attrs) {
            $return = $existing ?? new ShopeeReturn;
            $return->forceFill($attrs)->save();
            app(ShopeeReturnService::class)->refreshProjectReturnFlag($return->order_sn);
        });

        Log::channel('shopee')->info('Shopee Return Push', [
            'return_sn' => $returnSn,
            'order_sn' => $orderSn,
            'status' => $status,
        ]);

        return true;
    }

    private function pushTimestamp($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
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

    /**
     * Manual refresh token menggunakan refresh_token dari database
     *
     * URL: /shopee/manualRefresh?id={marketplace_id}
     */
    public function manualRefreshToken($id = null)
    {
        // Bisa dipanggil dari route (?id=...) atau internal cron/controller.
        $id = $id ?? request()->get('id');

        // Validasi input
        if (!$id) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter id tidak ada',
                'example' => url('/shopee/manualRefresh') . '?id=1'
            ], 400);
        }

        $config = Marketplace::withoutGlobalScope('cabang')->find($id);

        if (!$config) {
            return response()->json([
                'success' => false,
                'message' => 'Marketplace dengan id ' . $id . ' tidak ditemukan'
            ], 404);
        }

        // Ambil data dari database
        $refreshToken = $config->refresh_token;
        $shopId = (int) $config->shop_id;

        if (!$refreshToken || !$shopId) {
            return response()->json([
                'success' => false,
                'message' => 'Data refresh_token atau shop_id tidak ada di database. Silakan otorisasi ulang.',
                'data' => [
                    'refresh_token' => $refreshToken ? 'ada' : 'tidak ada',
                    'shop_id' => $shopId ?: 'tidak ada',
                ]
            ], 400);
        }

        try {
            $accessToken = $this->refreshMarketplaceToken($config->id);

            if ($accessToken) {
                $config = $config->fresh();

                // Ambil info toko
                $toko = $this->ambilApi($config, "shop/get_shop_info");

                if (isset($toko['shop_name'])) {
                    $expired = date('Y-m-d H:i:s', $toko['expire_time'] ?? time() + 86400);
                    $config->update([
                        'autosinkron' => $toko['shop_name'],
                        'autosinkron_expired' => $expired,
                    ]);
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Token berhasil di-refresh dan disimpan!',
                    'data' => [
                        'marketplace_id' => $id,
                        'shop_id' => $shopId,
                        'shop_name' => $toko['shop_name'] ?? null,
                        'access_token' => substr($accessToken, 0, 10) . '...',
                        'expire_in' => max(0, ($config->access_expired ?? time()) - time()) . ' detik',
                        'expire_at' => date('Y-m-d H:i:s', $config->access_expired ?? time()),
                    ]
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal refresh token. Refresh token mungkin sudah expired (>30 hari). Silakan otorisasi ulang.',
                ], 400);
            }
        } catch (\Exception $e) {
            Log::error('Manual Refresh Token Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ], 500);
        }
    }
}
