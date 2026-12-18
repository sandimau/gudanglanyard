<?php

namespace Tests\Feature;

use App\Http\Middleware\LoadSistemConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AbsensiJamPulangTest extends TestCase
{
    public function test_cron_menyimpan_checkout_terakhir_hanya_untuk_absensi_yang_sudah_ada(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'app.cron_token' => 'token-test',
            'services.absensi.api_urls' => ['https://absensi.test/api/absensi'],
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware(LoadSistemConfig::class);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->softDeletes();
        });
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->softDeletes();
        });

        $migration = require database_path('migrations/2026_02_14_000001_create_absensis_table.php');
        $migration->up();
        DB::table('users')->insert(['id' => 1, 'email' => 'member@example.test']);
        DB::table('members')->insert(['id' => 1, 'user_id' => 1]);
        DB::table('absensis')->insert(['member_id' => 1, 'tanggal' => '2026-12-18', 'jenis' => 'hadir']);

        $migration = require database_path('migrations/2026_12_18_000001_add_jam_pulang_to_absensis_table.php');
        $migration->up();

        $checkout = [
            'user' => ['email' => 'member@example.test'],
            'attendance_date' => '2026-12-18',
            'type' => 'clock_out',
        ];
        Http::fake(['https://absensi.test/api/absensi' => Http::response(['attendances' => [
            array_replace($checkout, ['type' => 'clock_in', 'attendance_time' => '08:00:00']),
            $checkout + ['attendance_time' => '17:30:00'],
            $checkout + ['attendance_time' => '17:00:00'],
            array_replace($checkout, ['attendance_date' => '2026-12-17', 'attendance_time' => '18:00:00']),
        ]])]);

        $url = '/cron/absensi-jam-pulang';
        $this->get($url)->assertOk()
            ->assertJsonPath('updated', 1)
            ->assertJsonPath('dilewati.absensi_tidak_ditemukan', 1)
            ->assertDontSee('member@example.test');
        $this->get($url)->assertOk()->assertJsonPath('updated', 0);
        $this->assertDatabaseHas('absensis', [
            'member_id' => 1,
            'tanggal' => '2026-12-18',
            'jenis' => 'hadir',
            'jam_pulang' => '17:30:00',
        ]);
        $this->assertDatabaseCount('absensis', 1);
    }
}
