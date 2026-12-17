<?php

namespace Tests\Feature;

use App\Http\Middleware\LoadSistemConfig;
use App\Models\ProjectMp;
use App\Models\ShopeeReturn;
use App\Services\ShopeeReturnService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShopeeReturnServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('logging.default', 'errorlog');
        DB::purge('sqlite');

        Schema::create('produks', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->nullable();
            $table->unsignedBigInteger('produk_model_id')->nullable();
            $table->integer('hpp')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('produk_marketplaces', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('marketplace_id');
            $table->string('item_id')->nullable();
            $table->string('model_id')->nullable();
            $table->unsignedBigInteger('produk_id');
            $table->integer('paket')->default(1);
            $table->integer('harga')->nullable();
            $table->string('nama')->nullable();
            $table->string('varian')->nullable();
            $table->timestamps();
        });

        Schema::create('produk_stoks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('produk_id');
            $table->unsignedBigInteger('cabang_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('detail_id')->nullable();
            $table->integer('tambah')->default(0);
            $table->integer('kurang')->default(0);
            $table->integer('hpp')->nullable();
            $table->string('kode');
            $table->string('keterangan')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('produk_last_stoks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('produk_id');
            $table->unsignedBigInteger('cabang_id');
            $table->integer('tahun');
            $table->integer('saldo');
            $table->timestamps();
            $table->unique(['produk_id', 'cabang_id', 'tahun']);
        });

        Schema::create('shopee_stock_syncs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('produk_id')->unique();
            $table->timestamp('dirty_at')->nullable();
            $table->text('last_error')->nullable();
            $table->text('synced_marketplaces')->nullable();
            $table->timestamps();
        });

        Schema::create('project_mps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id')->nullable();
            $table->string('nota')->nullable();
            $table->boolean('retur')->nullable();
            $table->string('retur_status', 10)->nullable();
            $table->timestamps();
        });

        Schema::create('marketplaces', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id');
            $table->string('shop_id');
        });

        Schema::create('shopee_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id')->nullable();
            $table->unsignedBigInteger('marketplace_id')->nullable();
            $table->unsignedBigInteger('project_mp_id')->nullable();
            $table->string('shop_id')->nullable();
            $table->string('return_sn')->unique();
            $table->string('order_sn')->nullable();
            $table->string('nota')->nullable();
            $table->string('status')->nullable();
            $table->string('return_solution')->nullable();
            $table->decimal('refund_amount', 15, 2)->nullable();
            $table->string('currency')->nullable();
            $table->string('buyer_username')->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('logistics_status')->nullable();
            $table->json('items')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('shopee_create_time')->nullable();
            $table->timestamp('shopee_update_time')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('detail_synced_at')->nullable();
            $table->timestamp('stock_restored_at')->nullable();
            $table->string('stock_restore_note')->nullable();
            $table->timestamps();
        });
    }

    public function test_return_push_stores_distinct_returns_and_uses_the_nested_status(): void
    {
        $this->withoutMiddleware(LoadSistemConfig::class);

        $marketplaceId = DB::table('marketplaces')->insertGetId([
            'cabang_id' => 1,
            'shop_id' => '1125986111',
        ]);
        $project = ProjectMp::create([
            'cabang_id' => 1,
            'nota' => '261205430H68EX',
        ]);

        $payload = [
            'code' => 29,
            'shop_id' => 1125986111,
            'timestamp' => 1797491035,
            'data' => [
                'order_sn' => '261205430H68EX',
                'return_sn' => '26121705CEPQXV0',
                'updated_values' => [[
                    'update_field' => 'return_status',
                    'old_value' => 'PROCESSING',
                    'new_value' => 'CANCELLED',
                    'update_time' => 1797491035,
                ]],
            ],
        ];

        $this->postJson('/webhook/shopee/push', $payload)->assertOk();
        $this->postJson('/webhook/shopee/push', $payload)->assertOk();

        $return = ShopeeReturn::where('return_sn', '26121705CEPQXV0')->sole();
        $this->assertSame('CANCELLED', $return->status);
        $this->assertSame(1797491035, $return->shopee_update_time->timestamp);
        $this->assertSame($marketplaceId, (int) $return->marketplace_id);
        $this->assertSame($project->id, (int) $return->project_mp_id);
        $this->assertSame('CANCELLED', $project->fresh()->retur_status);

        $payload['data']['updated_values'][0]['new_value'] = 'PROCESSING';
        $payload['data']['updated_values'][0]['update_time'] = 1797491034;
        $this->postJson('/webhook/shopee/push', $payload)->assertOk();
        $this->assertSame('CANCELLED', $return->fresh()->status);

        $payload['data']['return_sn'] = '26121705CEPQXV1';
        $this->postJson('/webhook/shopee/push', $payload)->assertOk();

        $this->assertDatabaseCount('shopee_returns', 2);
        $this->assertDatabaseHas('shopee_returns', [
            'return_sn' => '26121705CEPQXV1',
            'status' => 'PROCESSING',
        ]);
    }

    public function test_project_flag_is_set_only_when_return_is_completed(): void
    {
        $project = ProjectMp::create([
            'nota' => 'SHP-1',
            'cabang_id' => 1,
            'retur' => 0,
        ]);

        $service = app(ShopeeReturnService::class);

        ShopeeReturn::create([
            'cabang_id' => 1,
            'return_sn' => 'RET-1',
            'order_sn' => 'SHP-1',
            'status' => ShopeeReturn::STATUS_REQUESTED,
        ]);

        $service->refreshProjectReturnFlag('SHP-1');
        $this->assertSame(0, (int) $project->fresh()->retur);
        $this->assertSame('REQUESTED', $project->fresh()->retur_status);

        ShopeeReturn::where('return_sn', 'RET-1')->update([
            'status' => ShopeeReturn::STATUS_COMPLETED,
            'shopee_update_time' => now(),
        ]);

        $service->refreshProjectReturnFlag('SHP-1');
        $this->assertSame(1, (int) $project->fresh()->retur);
        $this->assertSame('COMPLETED', $project->fresh()->retur_status);

        ShopeeReturn::where('return_sn', 'RET-1')->update([
            'status' => ShopeeReturn::STATUS_CANCELLED,
        ]);

        $service->refreshProjectReturnFlag('SHP-1');
        $this->assertSame(0, (int) $project->fresh()->retur);
        $this->assertSame('CANCELLED', $project->fresh()->retur_status);
    }

    public function test_completed_return_restores_stock_once_using_package_multiplier(): void
    {
        $produkId = DB::table('produks')->insertGetId([
            'nama' => 'Lanyard Merah',
            'hpp' => 5000,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('produk_marketplaces')->insert([
            'marketplace_id' => 1,
            'item_id' => '100',
            'model_id' => '200',
            'produk_id' => $produkId,
            'paket' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $return = ShopeeReturn::create([
            'cabang_id' => 1,
            'marketplace_id' => 1,
            'return_sn' => 'RET-2',
            'order_sn' => 'SHP-2',
            'status' => ShopeeReturn::STATUS_COMPLETED,
            'items' => [[
                'item_id' => 100,
                'model_id' => 200,
                'quantity' => 2,
                'model_sku' => '10_2',
            ]],
        ]);

        $service = new TestableShopeeReturnService;

        $this->assertSame(4, $service->restore($return));
        $this->assertNotNull($return->fresh()->stock_restored_at);

        $mutation = DB::table('produk_stoks')->first();
        $this->assertSame($produkId, (int) $mutation->produk_id);
        $this->assertSame(4, (int) $mutation->tambah);
        $this->assertSame('ret', $mutation->kode);
        $this->assertStringContainsString('RET-2', $mutation->keterangan);

        // Sync berikutnya tidak boleh menambah stok lagi.
        $this->assertSame(0, $service->restore($return->fresh()));
        $this->assertSame(1, DB::table('produk_stoks')->count());
    }

    public function test_refund_only_return_does_not_add_stock(): void
    {
        $produkId = DB::table('produks')->insertGetId([
            'nama' => 'Lanyard Biru',
            'hpp' => 4000,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('produk_marketplaces')->insert([
            'marketplace_id' => 1,
            'item_id' => '300',
            'model_id' => '400',
            'produk_id' => $produkId,
            'paket' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $return = ShopeeReturn::create([
            'cabang_id' => 1,
            'marketplace_id' => 1,
            'return_sn' => 'RET-3',
            'order_sn' => 'SHP-3',
            'status' => ShopeeReturn::STATUS_COMPLETED,
            'return_solution' => 'REFUND',
            'items' => [[
                'item_id' => 300,
                'model_id' => 400,
                'quantity' => 1,
                'model_sku' => '10_1',
            ]],
        ]);

        $service = new TestableShopeeReturnService;

        // Refund tanpa pengembalian barang tidak boleh menambah stok.
        $this->assertSame(0, $service->restore($return));
        $this->assertNull($return->fresh()->stock_restored_at);
        $this->assertSame(0, DB::table('produk_stoks')->count());
        $this->assertStringContainsString('Refund', (string) $return->fresh()->stock_restore_note);
    }
}

class TestableShopeeReturnService extends ShopeeReturnService
{
    public function restore(ShopeeReturn $return): int
    {
        return $this->restoreStockIfCompleted($return);
    }
}
