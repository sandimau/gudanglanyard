<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\ShopeeReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ShopeeReturnSyncController extends Controller
{
    public function sync(Request $request, ShopeeReturnService $service): JsonResponse
    {
        @set_time_limit(300);

        $days = min(
            max((int) $request->query('days', 7), 1),
            ShopeeReturnService::MAX_SYNC_DAYS
        );
        $marketplaceId = $request->query('marketplace')
            ? (int) $request->query('marketplace')
            : null;

        $lock = Cache::lock('shopee_return_sync_cron', 300);

        if (!$lock->get()) {
            return response()->json([
                'success' => true,
                'busy' => true,
                'message' => 'Proses sinkron retur sebelumnya masih berjalan.',
            ]);
        }

        try {
            $result = $service->syncAll($days, $marketplaceId);
        } finally {
            $lock->release();
        }

        return response()->json(array_merge([
            'success' => $result['failed'] === 0,
            'busy' => false,
        ], $result));
    }
}
