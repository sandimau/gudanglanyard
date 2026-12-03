<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\MarketplaceController;
use App\Models\Marketplace;
use App\Services\ShopeeAdsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MarketplaceAnalisaTest extends TestCase
{
    private array $adsResults = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->mock(ShopeeAdsService::class, function ($mock) {
            $mock->shouldReceive('monthlyExpenses')->withArgs(function ($marketplaces, $year, $month) {
                return $year === 2026 && $month === 11;
            })->andReturnUsing(fn () => $this->adsResults);
        });
        DB::connection()->getPdo()->sqliteCreateFunction('YEAR', fn ($date) => $date ? (int) substr($date, 0, 4) : null);

        Schema::create('cabangs', function (Blueprint $table) {
            $table->id();
            $table->string('kode');
        });
        Schema::create('marketplaces', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('marketplace');
            $table->unsignedBigInteger('kontak_id');
            $table->unsignedBigInteger('cabang_id')->nullable();
        });
        Schema::create('kontaks', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });
        Schema::create('produk_models', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
        });
        Schema::create('produks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('produk_model_id');
            $table->integer('hpp')->nullable();
            $table->boolean('status')->default(1);
        });
        foreach (['project_mps', 'orders'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->unsignedBigInteger('cabang_id')->nullable();
                $table->integer('total');
                $table->integer($name === 'orders' ? 'bayar' : 'bersih')->nullable();
                $table->timestamps();
                if ($name === 'orders') {
                    $table->unsignedBigInteger('kontak_id');
                    $table->boolean('marketplace')->default(1);
                    $table->softDeletes();
                } else {
                    $table->unsignedBigInteger('marketplace_id');
                }
            });
        }
        foreach (['project_mp_details', 'order_details'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->unsignedBigInteger($name === 'order_details' ? 'order_id' : 'project_id');
                $table->unsignedBigInteger('produk_id')->nullable();
                $table->integer('hpp')->nullable();
                $table->integer('jumlah');
                $table->softDeletes();
            });
        }
        Schema::create('belanjas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kontak_id');
            $table->unsignedBigInteger('cabang_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('belanja_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('belanja_id');
            $table->unsignedBigInteger('produk_id');
            $table->integer('harga');
            $table->integer('jumlah');
            $table->softDeletes();
        });
        (require database_path('migrations/2026_12_03_000001_create_marketplace_ad_spends_table.php'))->up();

        DB::table('cabangs')->insert([['id' => 1, 'kode' => 'PUSAT'], ['id' => 2, 'kode' => 'SBY']]);
        DB::table('marketplaces')->insert([
            ['id' => 1, 'nama' => 'Shopee', 'marketplace' => 'shopee', 'kontak_id' => 11, 'cabang_id' => 1],
            ['id' => 2, 'nama' => 'Tiktok', 'marketplace' => 'tiktok', 'kontak_id' => 12, 'cabang_id' => 2],
        ]);
        DB::table('kontaks')->insert([['id' => 11], ['id' => 12]]);
        DB::table('produk_models')->insert([['id' => 1, 'nama' => 'Lanyard'], ['id' => 2, 'nama' => 'Biaya Iklan']]);
        DB::table('produks')->insert([
            ['id' => 1, 'produk_model_id' => 1, 'hpp' => 3000],
            ['id' => 2, 'produk_model_id' => 2, 'hpp' => 0],
            ['id' => 3, 'produk_model_id' => 1, 'hpp' => null],
        ]);
    }

    private function analisa(): array
    {
        return app(MarketplaceController::class)->analisa(
            Request::create('/admin/analisaMarketplace', 'GET', ['bulan' => '2026-11'])
        )->getData();
    }

    private function pesanan(string $table, int $id, ?int $bayar, array $extra = []): void
    {
        $shopee = $table === 'project_mps';
        DB::table($table)->insert(array_merge([
            'id' => $id,
            $shopee ? 'marketplace_id' : 'kontak_id' => $shopee ? 1 : 12,
            $shopee ? 'bersih' : 'bayar' => $bayar,
            'total' => 100000,
            'cabang_id' => $shopee ? 1 : 2,
            'created_at' => '2026-11-15 10:00:00',
        ], $extra));
    }

    public function test_fee_hanya_potongan_pesanan_cair_bukan_seluruh_pesanan_belum_cair(): void
    {
        foreach (['project_mps', 'orders'] as $table) {
            $this->pesanan($table, 1, 85000);
            $this->pesanan($table, 2, 0);
            $this->pesanan($table, 3, null);
            $this->pesanan($table, 4, -350);
            $this->pesanan($table, 5, 110000);
            $this->pesanan($table, 6, 10000, ['created_at' => '2026-10-31 23:59:59']);
        }
        // Order Shopee legacy tetap ditambahkan ke pencairan dari API.
        $this->pesanan('orders', 7, 95000, ['kontak_id' => 11, 'cabang_id' => 1]);
        $this->pesanan('orders', 8, 10000, ['deleted_at' => '2026-11-16']);

        $data = $this->analisa();
        $rows = $data['rows']->keyBy(fn ($row) => $row->marketplace->id);
        $this->assertEquals(20000, $rows[1]->fee_mp);
        $this->assertEquals(15000, $rows[2]->fee_mp);
        $this->assertEquals(35000, $data['totals']->fee_mp);
        $this->assertEquals(600000, $rows[1]->pendapatan_mp);
        $this->assertEquals(500000, $rows[2]->pendapatan_mp);
    }

    public function test_hpp_memakai_master_produk_terbaru_termasuk_pesanan_belum_cair(): void
    {
        foreach (['project_mps', 'orders'] as $table) {
            $this->pesanan($table, 1, 85000);
            $this->pesanan($table, 2, 0);
            $details = $table === 'orders' ? 'order_details' : 'project_mp_details';
            $fk = $table === 'orders' ? 'order_id' : 'project_id';
            DB::table($details)->insert([
                [$fk => 1, 'produk_id' => 1, 'hpp' => 99000, 'jumlah' => 2],
                [$fk => 2, 'produk_id' => 1, 'hpp' => 88000, 'jumlah' => 3],
                [$fk => 1, 'produk_id' => 2, 'hpp' => 7777, 'jumlah' => 10],
                [$fk => 1, 'produk_id' => 3, 'hpp' => 7777, 'jumlah' => 10],
                [$fk => 1, 'produk_id' => null, 'hpp' => 7777, 'jumlah' => 10],
            ]);
        }
        DB::table('order_details')->insert([
            'order_id' => 1, 'produk_id' => 1, 'hpp' => 99000, 'jumlah' => 100, 'deleted_at' => '2026-11-16',
        ]);
        foreach ($this->analisa()['rows'] as $row) {
            $this->assertEquals(15000, $row->hpp);
        }
        DB::table('produks')->where('id', 1)->update(['hpp' => 4000]);
        foreach ($this->analisa()['rows'] as $row) {
            $this->assertEquals(20000, $row->hpp);
        }
    }

    public function test_topup_tidak_menjadi_biaya_dan_data_iklan_kosong_bukan_nol(): void
    {
        $this->pesanan('project_mps', 1, 85000);
        DB::table('belanjas')->insert(['id' => 1, 'kontak_id' => 11, 'cabang_id' => 1, 'created_at' => '2026-11-15']);
        DB::table('belanja_details')->insert(['belanja_id' => 1, 'produk_id' => 2, 'harga' => 333000, 'jumlah' => 25]);
        DB::table('marketplace_ad_spends')->insert(['marketplace_id' => 1, 'bulan' => '2026-11-01', 'jumlah' => 999999]);

        $data = $this->analisa();
        $row = $data['rows']->first();
        $this->assertNull($row->iklan);
        $this->assertNull($row->keuntungan);
        $this->assertNull($data['totals']->total_biaya);

        $this->adsResults[1] = ['jumlah' => 10000, 'error' => null, 'sampai' => '2026-11-30'];
        $data = $this->analisa();
        $row = $data['rows']->first();
        $this->assertEquals(25000, $row->total_biaya);
        $this->assertEquals(75000, $row->keuntungan);
        $this->assertNull($data['totals']->iklan);
        $this->assertNull($data['totals']->keuntungan);

        $this->adsResults[2] = ['jumlah' => 0, 'error' => null, 'sampai' => '2026-11-30'];
        $data = $this->analisa();
        $this->assertEquals(10000, $data['totals']->iklan);
        $this->assertEquals(25000, $data['totals']->total_biaya);
        $this->assertEquals(75000, $data['totals']->keuntungan);
        $this->assertEquals(75, $data['totals']->margin_persen);
    }

    public function test_analisa_hanya_menghitung_cabang_terpilih(): void
    {
        $this->pesanan('project_mps', 1, 85000);
        $this->pesanan('project_mps', 2, 10000, ['cabang_id' => 2]);
        $this->pesanan('project_mps', 3, 90000, ['cabang_id' => null]);
        $this->adsResults = [
            1 => ['jumlah' => 10000, 'error' => null, 'sampai' => '2026-11-30'],
            2 => ['jumlah' => 999999, 'error' => null, 'sampai' => '2026-11-30'],
        ];
        session(['cabang_id' => 1]);
        $data = $this->analisa();
        $this->assertCount(1, $data['rows']);
        $this->assertEquals(25000, $data['totals']->fee_mp);
        $this->assertEquals(10000, $data['totals']->iklan);
        $this->assertNull(Marketplace::find(2));
    }

    public function test_api_gagal_tidak_memakai_input_manual_lama_atau_menghasilkan_laba_seolah_iklan_nol(): void
    {
        DB::table('marketplace_ad_spends')->insert(['marketplace_id' => 1, 'bulan' => '2026-11-01', 'jumlah' => 763739]);
        $this->adsResults[1] = ['jumlah' => null, 'error' => 'API gagal', 'sampai' => '2026-11-30'];
        $data = $this->analisa();
        $this->assertNull($data['rows']->first()->iklan);
        $this->assertSame('API gagal', $data['rows']->first()->iklan_error);
        $this->assertNull($data['totals']->keuntungan);
        $this->assertFalse(Route::has('marketplaces.iklanAktual'));
    }
}
