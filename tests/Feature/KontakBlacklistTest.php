<?php

namespace Tests\Feature;

use App\Models\Kontak;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class KontakBlacklistTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        URL::forceRootUrl('http://localhost');
        DB::purge('sqlite');
        $this->withoutMiddleware([
            \App\Http\Middleware\Authenticate::class,
            \App\Http\Middleware\RestrictKontenRole::class,
            \App\Http\Middleware\LoadSistemConfig::class,
            \App\Http\Middleware\EnsureCabangAktif::class,
        ]);

        Schema::create('cabangs', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('kode');
            $table->boolean('status');
        });
        Schema::create('kontaks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id');
            $table->string('nama');
            $table->string('perusahaan')->nullable();
            $table->boolean('konsumen')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        (require database_path('migrations/2026_12_07_000001_add_is_blacklisted_to_kontaks_table.php'))->up();

        foreach (['orders', 'order_details'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
            });
        }

        DB::table('cabangs')->insert(['id' => 1, 'nama' => 'Pusat', 'kode' => 'PUSAT', 'status' => 1]);
        $this->withSession(['cabang_id' => 1]);
    }

    public function test_blacklisted_customers_remain_searchable_with_their_status(): void
    {
        $blocked = Kontak::create(['nama' => 'Konsumen Blacklist', 'is_blacklisted' => true]);
        $active = Kontak::create(['nama' => 'Konsumen Aktif']);

        $this->getJson('/admin/konsumen/api?q=Konsumen')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['id' => $blocked->id, 'is_blacklisted' => true])
            ->assertJsonFragment(['id' => $active->id, 'is_blacklisted' => false]);

        $this->getJson('/admin/konsumen/api?id=' . $blocked->id)
            ->assertOk()
            ->assertJsonPath('is_blacklisted', true);
    }

    public function test_blacklisted_customer_cannot_save_order_even_with_a_direct_post(): void
    {
        $kontak = Kontak::create(['nama' => 'Konsumen Blacklist', 'is_blacklisted' => true]);
        $payload = [
            'kontak_id' => $kontak->id,
            'produk_id' => 1,
            'harga' => 1000,
            'jumlah' => 1,
            'deathline' => '2026-12-07',
            'is_blacklisted' => false,
        ];

        $this->postJson('/admin/order', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('kontak_id');
        $this->from('/admin/order/create')->post('/admin/order', $payload)
            ->assertRedirect('/admin/order/create')
            ->assertSessionHasErrors(['kontak_id' => 'Konsumen ini masuk blacklist. Order tidak dapat disimpan.']);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_details', 0);
    }

    public function test_contact_editor_can_blacklist_and_unblacklist_a_customer(): void
    {
        $user = new User();
        $user->setRelation('roles', collect([(object) ['name' => 'super']]));
        $this->actingAs($user);
        Gate::shouldReceive('denies')->with('kontak_edit')->twice()->andReturn(false);
        $kontak = Kontak::create(['nama' => 'Konsumen']);

        foreach ([true, false] as $blacklisted) {
            $this->patch('/admin/kontaks/' . $kontak->id . '/blacklist', ['is_blacklisted' => $blacklisted])
                ->assertRedirect('/admin/kontaks');
            $this->assertSame($blacklisted, $kontak->fresh()->is_blacklisted);
        }
    }

    public function test_blacklist_changes_require_contact_edit_permission(): void
    {
        Gate::shouldReceive('denies')->with('kontak_edit')->once()->andReturn(true);
        $kontak = Kontak::create(['nama' => 'Konsumen']);

        $this->patch('/admin/kontaks/' . $kontak->id . '/blacklist', ['is_blacklisted' => true])
            ->assertForbidden();
        $this->assertFalse($kontak->fresh()->is_blacklisted);
    }
}
