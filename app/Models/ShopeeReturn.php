<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCabang;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ShopeeReturn extends Model
{
    use HasFactory, BelongsToCabang;

    public const STATUS_REQUESTED = 'REQUESTED';
    public const STATUS_ACCEPTED = 'ACCEPTED';
    public const STATUS_CANCELLED = 'CANCELLED';
    public const STATUS_DISPUTED = 'DISPUTED';
    public const STATUS_CLOSED = 'CLOSED';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_REFUND_PAID = 'REFUND_PAID';
    public const STATUS_PROCESSING = 'PROCESSING';
    public const STATUS_JUDGING = 'JUDGING';
    public const STATUS_SELLER_DISPUTE = 'SELLER_DISPUTE';

    /**
     * Status retur yang membuat omzet order dikeluarkan dari laporan.
     * Beberapa region memakai COMPLETED, sebagian lain REFUND_PAID.
     */
    public const OMZET_EXCLUDED_STATUSES = [self::STATUS_COMPLETED, self::STATUS_REFUND_PAID];

    /**
     * Status retur yang barangnya sudah kembali dan stoknya boleh masuk lagi.
     */
    public const STOCK_RESTORE_STATUSES = [self::STATUS_COMPLETED, self::STATUS_REFUND_PAID];

    public $table = 'shopee_returns';

    protected $guarded = [];

    protected $casts = [
        'items' => 'array',
        'raw_payload' => 'array',
        'refund_amount' => 'decimal:2',
        'due_date' => 'datetime',
        'shopee_create_time' => 'datetime',
        'shopee_update_time' => 'datetime',
        'last_synced_at' => 'datetime',
        'detail_synced_at' => 'datetime',
        'stock_restored_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function marketplace()
    {
        return $this->belongsTo(Marketplace::class)->withoutGlobalScope('cabang');
    }

    public function projectMp()
    {
        return $this->belongsTo(ProjectMp::class, 'project_mp_id')->withoutGlobalScope('cabang');
    }

    public function getStatusLabelAttribute(): string
    {
        return match (strtoupper((string) $this->status)) {
            self::STATUS_REQUESTED => 'Diajukan',
            self::STATUS_PROCESSING => 'Diproses',
            self::STATUS_ACCEPTED => 'Diterima',
            self::STATUS_JUDGING => 'Peninjauan',
            self::STATUS_SELLER_DISPUTE => 'Dispute Penjual',
            self::STATUS_DISPUTED => 'Dispute',
            self::STATUS_CLOSED => 'Ditutup',
            self::STATUS_COMPLETED, self::STATUS_REFUND_PAID => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => $this->status ? ucfirst(strtolower((string) $this->status)) : '-',
        };
    }

    public function getStatusBadgeAttribute(): string
    {
        return match (strtoupper((string) $this->status)) {
            self::STATUS_COMPLETED, self::STATUS_REFUND_PAID => 'bg-success',
            self::STATUS_ACCEPTED => 'bg-primary',
            self::STATUS_REQUESTED, self::STATUS_PROCESSING, self::STATUS_JUDGING => 'bg-warning text-dark',
            self::STATUS_DISPUTED, self::STATUS_SELLER_DISPUTE => 'bg-danger',
            self::STATUS_CANCELLED, self::STATUS_CLOSED => 'bg-secondary',
            default => 'bg-light text-dark',
        };
    }

    public function getIsCompletedAttribute(): bool
    {
        return in_array(
            strtoupper((string) $this->status),
            self::STOCK_RESTORE_STATUSES,
            true
        );
    }

    public function getIsRefundOnlyAttribute(): bool
    {
        return strtoupper((string) $this->return_solution) === 'REFUND';
    }

    public function getTotalQuantityAttribute(): int
    {
        return collect($this->items ?? [])->sum(fn ($item) => (int) ($item['quantity'] ?? 0));
    }
}
