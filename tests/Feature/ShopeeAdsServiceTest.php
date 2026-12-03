<?php

namespace Tests\Feature;

use App\Models\Marketplace;
use App\Services\ShopeeAdsService;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\Create;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShopeeAdsServiceTest extends TestCase
{
    private ShopeeAdsService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Cache::flush();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Jakarta'));
        Http::preventStrayRequests();
        Schema::create('marketplace_formats', function (Blueprint $table) {
            $table->id();
            $table->string('marketplace');
            $table->string('jenis');
            $table->string('host');
            $table->integer('partnerId');
            $table->string('partnerKey');
        });
        DB::table('marketplace_formats')->insert([
            'marketplace' => 'shopee', 'jenis' => 'order', 'host' => 'https://partner.shopeemobile.com/',
            'partnerId' => 123, 'partnerKey' => 'test-key',
        ]);
        $this->service = new class extends ShopeeAdsService {
            public function ambilToken($marketplace)
            {
                return 'test-token';
            }
        };
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function shop(int $id = 1): Marketplace
    {
        return new Marketplace(['id' => $id, 'shop_id' => 1000 + $id, 'marketplace' => 'shopee']);
    }

    private function days(float $expense = 10.25): array
    {
        return array_map(fn ($day) => ['date' => sprintf('%02d-11-2026', $day), 'expense' => $expense], range(1, 30));
    }

    public function test_expense_bulanan_dari_api_ditandatangani_dan_cache_tidak_diperpanjang_setiap_dibaca(): void
    {
        Http::fake(['*' => Http::response(['error' => '', 'response' => $this->days()])]);
        $shops = collect([$this->shop()]);
        $result = $this->service->monthlyExpenses($shops, 2026, 11);
        $this->assertEquals(307.5, $result[1]['jumlah']);
        $this->assertNull($result[1]['error']);
        Http::assertSent(function ($request) {
            $this->assertSame('GET', $request->method());
            $this->assertStringStartsWith('https://partner.shopeemobile.com/api/v2/ads/get_all_cpc_ads_daily_performance?', $request->url());
            $this->assertSame('01-11-2026', $request['start_date']);
            $this->assertSame('30-11-2026', $request['end_date']);
            $this->assertSame(hash_hmac('sha256', '123/api/v2/ads/get_all_cpc_ads_daily_performance' . $request['timestamp'] . 'test-token1001', 'test-key'), $request['sign']);
            return true;
        });
        $this->travel(10)->minutes();
        $this->service->monthlyExpenses($shops, 2026, 11);
        Http::assertSentCount(1);
        $this->travel(6)->minutes();
        $this->service->monthlyExpenses($shops, 2026, 11);
        Http::assertSentCount(2);
    }

    public function test_nol_sah_dan_kegagalan_toko_lain_tidak_menghilangkan_hasil_toko_sukses(): void
    {
        Http::fake(fn ($request) => $request['shop_id'] == 1001
            ? Http::response(['response' => $this->days(0)])
            : Create::rejectionFor(new \RuntimeException('Secret URL with access_token=test-token')));
        $result = $this->service->monthlyExpenses(collect([$this->shop(), $this->shop(2)]), 2026, 11);
        $this->assertEquals(0, $result[1]['jumlah']);
        $this->assertNull($result[1]['error']);
        $this->assertNull($result[2]['jumlah']);
        $this->assertStringNotContainsString('test-token', $result[2]['error']);
    }

    public function test_data_kosong_parsial_duplikat_warning_dan_error_tidak_dianggap_nol(): void
    {
        $cases = [
            ['response' => []],
            ['response' => array_slice($this->days(), 0, 29)],
            ['response' => array_merge($this->days(), [$this->days()[0]])],
            ['response' => [['date' => '01-11-2026']]],
            ['response' => [['date' => '31-11-2026', 'expense' => 100]]],
            ['response' => $this->days(-1)],
            ['warning' => 'partial', 'response' => $this->days()],
            ['error' => 'error_auth', 'message' => 'No permission'],
        ];
        $sequence = Http::sequence();
        foreach ($cases as $data) {
            $sequence->push($data);
        }
        $sequence->push('invalid JSON')->push([], 500);
        Http::fake(['*' => $sequence]);
        foreach (range(1, count($cases) + 2) as $id) {
            $result = $this->service->monthlyExpenses(collect([$this->shop($id)]), 2026, 11);
            $this->assertNull($result[$id]['jumlah']);
            $this->assertNotEmpty($result[$id]['error']);
        }
    }

    public function test_bulan_berjalan_dibatasi_hari_ini_dan_tanggal_satu_tidak_menjumlahkan_bulan_lalu(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Jakarta'));
        Http::fake(['*' => Http::response(['response' => [
            ['date' => '30-11-2026', 'expense' => 999999],
            ['date' => '01-12-2026', 'expense' => 500],
        ]])]);
        $result = $this->service->monthlyExpenses(collect([$this->shop()]), 2026, 12);
        $this->assertEquals(500, $result[1]['jumlah']);
        $this->assertSame('2026-12-01', $result[1]['sampai']);
        Http::assertSent(fn ($request) => $request['start_date'] === '30-11-2026' && $request['end_date'] === '01-12-2026');
    }

    public function test_bulan_mendatang_dan_toko_non_shopee_tidak_memanggil_api(): void
    {
        Http::fake();
        $result = $this->service->monthlyExpenses(collect([$this->shop()]), 2027, 1);
        $this->assertNull($result[1]['jumlah']);
        $shop = $this->shop();
        $shop->marketplace = 'tiktok';
        $result = $this->service->monthlyExpenses(collect([$shop]), 2026, 11);
        $this->assertNull($result[1]['jumlah']);
        Http::assertNothingSent();
    }
}
