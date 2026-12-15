<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCabang;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Belanja extends Model
{
    use SoftDeletes, HasFactory, BelongsToCabang;

    public $table = 'belanjas';

    protected $dates = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $guarded = [];

    public function akun_detail()
    {
        return $this->belongsTo(AkunDetail::class, 'akun_detail_id');
    }

    public function kontak()
    {
        return $this->belongsTo(Kontak::class);
    }

    public function belanjaDetail()
    {
        return $this->hasMany(BelanjaDetail::class);
    }

    public function getProdukAttribute()
    {
        $yy = array();

        foreach ($this->belanjaDetail as $item) {
            if ($item->produk) {
                $nama_produk = '';
                $nama_produk .= $item->produk->namaLengkap;
                $yy[$item->produk_id] = $nama_produk;
            }
        }
        if (empty($yy)) {
            return 'belum diset';
        } else {
            return implode(', ', $yy);
        }
    }

    public function produksi()
    {
        return $this->belongsToMany(ProduksiProduk::class, 'produk_produksi_belanja', 'belanja_id', 'produksi_id');
    }

    public function po()
    {
        return $this->belongsToMany(Po::class, 'produk_po_belanja', 'belanja_id', 'po_id');
    }

    public function relasiHutang()
    {
        return $this->hasOne(Hutang::class, 'detail_id')
            ->where('jenis', 'belanja')
            ->with('details');
    }

    public function getHutangAttribute()
    {
        return $this->sisa_hutang;
    }

    public function getStatusHutangAttribute()
    {
        return $this->sisa_hutang > 0 ? 'belum_lunas' : 'lunas';
    }

    public function getTotalBayarAttribute()
    {
        return round((float) $this->pembayaran + $this->total_cicilan, 2);
    }

    public function getTotalCicilanAttribute()
    {
        return (float) ($this->relasiHutang?->total_bayar ?? 0);
    }

    public function getSisaHutangAttribute()
    {
        return max(0, round((float) $this->total - $this->total_bayar, 2));
    }

    public function getPersentaseBayarAttribute()
    {
        $totalBayar = $this->total_bayar;
        $totalAwal = $this->total;
        if ($totalAwal > 0) {
            return ($totalBayar / $totalAwal) * 100;
        }
        return 0;
    }
}
