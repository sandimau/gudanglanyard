@extends('layouts.app')

@section('title')
    {{ isset($belanja) ? 'Edit Belanja' : 'Create Belanjas' }}
@endsection

@section('content')
    @php
        $details = isset($belanja) ? $belanja->belanjaDetail->values() : collect();
        $rowCount = max(9, count(old('barang_beli_id', [])), $details->count() + (isset($belanja) ? 3 : 0));
        $diskon = isset($belanja) ? max(0, $details->sum(fn ($item) => $item->harga * $item->jumlah) - $belanja->total) : 0;
    @endphp
    <div class="card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="card-title">{{ isset($belanja) ? 'Edit belanja' : 'tambah belanja' }}</h5>
                </div>
                <a href="{{ route('belanja.index') }}" class="btn btn-success ">back</a>
            </div>
        </div>
        <div class="card-body">
            @include('layouts.includes.messages')
            <form method="POST" action="{{ isset($belanja) ? route('belanja.update', $belanja->id) : route('belanja.store') }}" enctype="multipart/form-data">
                @csrf
                @isset($belanja)
                    @method('PUT')
                    <p class="text-muted">Perubahan stok dicatat sebagai selisih. HPP transaksi historis tidak dihitung ulang.</p>
                @endisset
                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-group mb-3">
                            <label for="nama" class="mb-2">Supplier</label>
                            <div id="autocomplete" class="autocomplete">
                                <input class="autocomplete-input {{ $errors->has('kontak_id') ? 'is-invalid' : '' }}"
                                    placeholder="cari supplier" aria-label="cari kontak" name="supplier_nama"
                                    value="{{ old('supplier_nama', isset($belanja) ? optional($belanja->kontak)->nama : '') }}">
                                <span id="closeBrg"></span>
                                <ul class="autocomplete-result-list"></ul>
                                <input type="hidden" id="kontakId" name="kontak_id" value="{{ old('kontak_id', $belanja->kontak_id ?? '') }}">
                            </div>
                            @if ($errors->has('kontak_id'))
                                <div class="invalid-feedback z-10">
                                    {{ $errors->first('kontak_id') }}
                                </div>
                            @endif
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="mb-3">
                            <label for="formFile" class="form-label">bon</label>
                            <input class="form-control" type="file" id="formFile" name="gambar">
                            @if (isset($belanja) && $belanja->gambar)
                                <a href="{{ asset('uploads/belanja/' . $belanja->gambar) }}" target="_blank">Lihat bon saat ini</a>
                                <small class="d-block">Kosongkan jika bon tidak diganti.</small>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-lg-6">
                        <div class="form-group mb-3">
                            <div class="input-group mb-3"><span class="input-group-text" id="basic-addon3">no nota</span>
                                <input class="form-control" id="basic-url" type="text" name="nota"
                                    aria-describedby="basic-addon3" value="{{ old('nota', $belanja->nota ?? '') }}">
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="form-group mb-3">
                            <input class="form-control {{ $errors->has('tanggal_beli') ? 'is-invalid' : '' }}"
                                type="date" name="tanggal_beli" id="tanggal_beli" value="{{ old('tanggal_beli', isset($belanja) ? \Illuminate\Support\Carbon::parse($belanja->tanggal_beli)->format('Y-m-d') : date('Y-m-d')) }}">
                            @if ($errors->has('tanggal_beli'))
                                <div class="invalid-feedback">
                                    {{ $errors->first('tanggal_beli') }}
                                </div>
                            @endif
                        </div>
                    </div>
                    <div class="table-responsive m-t-15">
                        <table class="table" id="table-barang">
                            <thead>
                                <tr style="background-color: #e9ecef">
                                    <th style="width:300px">Barang</th>
                                    <th>keterangan</th>
                                    <th>satuan</th>
                                    <th>jumlah</th>
                                    <th>harga</th>
                                    <th>subtotal</th>
                                </tr>
                            </thead>
                            <tbody id="table_body">
                                @for ($i = 1; $i <= $rowCount; $i++)
                                    @php($detail = $details->get($i - 1))
                                    <tr>
                                        <td>
                                            <div id="autocomplete{{ $i }}" class="autocomplete">
                                                <input id="hasilInput{{ $i }}" class="autocomplete-input"
                                                    name="hasilInput[]" value="{{ old('hasilInput.' . ($i - 1), optional(optional($detail)->produk)->namaLengkap) }}" />
                                                <ul class="autocomplete-result-list"></ul>
                                            </div>
                                            <input type="hidden" name="barang_beli_id[]" id="dataBarang{{ $i }}"
                                                value="{{ old('barang_beli_id.' . ($i - 1), optional($detail)->produk_id) }}">
                                            <span id="closeBarang{{ $i }}"><button onclick="clearAuto({{ $i }})" type="button" class="btn btn-sm btn-warning">×</button></span>
                                        </td>
                                        <td>
                                            <input id="ket{{ $i }}" name="keterangan[]" class="form-control"
                                                type="text" value="{{ old('keterangan.' . ($i - 1), optional($detail)->keterangan) }}" />
                                        </td>
                                        <td>
                                            <input id="satuan{{ $i }}" readonly class="form-control"
                                                name="satuan[]" type="text" value="{{ old('satuan.' . ($i - 1), optional(optional(optional($detail)->produk)->produkModel)->satuan) }}" />
                                        </td>
                                        <td>
                                            <input id="jumlah{{ $i }}" name="jumlah[]" step=".01"
                                                onchange="updateHarga({{ $i }})" class="form-control" type="number" value="{{ old('jumlah.' . ($i - 1), optional($detail)->jumlah) }}" />
                                        </td>
                                        <td>
                                            <input id="harga{{ $i }}" name="harga[]" class="form-control"
                                                onchange="updateHarga({{ $i }})" step=".01" type="number" value="{{ old('harga.' . ($i - 1), optional($detail)->harga) }}" />
                                        </td>
                                        <td>
                                            <input id="subtotal{{ $i }}" readonly
                                                class="form-control text-right" type="number" />
                                        </td>
                                    </tr>
                                @endfor
                            </tbody>
                            <tfoot>
                                <hr>
                                <tr>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td class="text-right">
                                        <span>diskon</span><br>
                                    </td>
                                    <td class="text-right">
                                        <input onchange="updateSubTotal()" id="diskon" name="diskon"
                                            class="form-control text-right" type="number" step=".01" value="{{ old('diskon', $diskon) }}" />
                                    </td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td class="text-right">
                                        <b><span>Total</span></b> <br>
                                    </td>
                                    <td class="text-right">
                                        <input id="total" name="total" class="form-control text-right"
                                            type="number" step=".01" readonly />
                                    </td>
                                </tr>
                                <tr>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td class="text-right">
                                        <b><span>Pembayaran awal</span></b> <br>
                                    </td>
                                    <td class="text-right">
                                        <input id="pembayaran" name="pembayaran" onchange="updatePembayaran()"
                                            class="form-control text-right {{ $errors->has('pembayaran') ? 'is-invalid' : '' }}"
                                            type="number" step=".01" value="{{ old('pembayaran', $belanja->pembayaran ?? 0) }}" />
                                        <small>Pembayaran saat belanja, tidak termasuk cicilan di menu hutang.</small>
                                        @if ($errors->has('pembayaran'))
                                            <div class="invalid-feedback">
                                                {{ $errors->first('pembayaran') }}
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                                @isset($belanja)
                                    <tr>
                                        <td colspan="5" class="text-end">Cicilan sudah dibayar</td>
                                        <td><input id="cicilan" class="form-control" readonly value="{{ $belanja->total_cicilan }}"></td>
                                    </tr>
                                    <tr>
                                        <td colspan="5" class="text-end">Sisa hutang setelah perubahan</td>
                                        <td>
                                            <input id="sisaHutang" class="form-control" readonly>
                                            <small id="statusPembayaran"></small>
                                            @if ($belanja->relasiHutang)
                                                <a class="d-block" href="{{ route('hutang.bayar', $belanja->relasiHutang->id) }}">Lihat / bayar cicilan</a>
                                            @endif
                                        </td>
                                    </tr>
                                @endisset
                                <tr>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td class="text-right">
                                        <b><span>kas</span></b> <br>
                                    </td>
                                    <td>
                                        <div class="form-group mb-3" id="kasContainer" style="display:none;">
                                            <select
                                                class="form-select {{ $errors->has('akun_detail_id') ? 'is-invalid' : '' }}"
                                                name="akun_detail_id" id="akun_detail_id">
                                                @foreach ($kas as $id => $entry)
                                                    <option value="{{ $id }}"
                                                        {{ old('akun_detail_id', $belanja->akun_detail_id ?? null) == $id ? 'selected' : '' }}>
                                                        {{ $entry }}</option>
                                                @endforeach
                                            </select>
                                            @if ($errors->has('akun_detail_id'))
                                                <div class="invalid-feedback">
                                                    {{ $errors->first('akun_detail_id') }}
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="form-group">
                    <button class="btn btn-primary mt-4" type="submit">
                        save
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('after-scripts')
    <script src="{{ asset('js/autocomplete.min.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('js/autocomplete.css') }}">
    <script>
        new Autocomplete('#autocomplete', {
            search: input => {
                const url = "{{ url('admin/supplier/api?q=') }}" + `${escape(input)}`;
                return new Promise(resolve => {
                    if (input.length < 1) {
                        return resolve([])
                    }

                    fetch(url)
                        .then(response => response.json())
                        .then(data => {
                            resolve(data);
                        })
                })
            },
            getResultValue: result => result.perusahaan ? result.nama + ' - ' + result.perusahaan : result.nama,
            onSubmit: result => {
                let kontak = document.getElementById('kontakId');
                kontak.value = result.id;

                let btn = document.getElementById("closeBrg");
                btn.style.display = "block";
                btn.innerHTML =
                    `<button onclick="clearData()" type="button" class="btnClose btn-warning"><i class='bx bx-x-circle' ></i></button>`;

            },
        })

        function clearData() {
            let btn = document.getElementById("closeBrg");
            btn.style.display = "none";
            let auto = document.querySelector(".autocomplete-input");
            auto.value = null;
            let idProduk = document.getElementById('kontakId');
            idProduk.value = null;
        }

        for (let i = 1; i <= {{ $rowCount }}; i++) {
            new Autocomplete('#autocomplete' + i, {
                search: input => {
                    const url = "{{ url('admin/produkBeli/api?q=') }}" + `${escape(input)}`;
                    return new Promise(resolve => {
                        if (input.length < 1) {
                            return resolve([])
                        }

                        fetch(url)
                            .then(response => response.json())
                            .then(data => {
                                resolve(data);
                            })
                    })
                },
                getResultValue: result => result.varian ? result.kategori + ' - ' + result.nama + ' - ' + result
                    .varian : result.kategori + ' - ' + result.nama,
                onSubmit: result => {
                    //insert id barang
                    let dataBarang = document.getElementById('dataBarang' + i);
                    dataBarang.value = result.id;

                    //set satuan
                    let satuan = document.getElementById("satuan" + i);
                    satuan.value = result.satuan;

                    //set ket
                    let ket = document.getElementById("ket" + i);

                    //set jumlah
                    let jumlah = document.getElementById("jumlah" + i);
                    jumlah.value = result.jumlah;

                    //set harga
                    let harga = document.getElementById("harga" + i);
                    if (result.harga_beli) {
                        harga.value = result.harga_beli;
                    } else {
                        harga.value = result.harga;
                    }
                    harga.onchange = function() {
                        updateHarga(i);
                    };

                    //set subtotal
                    let subtotal = document.getElementById("subtotal" + i);
                    jumlah.onchange = function() {
                        subtotal.value = harga.value * jumlah.value;
                        updateSubTotal();
                    };

                    let btn = document.getElementById("closeBarang" + i);
                    btn.style.display = "block";
                    btn.innerHTML =
                        `<button onclick="clearAuto(${i})" type="button" class="btn rounded-pill btn-sm btn-warning"><i class='bx bx-x-circle' ></i></button>`;
                    updateHarga(i);
                },
            })
        }

        function clearAuto(result) {
            let auto = document.querySelector("#hasilInput" + result);
            auto.value = null;

            //insert id barang
            let dataBarang = document.getElementById('dataBarang' + result);
            dataBarang.value = null;

            //set satuan
            let satuan = document.getElementById("satuan" + result);
            satuan.value = null;

            //set ket
            let ket = document.getElementById("ket" + result);
            ket.value = null;

            //set jumlah
            let jumlah = document.getElementById("jumlah" + result);
            jumlah.value = null;

            //set harga
            let harga = document.getElementById("harga" + result);
            harga.value = null;

            //set subtotal
            let subtotal = document.getElementById("subtotal" + result);
            subtotal.value = null;

            let btn = document.getElementById("closeBarang" + result);
            btn.style.display = "none";
            updateSubTotal();
        }

        function updateHarga(i) {
            //set jumlah
            let jumlah = document.getElementById("jumlah" + i);
            //set harga
            let harga = document.getElementById("harga" + i);

            //set subtotal
            let subtotal = document.getElementById("subtotal" + i);
            subtotal.value = harga.value * jumlah.value;
            updateSubTotal();
        }

        function updateSubTotal() {
            let sum = [];
            for (let i = 1; i <= {{ $rowCount }}; i++) {
                let subtotal = document.getElementById("subtotal" + i);
                if (subtotal.value != '') {
                    sum.push(parseFloat(subtotal.value));
                }
            }
            let total = document.getElementById('total');
            // let pembayaran = document.getElementById('pembayaran');
            let diskon = document.getElementById('diskon');
            total.value = sum.reduce((a, b) => a + b, 0) - diskon.value;
            updateSisaHutang();
            // pembayaran.value = sum.reduce((a, b) => a + b, 0) - diskon.value;
        }

        function updatePembayaran() {
            let pembayaran = document.getElementById('pembayaran');
            if (pembayaran.value > 0) {
                document.getElementById('kasContainer').style.display = 'block';
            } else {
                document.getElementById('kasContainer').style.display = 'none';
            }
            updateSisaHutang();
        }

        function updateSisaHutang() {
            const sisaInput = document.getElementById('sisaHutang');
            if (!sisaInput) return;
            const sisa = Math.round(((parseFloat(document.getElementById('total').value) || 0)
                - (parseFloat(document.getElementById('pembayaran').value) || 0)
                - (parseFloat(document.getElementById('cicilan').value) || 0)) * 100) / 100;
            sisaInput.value = sisa;
            document.getElementById('statusPembayaran').textContent = sisa < 0
                ? 'Pembayaran melebihi total. Periksa pembayaran awal dan cicilan.'
                : (sisa === 0 ? 'Lunas' : 'Belum lunas');
        }
        for (let i = 1; i <= {{ $rowCount }}; i++) {
            updateHarga(i);
        }
        updatePembayaran();
    </script>
    <style>
        #autocomplete,
        #autocompleteProduk {
            max-width: 600px;
        }

        #closeBrg,
        #closeBrgProduk {
            position: relative;
        }

        #closeBrg button,
        #closeBrgProduk button {
            position: absolute;
            right: -15px;
            top: -40px;
        }

        .btnClose {
            padding: 4px 8px;
            border: 0;
            border-radius: 50px;
            background: #fdc54c;
        }

        .autocomplete-input.is-invalid,
        .autocomplete-input.invalid {
            border: solid 1px red;
        }
    </style>
    @for ($i = 1; $i <= $rowCount; $i++)
        <style>
            #closeBarang{{ $i }} {
                position: relative;
            }

            #closeBarang{{ $i }} button {
                position: absolute;
                right: -15px;
                top: -40px;
            }

            .autocomplete-result-list {
                z-index: 50 !important;
            }
        </style>
    @endfor
@endpush
