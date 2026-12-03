<?php

namespace App\Services;

use App\Http\Controllers\Traits\ShopeeApi;
use App\Models\MarketplaceFormat;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ShopeeAdsService
{
    use ShopeeApi;

    private const PATH = '/api/v2/ads/get_all_cpc_ads_daily_performance';

    /**
     * Nilai hanya berasal dari expense API, bukan top-up atau input manual.
     * @return array<int, array{jumlah: ?float, error: ?string, sampai: string}>
     */
    public function monthlyExpenses(Collection $marketplaces, int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta');
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $end = $start->endOfMonth()->startOfDay()->min($today);
        $results = $pending = $keys = $cachedResults = [];
        $format = null;

        // Endpoint harian memerlukan dua tanggal berbeda. Pada tanggal 1,
        // minta juga hari sebelumnya, tetapi jumlahkan hanya bulan terpilih.
        $requestStart = $start->equalTo($end) ? $start->subDay() : $start;

        foreach ($marketplaces as $marketplace) {
            $id = $marketplace->id;
            if (strtolower($marketplace->marketplace ?? '') !== 'shopee') {
                $results[$id] = $this->unavailable('API iklan hanya tersedia untuk Shopee.', $end);
                continue;
            }
            if ($start->greaterThan($today)) {
                $results[$id] = $this->unavailable('Periode iklan belum dimulai.', $end);
                continue;
            }
            if (!$marketplace->shop_id) {
                $results[$id] = $this->unavailable('Toko belum terhubung ke Shopee.', $end);
                continue;
            }

            $keys[$id] = 'shopee_ads_daily_v1:' . $id . ':' . $marketplace->shop_id . ':' . $start->format('Y-m') . ':' . $end->toDateString();
            $cached = Cache::get($keys[$id]);
            if (is_array($cached)) {
                $results[$id] = $cached;
                $cachedResults[$id] = true;
                continue;
            }

            try {
                $format = $format ?? MarketplaceFormat::shopee();
                if (!$format || !$format->host || !$format->partnerId || !$format->partnerKey) {
                    $results[$id] = $this->unavailable('Konfigurasi API Shopee belum lengkap.', $end);
                    continue;
                }
                $token = $this->ambilToken($marketplace);
                if (!$token) {
                    $results[$id] = $this->unavailable('Token Shopee tidak tersedia. Hubungkan ulang toko.', $end);
                    continue;
                }

                $timestamp = time();
                $params = [
                    'start_date' => $requestStart->format('d-m-Y'),
                    'end_date' => $end->format('d-m-Y'),
                    'partner_id' => (int) $format->partnerId,
                    'timestamp' => $timestamp,
                    'access_token' => $token,
                    'shop_id' => (int) $marketplace->shop_id,
                    'sign' => hash_hmac('sha256', $format->partnerId . self::PATH . $timestamp . $token . $marketplace->shop_id, $format->partnerKey),
                ];
                $options = ['allow_redirects' => false];
                if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                    $options['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
                }
                $pending[$id] = Http::async()->acceptJson()->connectTimeout(5)->timeout(20)
                    ->withOptions($options)
                    ->get(rtrim($format->host, '/') . self::PATH, $params);
            } catch (\Throwable $e) {
                // Jangan tampilkan URL/exception mentah yang mengandung token.
                $results[$id] = $this->unavailable('Koneksi API iklan Shopee gagal.', $end);
            }
        }

        // Permintaan antar-toko paralel; kegagalan satu toko tidak menggagalkan toko lain.
        foreach (Utils::settle($pending)->wait() as $id => $settled) {
            $response = $settled['value'] ?? null;
            $results[$id] = $response instanceof Response
                ? $this->readExpenses($response, $requestStart, $start, $end)
                : $this->unavailable('Koneksi API iklan Shopee gagal. Coba lagi nanti.', $end);
        }

        foreach ($keys as $id => $key) {
            // Cache hasil sukses 15 menit dan kegagalan 1 menit untuk membatasi request.
            if (isset($results[$id]) && !isset($cachedResults[$id])) {
                Cache::put($key, $results[$id], $results[$id]['jumlah'] !== null ? 900 : 60);
            }
        }

        return $results;
    }

    private function readExpenses(Response $response, CarbonImmutable $requestStart, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (!$response->successful()) {
            return $this->unavailable('API iklan Shopee gagal (HTTP ' . $response->status() . ').', $end);
        }
        $data = $response->json();
        if (!is_array($data)) {
            return $this->unavailable('Respons API iklan Shopee tidak valid.', $end);
        }
        if (!empty($data['error'])) {
            $code = is_string($data['error']) ? preg_replace('/[^a-zA-Z0-9_.-]/', '', $data['error']) : 'error';
            return $this->unavailable('Shopee menolak permintaan iklan (' . substr($code, 0, 100) . ').', $end);
        }
        if (!empty($data['warning']) || !isset($data['response']) || !is_array($data['response'])) {
            return $this->unavailable('Data iklan Shopee belum lengkap.', $end);
        }

        $daily = [];
        foreach ($data['response'] as $item) {
            if (!is_array($item) || !isset($item['date'], $item['expense']) || !is_numeric($item['expense'])) {
                return $this->unavailable('Data biaya iklan Shopee tidak valid.', $end);
            }
            try {
                $date = CarbonImmutable::createFromFormat('!d-m-Y', $item['date'], 'Asia/Jakarta');
            } catch (\Throwable $e) {
                return $this->unavailable('Tanggal data iklan Shopee tidak valid.', $end);
            }
            $expense = (float) $item['expense'];
            if (!$date || $date->format('d-m-Y') !== $item['date'] || $date->lessThan($requestStart)
                || $date->greaterThan($end) || isset($daily[$item['date']]) || !is_finite($expense) || $expense < 0) {
                return $this->unavailable('Data harian iklan Shopee tidak valid atau duplikat.', $end);
            }
            $daily[$item['date']] = (int) round($expense * 100);
        }

        $cents = 0;
        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            if (!array_key_exists($date->format('d-m-Y'), $daily)) {
                return $this->unavailable('Data iklan Shopee belum mencakup seluruh tanggal periode.', $end);
            }
            $cents += $daily[$date->format('d-m-Y')];
        }

        return ['jumlah' => $cents / 100, 'error' => null, 'sampai' => $end->toDateString()];
    }

    private function unavailable(string $message, CarbonImmutable $end): array
    {
        return ['jumlah' => null, 'error' => $message, 'sampai' => $end->toDateString()];
    }
}
