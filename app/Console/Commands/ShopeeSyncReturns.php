<?php

namespace App\Console\Commands;

use App\Services\ShopeeReturnService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ShopeeSyncReturns extends Command
{
    protected $signature = 'shopee:sync-returns {--days=7} {--marketplace=}';

    protected $description = 'Sinkronisasi retur Shopee terbaru, update status order, dan kembalikan stok barang retur yang sudah selesai.';

    public function handle(ShopeeReturnService $service): int
    {
        // Kunci yang sama dengan endpoint /shopee/sync-returns supaya cron
        // command dan cron URL tidak berjalan bersamaan.
        $lock = Cache::lock('shopee_return_sync_cron', 1800);

        if (!$lock->get()) {
            $this->warn('Sinkron retur sebelumnya masih berjalan, dilewati.');

            return self::SUCCESS;
        }

        try {
            $days = (int) $this->option('days');
            $marketplaceId = $this->option('marketplace')
                ? (int) $this->option('marketplace')
                : null;

            $summary = $service->syncAll($days, $marketplaceId);

            $this->info(sprintf(
                'Marketplace: %d, retur: %d (baru %d, update %d), detail: %d, stok masuk: %d pcs, stok dilewati: %d, gagal: %d',
                $summary['marketplaces'],
                $summary['returns'],
                $summary['created'],
                $summary['updated'],
                $summary['details'],
                $summary['stock_restored'],
                $summary['stock_skipped'],
                $summary['failed']
            ));

            if (!empty($summary['errors'])) {
                $this->warn('Contoh error: ' . json_encode($summary['errors']));
            }
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
