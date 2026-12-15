<?php

namespace App\Http\Controllers\Admin;

use App\Models\Hutang;
use App\Models\Kontak;
use App\Models\BukuBesar;
use App\Models\AkunDetail;
use App\Models\HutangDetail;
use App\Services\Accounting\AsetAkunService;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HutangController extends Controller
{
    public function index(Request $request)
    {
        $jenis = $request->get('jenis', 'hutang');
        $status = $request->get('status');

        $query = Hutang::with(['kontak', 'akun_detail', 'details'])->latest();

        if ($jenis === 'piutang') {
            $query->where('jenis', 'piutang');
        } else {
            $query->whereIn('jenis', ['hutang', 'belanja', 'belanja produksi', 'aset']);
            $jenis = 'hutang';
        }

        if ($jenis === 'hutang' && $status === 'lunas') {
            $query->whereRaw('jumlah <= (SELECT COALESCE(SUM(jumlah), 0) FROM hutang_details WHERE hutang_details.hutang_id = hutangs.id)');
        } elseif ($jenis === 'hutang' && $status === 'belum_lunas') {
            $query->whereRaw('jumlah > (SELECT COALESCE(SUM(jumlah), 0) FROM hutang_details WHERE hutang_details.hutang_id = hutangs.id)');
        }

        $hutangs = $query->paginate(10)->appends($request->query());

        $sisaExpr = 'jumlah - (SELECT COALESCE(SUM(jumlah), 0) FROM hutang_details WHERE hutang_details.hutang_id = hutangs.id)';

        $totalHutang = Hutang::whereIn('jenis', ['hutang', 'belanja', 'belanja produksi', 'aset'])
            ->whereRaw("$sisaExpr > 0")
            ->selectRaw("COALESCE(SUM($sisaExpr), 0) as total")
            ->value('total');

        $totalPiutang = Hutang::where('jenis', 'piutang')
            ->whereRaw("$sisaExpr > 0")
            ->selectRaw("COALESCE(SUM($sisaExpr), 0) as total")
            ->value('total');

        return view('admin.hutang.index', compact('hutangs', 'jenis', 'status', 'totalHutang', 'totalPiutang'));
    }

    public function create()
    {
        $kontaks = Kontak::all();
        $jenis = request()->jenis;
        $kas = AkunDetail::kas()->get();

        return view('admin.hutang.create', compact('kontaks', 'jenis', 'kas'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kontak_id' => 'required',
            'akun_detail_id' => 'required',
            'tanggal' => 'required|date',
            'jumlah' => 'required|numeric',
            'keterangan' => 'nullable|string',
            'jenis' => 'required|in:hutang,piutang',
        ]);

        $hutang = Hutang::create($validated);

        $debet = $validated['jenis'] == 'hutang' ? $validated['jumlah'] : 0;
        $kredit = $validated['jenis'] == 'hutang' ? 0 : $validated['jumlah'];
        $keterangan = $validated['jenis'] == 'hutang' ? 'Hutang dari ' . $hutang->kontak->nama : 'Piutang ke ' . $hutang->kontak->nama;

        BukuBesar::create([
            'akun_detail_id' => $validated['akun_detail_id'],
            'kode' => $validated['jenis'] == 'hutang' ? 'htg' : 'ptg',
            'debet' => $debet,
            'kredit' => $kredit,
            'ket' => $keterangan,
            'detail_id' => $hutang->id,
        ]);

        return redirect()->route('hutang.index')
            ->with('success', request()->jenis == 'hutang' ? 'Hutang berhasil ditambahkan' : 'Piutang berhasil ditambahkan');
    }

    public function bayar(Hutang $hutang)
    {
        $hutang->load(['kontak', 'details.akun_detail']);
        $kas = AkunDetail::kas()->get();

        return view('admin.hutang.bayar', compact('hutang', 'kas'));
    }

    public function bayarStore(Request $request)
    {
        $validated = $request->validate([
            'hutang_id' => 'required|integer|exists:hutangs,id',
            'akun_detail_id' => ['required', Rule::exists('akun_details', 'id')->where('akun_kategori_id', 1)->whereNull('deleted_at')],
            'tanggal' => 'required|date',
            'jumlah' => 'required|numeric|gt:0',
            'keterangan' => 'required|string',
        ]);

        $hutang = DB::transaction(function () use ($validated) {
            // Kunci yang sama dipakai saat edit belanja agar cicilan tidak melampaui sisa.
            $hutang = Hutang::whereKey($validated['hutang_id'])->lockForUpdate()->firstOrFail();
            $sisa = round($hutang->jumlah - $hutang->details()->sum('jumlah'), 2);
            if ((float) $validated['jumlah'] > $sisa) {
                throw ValidationException::withMessages(['jumlah' => 'Pembayaran melebihi sisa hutang/piutang. Sisa: Rp ' . number_format(max(0, $sisa), 2, ',', '.')]);
            }
            $jenis = $hutang->jenis;
            $label = match ($jenis) {
                'belanja' => 'Bayar Belanja ke ',
                'belanja produksi' => 'Bayar Belanja Produksi ke ',
                'aset' => 'Bayar Hutang Aset ke ',
                'hutang' => 'Bayar Hutang ke ',
                'piutang' => 'Bayar Piutang dari ',
                default => throw ValidationException::withMessages(['hutang_id' => 'Jenis hutang tidak didukung.']),
            };
            $keterangan = $label . ($hutang->kontak?->nama ?? '-');
            HutangDetail::create($validated + ['user_id' => auth()->id()]);

            if ($jenis === 'aset') {
                BukuBesar::create([
                    'akun_detail_id' => $hutang->akun_detail_id ?: app(AsetAkunService::class)->hutangUsaha()->id,
                    'kode' => 'htg', 'debet' => $validated['jumlah'], 'kredit' => 0,
                    'ket' => $keterangan, 'detail_id' => $hutang->id,
                ]);
            }
            BukuBesar::create([
                'akun_detail_id' => $validated['akun_detail_id'],
                'kode' => $jenis === 'piutang' ? 'ptg' : ($jenis === 'belanja' ? 'blj' : 'htg'),
                'debet' => $jenis === 'piutang' ? $validated['jumlah'] : 0,
                'kredit' => $jenis === 'piutang' ? 0 : $validated['jumlah'],
                'ket' => $keterangan,
                'detail_id' => $jenis === 'belanja' ? $hutang->detail_id : $hutang->id,
            ]);

            return $hutang;
        });

        $message = match ($hutang->jenis) {
            'piutang' => 'Piutang berhasil dibayar',
            'hutang' => 'Hutang berhasil dibayar',
            'aset' => 'Hutang aset berhasil dibayar',
            default => 'Pembayaran berhasil disimpan',
        };

        return redirect()->route('hutang.bayar', $hutang)->with('success', $message);
    }

    public function detail(Hutang $hutang)
    {
        $hutang->load(['kontak', 'details.akun_detail']);

        return view('admin.hutang.detail', compact('hutang'));
    }
}
