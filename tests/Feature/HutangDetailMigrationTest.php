<?php

namespace Tests\Feature;

use App\Models\HutangDetail;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HutangDetailMigrationTest extends TestCase
{
    public function test_upgrade_preserves_old_payments_and_allows_recording_payment_user(): void
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');

        $create = require database_path('migrations/2024_01_15_000002_create_hutang_details_table.php');
        $create->up();

        $payment = [
            'hutang_id' => 1487,
            'akun_detail_id' => 15,
            'tanggal' => '2026-12-16',
            'jumlah' => 20000,
            'keterangan' => 'uang makan',
        ];
        $oldId = DB::table('hutang_details')->insertGetId($payment);

        $upgrade = require database_path('migrations/2026_12_16_000001_add_user_id_to_hutang_details_table.php');
        $upgrade->up();
        $upgrade->up();

        $newPayment = HutangDetail::create($payment + ['user_id' => 23]);

        $this->assertDatabaseHas('hutang_details', ['id' => $oldId, 'jumlah' => 20000, 'user_id' => null]);
        $this->assertDatabaseHas('hutang_details', ['id' => $newPayment->id, 'user_id' => 23]);
    }
}
