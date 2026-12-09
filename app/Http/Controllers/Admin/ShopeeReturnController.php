<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Marketplace;
use App\Models\ShopeeReturn;
use App\Services\ShopeeReturnService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ShopeeReturnController extends Controller
{
    public function index(Request $request)
    {
        abort_if(Gate::denies('marketplace_access'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $data = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|string|max:30',
            'marketplace_id' => 'nullable|integer',
            'dari' => 'nullable|date_format:Y-m-d',
            'sampai' => 'nullable|date_format:Y-m-d|after_or_equal:dari',
        ]);

        $search = trim((string) ($data['q'] ?? ''));
        $status = $data['status'] ?? null;
        $marketplaceId = $data['marketplace_id'] ?? null;
        $dari = $data['dari'] ?? null;
        $sampai = $data['sampai'] ?? null;

        $query = ShopeeReturn::query()
            ->with(['marketplace', 'projectMp'])
            ->when($status, fn ($builder) => $builder->where('status', $status))
            ->when($marketplaceId, fn ($builder) => $builder->where('marketplace_id', $marketplaceId))
            ->when($dari, fn ($builder) => $builder->whereDate('shopee_create_time', '>=', $dari))
            ->when($sampai, fn ($builder) => $builder->whereDate('shopee_create_time', '<=', $sampai))
            ->when($search !== '', function ($builder) use ($search) {
                $builder->where(function ($sub) use ($search) {
                    $sub->where('return_sn', 'like', '%' . $search . '%')
                        ->orWhere('order_sn', 'like', '%' . $search . '%')
                        ->orWhere('nota', 'like', '%' . $search . '%')
                        ->orWhere('buyer_username', 'like', '%' . $search . '%');
                });
            });

        $stats = [
            'total' => (clone $query)->count(),
            'requested' => (clone $query)->whereIn('status', [ShopeeReturn::STATUS_REQUESTED, ShopeeReturn::STATUS_PROCESSING, ShopeeReturn::STATUS_ACCEPTED])->count(),
            'completed' => (clone $query)->whereIn('status', ShopeeReturn::OMZET_EXCLUDED_STATUSES)->count(),
            'refund' => (clone $query)->whereIn('status', ShopeeReturn::OMZET_EXCLUDED_STATUSES)->sum('refund_amount'),
            'belum_stok' => (clone $query)
                ->whereIn('status', ShopeeReturn::OMZET_EXCLUDED_STATUSES)
                ->whereNull('stock_restored_at')
                ->where(function ($builder) {
                    $builder->whereNull('return_solution')
                        ->orWhere('return_solution', '!=', 'REFUND');
                })
                ->count(),
        ];

        $returns = $query
            ->orderByDesc('shopee_create_time')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $marketplaces = Marketplace::withoutGlobalScope('cabang')
            ->where('marketplace', 'shopee')
            ->orderBy('nama')
            ->get();

        $statuses = [
            ShopeeReturn::STATUS_REQUESTED,
            ShopeeReturn::STATUS_PROCESSING,
            ShopeeReturn::STATUS_ACCEPTED,
            ShopeeReturn::STATUS_JUDGING,
            ShopeeReturn::STATUS_SELLER_DISPUTE,
            ShopeeReturn::STATUS_CLOSED,
            ShopeeReturn::STATUS_COMPLETED,
            ShopeeReturn::STATUS_REFUND_PAID,
            ShopeeReturn::STATUS_CANCELLED,
        ];

        return view('admin.shopeeReturns.index', compact(
            'returns',
            'stats',
            'marketplaces',
            'statuses',
            'search',
            'status',
            'marketplaceId',
            'dari',
            'sampai'
        ));
    }

    public function show(ShopeeReturn $shopeeReturn)
    {
        abort_if(Gate::denies('marketplace_access'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $shopeeReturn->load(['marketplace', 'projectMp']);

        return view('admin.shopeeReturns.show', compact('shopeeReturn'));
    }

    public function sync(ShopeeReturnService $service)
    {
        abort_if(Gate::denies('marketplace_access'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        try {
            $result = $service->syncAll(ShopeeReturnService::MAX_SYNC_DAYS);
        } catch (\Throwable $e) {
            return redirect()->route('shopeeReturn.index')
                ->with('error', 'Sinkron retur gagal: ' . $e->getMessage());
        }

        $message = sprintf(
            'Sinkron retur selesai: %d retur diperiksa, %d baru, %d diperbarui, %d detail diambil, %d pcs stok masuk, %d gagal.',
            $result['returns'],
            $result['created'],
            $result['updated'],
            $result['details'],
            $result['stock_restored'],
            $result['failed']
        );

        return redirect()->route('shopeeReturn.index')->with('success', $message);
    }
}
