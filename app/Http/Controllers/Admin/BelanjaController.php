<?php

namespace App\Http\Controllers\Admin;

use Gate;
use App\Models\Hutang;
use App\Models\Kontak;
use App\Models\Produk;
use App\Models\Belanja;
use App\Models\BukuBesar;
use App\Models\AkunDetail;
use App\Services\StokService;
use Illuminate\Http\Request;
use App\Models\BelanjaDetail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\Response;
use Intervention\Image\Facades\Image;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class BelanjaController extends Controller
{
    public function index(Request $request)
    {
        abort_if(Gate::denies('belanja_access') && !auth()->user()->hasRole('stock_bahan'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        if ($request->dari == null && $request->sampai == null && $request->nota == null && $request->kontak_id == null && $request->produk_id == null) {
            $belanjas = Belanja::orderBy('id', 'desc')->paginate(10);
        } else {
            $belanjas = Belanja::query()
                ->when($request->dari && $request->sampai, function ($query) use ($request) {
                    $query->whereBetween('belanjas.created_at', [$request->dari, $request->sampai]);
                })
                ->when($request->nota, function ($query) use ($request) {
                    $query->where('belanjas.nota', 'LIKE', '%' . $request->nota . '%');
                })
                ->when($request->kontak_id, function ($query) use ($request) {
                    $query->where('belanjas.kontak_id', $request->kontak_id);
                })
                ->when($request->produk_id, function ($query) use ($request) {
                    $query->whereHas('belanjaDetail', function ($query) use ($request) {
                        $query->where('produk_id', $request->produk_id);
                    });
                })
                ->orderBy('belanjas.id', 'desc')
                ->paginate(10)
                ->appends(['dari' => $request->dari, 'sampai' => $request->sampai, 'nota' => $request->nota, 'kontak_id' => $request->kontak_id, 'produk_id' => $request->produk_id]);
        }

        return view('admin.belanjas.index', compact('belanjas'));
    }

    public function create()
    {
        abort_if(Gate::denies('belanja_create') && !auth()->user()->hasRole('stock_bahan'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        $kas = AkunDetail::where('akun_kategori_id', 1)->pluck('nama', 'id');
        return view('admin.belanjas.create', compact('kas'));
    }

    public function store(Request $request)
    {
        abort_if(Gate::denies('belanja_create') && !auth()->user()->hasRole('stock_bahan'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        [$data, $items, $total] = $this->validateBelanja($request, false);
        $request->merge([
            'total' => $total,
            'diskon' => $data['diskon'] ?? 0,
            'pembayaran' => $data['pembayaran'],
            'akun_detail_id' => $data['akun_detail_id'],
        ]);

        DB::transaction(function () use ($request) {

            if ($request->hasFile('gambar')) {
                $img = $request->file('gambar');
                $filename = time() . '.' . $request->gambar->extension();
                $img_resize = Image::make($img->getRealPath());
                $img_resize->resize(500, null, function ($constraint) {
                    $constraint->aspectRatio();
                });
                $save_path = public_path('uploads/belanja/');
                if (!file_exists($save_path)) {
                    try {
                        mkdir($save_path, 0755, true);
                    } catch (\Exception $e) {
                        throw new \Exception('Unable to create directory. Please check folder permissions.');
                    }
                }
                $img_resize->save($save_path . $filename);
                $gambar = $filename;
            }
            //insert into belanja table
            $belanja = Belanja::create([
                'nota' => $request->nota ?: (string) random_int(100000, 999999),
                'diskon' => $request->diskon,
                'total' => $request->total,
                'kontak_id' => $request->kontak_id,
                'akun_detail_id' => $request->akun_detail_id,
                'pembayaran' => $request->pembayaran,
                'tanggal_beli' => $request->tanggal_beli,
                'gambar' => $gambar ?? null,
            ]);

            $supplier = Kontak::where('id', $request->kontak_id)->first();
            $pembayaran = (float) ($request->pembayaran ?? 0);
            $total = (float) $request->total;

            if ($pembayaran > 0 && $pembayaran <= $total && $request->akun_detail_id) {
                BukuBesar::create([
                    'akun_detail_id' => $request->akun_detail_id,
                    'ket' => 'pembelian ke ' . $supplier->nama,
                    'kredit' => $pembayaran,
                    'debet' => 0,
                    'kode' => 'blj',
                    'detail_id' => $belanja->id,
                ]);
            }

            $sisaHutang = $total - ($pembayaran > 0 && $pembayaran <= $total ? $pembayaran : 0);
            if ($sisaHutang > 0) {
                Hutang::create([
                    'kontak_id' => $request->kontak_id,
                    'tanggal' => $request->tanggal_beli,
                    'jumlah' => $sisaHutang,
                    'keterangan' => 'pembelian ke ' . $supplier->nama,
                    'jenis' => 'belanja',
                    'detail_id' => $belanja->id,
                ]);
            }

            if (count($request->barang_beli_id) > 0) {
                //insert belanja details
                foreach ($request->barang_beli_id as $item => $v) {
                    if ($v != null) {
                        //insert belanja detail
                        BelanjaDetail::create([
                            'belanja_id' => $belanja->id,
                            'produk_id' => $request->barang_beli_id[$item],
                            'harga' => $request->harga[$item],
                            'jumlah' => $request->jumlah[$item],
                            'keterangan' => $request->keterangan[$item] ?? null,
                        ]);

                        $produk = Produk::find($request->barang_beli_id[$item]);
                        $produk->update([
                            'harga' => $request->harga[$item],
                        ]);

                        if ($produk->produkModel->stok == 1) {
                            $produk->updateHpp($request->harga[$item], $request->jumlah[$item], $belanja->cabang_id);

                            app(StokService::class)->tambah(
                                $request->barang_beli_id[$item],
                                resolve_cabang_id($belanja->cabang_id),
                                $request->jumlah[$item],
                                'blj',
                                'belanja nota:' . $belanja->nota,
                                $belanja->id,
                                ['user_id' => auth()->user()->id]
                            );
                        }
                    }
                }
            }
        });

        return redirect()->route('belanja.index')->withSuccess(__('Belanja created successfully.'));
    }

    public function edit($belanja)
    {
        abort_if(Gate::denies('belanja_edit'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $belanja = Belanja::with('kontak', 'belanjaDetail.produk.produkModel', 'relasiHutang.details')->findOrFail($belanja);
        $kas = AkunDetail::where('akun_kategori_id', 1)->pluck('nama', 'id');

        return view('admin.belanjas.create', compact('belanja', 'kas'));
    }

    private function validateBelanja(Request $request, bool $editing = true): array
    {
        $data = $request->validate([
            'kontak_id' => ['required', Rule::exists('kontaks', 'id')->whereNull('deleted_at')],
            'tanggal_beli' => 'required|date',
            'nota' => ($editing ? 'required' : 'nullable') . '|string|max:255',
            'diskon' => 'nullable|numeric|min:0',
            'pembayaran' => 'required|numeric|min:0',
            'akun_detail_id' => ['nullable', Rule::exists('akun_details', 'id')->where('akun_kategori_id', 1)->whereNull('deleted_at')],
            'gambar' => 'nullable|image|max:5120',
            'barang_beli_id' => 'required|array|min:1',
            'barang_beli_id.*' => ['nullable', 'integer', Rule::exists('produks', 'id')],
            'harga' => 'required|array',
            'harga.*' => 'nullable|numeric|min:0',
            'jumlah' => 'required|array',
            'jumlah.*' => 'nullable|numeric|gt:0',
            'keterangan' => 'nullable|array',
            'keterangan.*' => 'nullable|string|max:1000',
        ]);

        $items = collect($data['barang_beli_id'])->filter()->map(function ($id, $index) use ($data) {
            if (!isset($data['harga'][$index], $data['jumlah'][$index])) {
                throw ValidationException::withMessages(['barang_beli_id' => 'Isi harga dan jumlah setiap barang yang dipilih.']);
            }
            return [
                'produk_id' => $id,
                'harga' => $data['harga'][$index],
                'jumlah' => $data['jumlah'][$index],
                'keterangan' => $data['keterangan'][$index] ?? null,
            ];
        });
        $total = round($items->sum(fn ($item) => $item['harga'] * $item['jumlah']) - ($data['diskon'] ?? 0), 2);
        if ($items->isEmpty() || $total < 0 || $data['pembayaran'] > $total) {
            throw ValidationException::withMessages(['total' => 'Pilih barang, diskon tidak boleh melebihi subtotal, dan pembayaran tidak boleh melebihi total.']);
        }
        if ($data['pembayaran'] > 0 && empty($data['akun_detail_id'])) {
            throw ValidationException::withMessages(['akun_detail_id' => 'Pilih kas untuk pembayaran.']);
        }
        $data['akun_detail_id'] = $data['pembayaran'] > 0 ? $data['akun_detail_id'] : null;

        return [$data, $items, $total];
    }

    public function update(Request $request, $belanja)
    {
        abort_if(Gate::denies('belanja_edit'), Response::HTTP_FORBIDDEN, '403 Forbidden');
        $belanja = Belanja::findOrFail($belanja);
        [$data, $items, $total] = $this->validateBelanja($request);

        DB::transaction(function () use ($request, $belanja, $data, $items, $total) {
            $belanja = Belanja::whereKey($belanja->id)->lockForUpdate()->firstOrFail();
            $supplier = Kontak::findOrFail($data['kontak_id']);
            $hutang = Hutang::where('jenis', 'belanja')->where('detail_id', $belanja->id)->lockForUpdate()->first();
            $sisa = round($total - $data['pembayaran'], 2);
            $cicilan = $hutang ? round($hutang->details()->sum('jumlah'), 2) : 0;
            if ($sisa < $cicilan) {
                throw ValidationException::withMessages(['pembayaran' => 'Total baru tidak boleh lebih kecil dari pembayaran awal dan cicilan hutang yang sudah dibayar.']);
            }
            if ($cicilan > 0 && $belanja->kontak_id != $data['kontak_id']) {
                throw ValidationException::withMessages(['kontak_id' => 'Supplier tidak dapat diganti karena sudah ada pembayaran cicilan ke supplier tersebut.']);
            }

            $lama = $belanja->belanjaDetail->groupBy('produk_id');
            $baru = $items->groupBy('produk_id');
            $produkIds = $lama->keys()->merge($baru->keys())->unique()->sort();
            $stok = app(StokService::class);
            foreach ($produkIds as $produkId) {
                $produk = Produk::whereKey($produkId)->lockForUpdate()->firstOrFail();
                $jumlahLama = $lama->get($produkId, collect())->sum('jumlah');
                $jumlahBaru = $baru->get($produkId, collect())->sum('jumlah');
                if ($produk->produkModel->stok != 1) {
                    continue;
                }
                foreach ($baru->get($produkId, collect()) as $item) {
                    if ((float) $item['jumlah'] != (int) $item['jumlah']) {
                        throw ValidationException::withMessages(['jumlah' => 'Jumlah barang stok harus berupa bilangan bulat.']);
                    }
                }
                $selisih = (int) $jumlahBaru - (int) $jumlahLama;
                if ($selisih > 0) {
                    // HPP historis tidak dibalik, sesuai alur pembatalan belanja.
                    $harga = $baru[$produkId]->sum(fn ($item) => $item['harga'] * $item['jumlah']) / $jumlahBaru;
                    $produk->updateHpp($harga, $selisih, $belanja->cabang_id);
                    $stok->tambah($produkId, resolve_cabang_id($belanja->cabang_id), $selisih, 'blj',
                        'edit belanja nota: ' . $data['nota'], $belanja->id, ['user_id' => auth()->id()]);
                } elseif ($selisih < 0) {
                    $stok->kurang($produkId, resolve_cabang_id($belanja->cabang_id), -$selisih, 'blj',
                        'edit belanja nota: ' . $data['nota'], $belanja->id, ['user_id' => auth()->id()]);
                }
            }

            // Pertahankan ID hutang agar riwayat cicilan tetap terhubung.
            if ($hutang || $sisa > 0) {
                $hutang = $hutang ?? new Hutang(['jenis' => 'belanja', 'detail_id' => $belanja->id]);
                $hutang->fill([
                    'kontak_id' => $supplier->id,
                    'tanggal' => $data['tanggal_beli'],
                    'jumlah' => $sisa,
                    'keterangan' => 'pembelian ke ' . $supplier->nama,
                ])->save();
            }

            // Balik jurnal pembayaran awal saat nilainya atau kasnya berubah.
            if ((float) $belanja->pembayaran != (float) $data['pembayaran']
                || $belanja->akun_detail_id != ($data['akun_detail_id'] ?? null)) {
                if ($belanja->pembayaran > 0 && $belanja->pembayaran <= $belanja->total && $belanja->akun_detail_id) {
                    BukuBesar::create([
                        'akun_detail_id' => $belanja->akun_detail_id,
                        'ket' => 'koreksi pembelian nota: ' . $belanja->nota,
                        'debet' => $belanja->pembayaran, 'kredit' => 0,
                        'kode' => 'blj', 'detail_id' => $belanja->id,
                    ]);
                }
                if ($data['pembayaran'] > 0) {
                    BukuBesar::create([
                        'akun_detail_id' => $data['akun_detail_id'],
                        'ket' => 'pembelian ke ' . $supplier->nama,
                        'debet' => 0, 'kredit' => $data['pembayaran'],
                        'kode' => 'blj', 'detail_id' => $belanja->id,
                    ]);
                }
            }

            $details = $belanja->belanjaDetail->values();
            foreach ($items->values() as $index => $item) {
                if ($details->has($index)) {
                    $details[$index]->update($item);
                } else {
                    $belanja->belanjaDetail()->create($item);
                }
            }
            foreach ($details->slice($items->count()) as $detail) {
                $detail->delete();
            }
            $attributes = collect($data)->only(['nota', 'tanggal_beli', 'kontak_id', 'pembayaran', 'akun_detail_id'])->all();
            $attributes['diskon'] = $data['diskon'] ?? 0;
            $attributes['total'] = $total;
            if ($request->hasFile('gambar')) {
                $directory = public_path('uploads/belanja');
                if (!is_dir($directory)) {
                    mkdir($directory, 0755, true);
                }
                $filename = (string) \Illuminate\Support\Str::uuid() . '.' . $request->file('gambar')->extension();
                Image::make($request->file('gambar')->getRealPath())->resize(500, null, function ($constraint) {
                    $constraint->aspectRatio();
                })->save($directory . '/' . $filename);
                $attributes['gambar'] = $filename;
            }
            $belanja->update($attributes);
        });

        return redirect()->route('belanja.index')->withSuccess('Belanja berhasil diperbarui.');
    }

    public function detail($belanja)
    {
        abort_if(Gate::denies('belanja_access') && !auth()->user()->hasRole('stock_bahan'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $belanjaDetail = BelanjaDetail::where('belanja_id', $belanja)->get();
        $belanja = Belanja::find($belanja);

        return view('admin.belanjas.detail', compact('belanjaDetail', 'belanja'));
    }

    public function destroy($belanja)
    {
        $belanja = Belanja::findOrFail($belanja);

        DB::transaction(function () use ($belanja) {
            // Reverse BukuBesar jika ada pembayaran
            if ($belanja->pembayaran > 0 && $belanja->pembayaran <= $belanja->total && $belanja->akun_detail_id) {
                // Hapus atau reverse entry BukuBesar
                $bukuBesar = BukuBesar::where('kode', 'blj')
                    ->where('detail_id', $belanja->id)
                    ->where('akun_detail_id', $belanja->akun_detail_id)
                    ->first();

                if ($bukuBesar) {
                    // Buat entry reversal untuk balance kredit sebelumnya
                    BukuBesar::create([
                        'akun_detail_id' => $belanja->akun_detail_id,
                        'ket' => 'pembatalan pembelian nota: ' . $belanja->nota,
                        'debet' => $belanja->pembayaran,
                        'kredit' => 0,
                        'kode' => 'batal',
                        'detail_id' => $belanja->id,
                    ]);
                }
            }

            // Hapus Hutang jika tidak bayar atau bayar sebagian
            if ($belanja->pembayaran < $belanja->total) {
                // Gunakan kriteria yang sama seperti relasiHutang di model Belanja
                $hutang = Hutang::where('detail_id', $belanja->id)
                    ->first();

                if ($hutang) {
                    $hutang->delete();
                }
            }

            // Reverse ProdukStok untuk setiap detail belanja
            $belanjaDetails = BelanjaDetail::where('belanja_id', $belanja->id)->get();

            foreach ($belanjaDetails as $detail) {
                $produk = Produk::find($detail->produk_id);

                if ($produk && $produk->produkModel->stok == 1) {
                    // Buat reversal entry ProdukStok (kurang = jumlah yang ditambah sebelumnya)
                    // Stok akan berkurang, tetapi HPP tetap karena adalah weighted average historis
                    app(StokService::class)->kurang(
                        $detail->produk_id,
                        resolve_cabang_id($belanja->cabang_id),
                        $detail->jumlah,
                        'batal',
                        'pembatalan belanja nota: ' . $belanja->nota,
                        $belanja->id,
                        ['user_id' => auth()->user()->id],
                        false
                    );
                }
            }

            // Hapus BelanjaDetail
            BelanjaDetail::where('belanja_id', $belanja->id)->delete();

            // Hapus gambar jika ada
            if ($belanja->gambar) {
                $gambar_path = public_path('uploads/belanja/' . $belanja->gambar);
                if (file_exists($gambar_path)) {
                    unlink($gambar_path);
                }
            }

            // Hapus Belanja
            $belanja->delete();
        });

        return redirect()->route('belanja.index')->withSuccess(__('Belanja deleted successfully.'));
    }

}
