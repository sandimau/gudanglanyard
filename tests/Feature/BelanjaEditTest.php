<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Belanja;
use App\Models\Hutang;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BelanjaEditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        URL::forceRootUrl('http://localhost');
        DB::purge('sqlite');
        $this->mock(\App\Services\ShopeeStockSyncService::class, function ($mock) {
            $mock->shouldReceive('markDirty')->andReturnNull();
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        require_once base_path('database/migrations/2023_06_27_094613_create_permission_tables.php');
        (new \CreatePermissionTables())->up();
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->timestamps();
        });
        Schema::create('cabangs', function (Blueprint $t) {
            $t->id(); $t->string('kode'); $t->boolean('aktif')->default(true);
        });
        DB::table('cabangs')->insert(['id' => 1, 'kode' => 'PUSAT']);
        Schema::create('kontaks', function (Blueprint $t) {
            $t->id(); $t->string('nama'); $t->softDeletes();
        });
        Schema::create('akun_details', function (Blueprint $t) {
            $t->id(); $t->string('nama'); $t->integer('akun_kategori_id'); $t->double('saldo')->default(0);
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('akun_last_saldos', function (Blueprint $t) {
            $t->id(); $t->integer('akun_detail_id'); $t->integer('tahun'); $t->double('saldo'); $t->timestamps();
        });
        Schema::create('produk_models', function (Blueprint $t) {
            $t->id(); $t->string('nama'); $t->integer('stok'); $t->integer('kategori_id');
            $t->string('satuan'); $t->softDeletes();
        });
        Schema::create('produk_kategoris', function (Blueprint $t) {
            $t->id(); $t->string('nama'); $t->softDeletes();
        });
        Schema::create('produks', function (Blueprint $t) {
            $t->id(); $t->integer('produk_model_id'); $t->string('nama')->nullable(); $t->double('hpp')->default(100); $t->timestamps();
        });
        Schema::create('belanjas', function (Blueprint $t) {
            $t->id(); $t->integer('cabang_id'); $t->integer('kontak_id'); $t->integer('akun_detail_id')->nullable();
            $t->string('nota'); $t->date('tanggal_beli'); $t->double('total'); $t->double('diskon');
            $t->double('pembayaran'); $t->string('gambar')->nullable(); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('belanja_details', function (Blueprint $t) {
            $t->id(); $t->integer('belanja_id'); $t->integer('produk_id'); $t->double('harga');
            $t->double('jumlah'); $t->text('keterangan')->nullable(); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('hutangs', function (Blueprint $t) {
            $t->id(); $t->integer('kontak_id'); $t->date('tanggal'); $t->double('jumlah');
            $t->string('keterangan'); $t->string('jenis'); $t->integer('detail_id'); $t->timestamps();
        });
        Schema::create('hutang_details', function (Blueprint $t) {
            $t->id(); $t->integer('hutang_id'); $t->double('jumlah');
            $t->integer('akun_detail_id')->nullable(); $t->integer('user_id')->nullable();
            $t->date('tanggal')->nullable(); $t->string('keterangan')->nullable(); $t->timestamps();
        });
        Schema::create('buku_besars', function (Blueprint $t) {
            $t->id(); $t->integer('akun_detail_id'); $t->integer('user_id')->nullable();
            $t->string('ket'); $t->string('kode'); $t->integer('detail_id');
            $t->double('debet'); $t->double('kredit'); $t->timestamps();
        });
        Schema::create('produk_stoks', function (Blueprint $t) {
            $t->id(); $t->integer('produk_id'); $t->integer('cabang_id'); $t->integer('user_id')->nullable();
            $t->double('hpp')->default(0);
            $t->integer('tambah'); $t->integer('kurang'); $t->string('kode');
            $t->string('keterangan')->nullable(); $t->integer('detail_id')->nullable(); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('produk_last_stoks', function (Blueprint $t) {
            $t->id(); $t->integer('produk_id'); $t->integer('cabang_id'); $t->integer('tahun');
            $t->integer('saldo'); $t->timestamps();
        });
        DB::table('kontaks')->insert(['id' => 1, 'nama' => 'Supplier']);
        DB::table('akun_details')->insert(['id' => 1, 'nama' => 'Kas', 'akun_kategori_id' => 1]);
        DB::table('produk_kategoris')->insert(['id' => 1, 'nama' => 'Bahan']);
        DB::table('produk_models')->insert(['id' => 1, 'nama' => 'Tali', 'stok' => 1, 'kategori_id' => 1, 'satuan' => 'pcs']);
        DB::table('produks')->insert(['id' => 1, 'produk_model_id' => 1]);
        DB::table('belanjas')->insert([
            'id' => 1, 'cabang_id' => 1, 'kontak_id' => 1, 'akun_detail_id' => 1, 'nota' => 'TEST',
            'tanggal_beli' => '2026-12-01', 'total' => 1000, 'diskon' => 0, 'pembayaran' => 200,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('belanja_details')->insert(['id' => 1, 'belanja_id' => 1, 'produk_id' => 1, 'harga' => 100, 'jumlah' => 10]);
        DB::table('hutangs')->insert([
            'id' => 1, 'kontak_id' => 1, 'tanggal' => '2026-12-01', 'jumlah' => 800,
            'keterangan' => 'pembelian', 'jenis' => 'belanja', 'detail_id' => 1,
        ]);
        DB::table('hutang_details')->insert(['hutang_id' => 1, 'jumlah' => 100]);
        DB::table('buku_besars')->insert([
            'akun_detail_id' => 1, 'ket' => 'pembelian', 'kode' => 'blj', 'detail_id' => 1,
            'debet' => 0, 'kredit' => 200, 'created_at' => now(),
        ]);
        DB::table('produk_stoks')->insert([
            'produk_id' => 1, 'cabang_id' => 1, 'tambah' => 10, 'kurang' => 0,
            'kode' => 'blj', 'detail_id' => 1, 'created_at' => now(),
        ]);
        $this->actingAs(User::create(['name' => 'Editor', 'email' => 'edit@example.test', 'password' => 'secret']));
        $this->withoutMiddleware();
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
    }

    private function allowEdit(): void
    {
        $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::findOrCreate('belanja_edit', 'web'));
        auth()->user()->assignRole($role);
    }

    private function payload(array $changes = []): array
    {
        return array_replace([
            'kontak_id' => 1, 'akun_detail_id' => 1, 'nota' => 'EDIT', 'tanggal_beli' => '2026-12-02',
            'diskon' => 50, 'pembayaran' => 300, 'total' => 1,
            'barang_beli_id' => [1, null], 'harga' => [100, null], 'jumlah' => [12, null],
            'keterangan' => ['diubah', null],
        ], $changes);
    }

    public function test_edit_dan_update_memerlukan_permission_meski_role_stock_bahan(): void
    {
        auth()->user()->assignRole(Role::create(['name' => 'stock_bahan', 'guard_name' => 'web']));
        $this->get(route('belanja.edit', 1))->assertForbidden();
        $this->put(route('belanja.update', 1), $this->payload())->assertForbidden();
        $this->assertDatabaseHas('belanjas', ['id' => 1, 'nota' => 'TEST']);
    }

    public function test_permission_dari_role_membuka_form_dengan_data_lama(): void
    {
        $this->allowEdit();
        $this->get(route('belanja.edit', 1))->assertOk()->assertSee('TEST')->assertSee('Supplier')
            ->assertSee(route('belanja.update', 1));
    }

    public function test_update_menghitung_total_dan_menyinkronkan_stok_kas_hutang_tanpa_menghapus_cicilan(): void
    {
        $this->allowEdit();
        $this->put(route('belanja.update', 1), $this->payload())->assertSessionHasNoErrors()->assertRedirect(route('belanja.index'));
        $this->assertDatabaseHas('belanjas', ['id' => 1, 'total' => 1150, 'pembayaran' => 300, 'nota' => 'EDIT']);
        $this->assertDatabaseHas('belanja_details', ['id' => 1, 'jumlah' => 12, 'deleted_at' => null]);
        $this->assertDatabaseHas('hutangs', ['id' => 1, 'jumlah' => 850]);
        $this->assertDatabaseHas('hutang_details', ['hutang_id' => 1, 'jumlah' => 100]);
        $this->assertEquals(12, DB::table('produk_stoks')->sum('tambah') - DB::table('produk_stoks')->sum('kurang'));
        $this->assertEquals(-300, DB::table('buku_besars')->sum('debet') - DB::table('buku_besars')->sum('kredit'));
        $this->put(route('belanja.update', 1), $this->payload())->assertSessionHasNoErrors();
        $this->assertEquals(2, DB::table('produk_stoks')->count());
        $this->assertEquals(3, DB::table('buku_besars')->count());
    }

    public function test_pengurangan_stok_yang_sudah_terpakai_dibatalkan_seluruhnya(): void
    {
        $this->allowEdit();
        DB::table('produk_stoks')->insert([
            'produk_id' => 1, 'cabang_id' => 1, 'tambah' => 0, 'kurang' => 9, 'kode' => 'jual', 'created_at' => now(),
        ]);
        $this->put(route('belanja.update', 1), $this->payload(['jumlah' => [5, null]]))
            ->assertSessionHasErrors('jumlah');
        $this->assertDatabaseHas('belanjas', ['id' => 1, 'total' => 1000]);
        $this->assertDatabaseHas('hutangs', ['id' => 1, 'jumlah' => 800]);
        $this->assertEquals(1, DB::table('buku_besars')->count());
    }

    public function test_total_tidak_boleh_kurang_dari_pembayaran_dan_cicilan(): void
    {
        $this->allowEdit();
        $this->put(route('belanja.update', 1), $this->payload(['jumlah' => [4, null]]))
            ->assertSessionHasErrors('pembayaran');
        $this->assertDatabaseHas('belanjas', ['id' => 1, 'total' => 1000]);
    }

    public static function skenarioPembayaran(): array
    {
        // Pembayaran awal lama, cicilan, total baru, pembayaran awal baru, sisa yang diharapkan.
        return [
            'hutang tetap hutang' => [0, 0, 1200, 0, 1200],
            'hutang menjadi sebagian' => [0, 0, 1000, 300, 700],
            'hutang menjadi lunas' => [0, 0, 1000, 1000, 0],
            'sebagian menjadi hutang penuh' => [200, 0, 1000, 0, 1000],
            'sebagian menjadi lunas' => [200, 0, 1000, 1000, 0],
            'lunas tetap lunas' => [1000, 0, 1000, 1000, 0],
            'lunas total bertambah' => [1000, 0, 1200, 1000, 200],
            'lunas pembayaran dikoreksi' => [1000, 0, 1000, 500, 500],
            'cicilan tetap sebagian' => [200, 100, 1200, 300, 800],
            'cicilan menjadi lunas' => [200, 100, 1000, 900, 0],
            'lunas lewat cicilan tetap lunas' => [200, 800, 1000, 200, 0],
            'lunas lewat cicilan total bertambah' => [200, 800, 1200, 200, 200],
            'total turun sampai jumlah dibayar' => [200, 100, 300, 200, 0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('skenarioPembayaran')]
    public function test_berbagai_perubahan_pembayaran_dan_hutang($awal, $cicilan, $total, $baru, $sisa): void
    {
        $this->allowEdit();
        DB::table('belanjas')->where('id', 1)->update(['pembayaran' => $awal, 'akun_detail_id' => $awal > 0 ? 1 : null]);
        DB::table('hutang_details')->delete();
        if ($awal == 1000) {
            DB::table('hutangs')->delete();
        } else {
            DB::table('hutangs')->where('id', 1)->update(['jumlah' => 1000 - $awal]);
            if ($cicilan > 0) {
                DB::table('hutang_details')->insert(['hutang_id' => 1, 'jumlah' => $cicilan]);
            }
        }
        DB::table('buku_besars')->delete();
        foreach ([$awal, $cicilan] as $jumlah) {
            if ($jumlah > 0) {
                DB::table('buku_besars')->insert([
                    'akun_detail_id' => 1, 'ket' => 'pembayaran', 'kode' => 'blj', 'detail_id' => 1,
                    'debet' => 0, 'kredit' => $jumlah, 'created_at' => now(),
                ]);
            }
        }
        $payload = $this->payload(['diskon' => 0, 'jumlah' => [10, null], 'harga' => [$total / 10, null], 'pembayaran' => $baru]);
        $this->put(route('belanja.update', 1), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $belanja = Belanja::with('relasiHutang.details')->findOrFail(1);
        $this->assertEquals($sisa, $belanja->sisa_hutang);
        $this->assertEquals($baru + $cicilan, $belanja->total_bayar);
        $this->assertSame($sisa > 0 ? 'belum_lunas' : 'lunas', $belanja->status_hutang);
        $this->assertEquals($sisa, $belanja->relasiHutang?->sisa ?? 0);
        $this->assertEquals($cicilan, DB::table('hutang_details')->sum('jumlah'));
        $this->assertEquals(-($baru + $cicilan), DB::table('buku_besars')->sum('debet') - DB::table('buku_besars')->sum('kredit'));
        $count = DB::table('buku_besars')->count();
        $this->put(route('belanja.update', 1), $payload)->assertSessionHasNoErrors();
        $this->assertEquals($count, DB::table('buku_besars')->count());
    }

    public function test_ganti_kas_hanya_memindahkan_pembayaran_awal(): void
    {
        $this->allowEdit();
        DB::table('akun_details')->insert(['id' => 2, 'nama' => 'Bank', 'akun_kategori_id' => 1]);
        $this->put(route('belanja.update', 1), $this->payload(['akun_detail_id' => 2, 'pembayaran' => 200]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(0, DB::table('buku_besars')->where('akun_detail_id', 1)->sum('kredit') - DB::table('buku_besars')->where('akun_detail_id', 1)->sum('debet'));
        $this->assertDatabaseHas('akun_details', ['id' => 2, 'saldo' => -200]);
        $this->assertDatabaseHas('hutang_details', ['hutang_id' => 1, 'jumlah' => 100]);
    }

    public function test_relasi_hutang_tidak_tertukar_dengan_nota_supplier_yang_sama(): void
    {
        $row = (array) DB::table('belanjas')->find(1);
        $row['id'] = 2;
        DB::table('belanjas')->insert($row);
        DB::table('hutangs')->insert([
            'kontak_id' => 1, 'tanggal' => '2026-12-01', 'jumlah' => 800,
            'keterangan' => 'nota kedua', 'jenis' => 'belanja', 'detail_id' => 2,
        ]);
        $belanjas = Belanja::with('relasiHutang.details')->orderBy('id')->get();
        $this->assertEquals(700, $belanjas[0]->sisa_hutang);
        $this->assertEquals(800, $belanjas[1]->sisa_hutang);
        $this->assertEquals(300, $belanjas[0]->total_bayar);
        $this->assertEquals(200, $belanjas[1]->total_bayar);
    }

    public function test_bayar_cicilan_sampai_lunas_lalu_edit_tanpa_pembayaran_ganda(): void
    {
        $this->allowEdit();
        $this->post(route('hutang.bayarStore'), [
            'hutang_id' => 1, 'akun_detail_id' => 1, 'tanggal' => '2026-12-15',
            'jumlah' => 700, 'keterangan' => 'Pelunasan', 'jenis' => 'piutang',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(0, Belanja::find(1)->sisa_hutang);
        $this->assertEquals(0, Hutang::find(1)->sisa);
        $this->assertDatabaseHas('buku_besars', ['kode' => 'blj', 'kredit' => 700, 'debet' => 0, 'detail_id' => 1]);
        $count = DB::table('buku_besars')->count();
        $this->put(route('belanja.update', 1), $this->payload(['jumlah' => [10, null], 'diskon' => 0, 'pembayaran' => 200]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals($count, DB::table('buku_besars')->count());
        $this->assertEquals(0, Belanja::find(1)->sisa_hutang);
        $this->post(route('hutang.bayarStore'), [
            'hutang_id' => 1, 'akun_detail_id' => 1, 'tanggal' => '2026-12-15',
            'jumlah' => 1, 'keterangan' => 'Bayar lagi',
        ])->assertSessionHasErrors('jumlah');
        $this->assertEquals($count, DB::table('buku_besars')->count());
    }

    public function test_cicilan_melebihi_sisa_atau_negatif_ditolak(): void
    {
        foreach ([701, 0, -100] as $jumlah) {
            $this->post(route('hutang.bayarStore'), [
                'hutang_id' => 1, 'akun_detail_id' => 1, 'tanggal' => '2026-12-15',
                'jumlah' => $jumlah, 'keterangan' => 'Cicilan',
            ])->assertSessionHasErrors('jumlah');
        }
        $this->assertEquals(1, DB::table('hutang_details')->count());
        $this->assertEquals(1, DB::table('buku_besars')->count());
    }

    public function test_bayar_hutang_rollback_jika_jurnal_gagal(): void
    {
        $this->mock(\App\Services\BukuBesarService::class, function ($mock) {
            $mock->shouldReceive('updateLastSaldo')->andThrow(new \RuntimeException('gagal jurnal'));
        });
        $this->post(route('hutang.bayarStore'), [
            'hutang_id' => 1, 'akun_detail_id' => 1, 'tanggal' => '2026-12-15',
            'jumlah' => 100, 'keterangan' => 'Cicilan',
        ])->assertStatus(500);
        $this->assertEquals(1, DB::table('hutang_details')->count());
        $this->assertEquals(1, DB::table('buku_besars')->count());
    }

    public function test_supplier_dengan_cicilan_tidak_boleh_diganti(): void
    {
        $this->allowEdit();
        DB::table('kontaks')->insert(['id' => 2, 'nama' => 'Supplier lain']);
        $this->put(route('belanja.update', 1), $this->payload(['kontak_id' => 2]))
            ->assertSessionHasErrors('kontak_id');
        $this->assertDatabaseHas('hutangs', ['id' => 1, 'kontak_id' => 1]);
    }

    public function test_belanja_baru_hutang_sebagian_dan_lunas(): void
    {
        auth()->user()->givePermissionTo(Permission::findOrCreate('belanja_create', 'web'));
        foreach ([0, 300, 1150] as $bayar) {
            $this->post(route('belanja.store'), $this->payload(['pembayaran' => $bayar]))
                ->assertSessionHasNoErrors()->assertRedirect();
            $belanja = Belanja::latest('id')->first();
            $this->assertEquals(1150, $belanja->total);
            $this->assertEquals(50, $belanja->diskon);
            $this->assertEquals(1150 - $bayar, $belanja->sisa_hutang);
            $this->assertEquals($bayar, $belanja->total_bayar);
            $this->assertEquals($bayar, DB::table('buku_besars')->where('detail_id', $belanja->id)->sum('kredit'));
        }
    }
}
