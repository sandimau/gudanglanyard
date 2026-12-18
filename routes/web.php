<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\LinkController;
use App\Http\Controllers\Admin\LinkPageController;
use App\Http\Controllers\Webhook\ShopeeLivePushController;
use App\Http\Controllers\Webhook\ShopeeReturnSyncController;
use App\Http\Controllers\Cron\AsetPenyusutanController;
use App\Http\Controllers\Cron\AbsensiJamPulangController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    if (!auth()->check()) {
        return redirect('/login');
    }

    return user_has_role_insensitive('konten')
        ? redirect()->route(konten_landing_route())
        : redirect()->route('dashboard');
});

Route::get('/order/hapusOnline', [OrderController::class, 'hapusOnline'])->name('order.hapusOnline');

// Public Link Page (seperti Linktree)
Route::get('/link/{slug}', [LinkController::class, 'show'])->name('link.show');

Route::get('/shopee/auth/{id?}', [ShopeeLivePushController::class, 'auth'])
    ->name('webhook.shopee.auth');

Route::post('/webhook/shopee/push', [ShopeeLivePushController::class, 'push'])->name('webhook.shopee.push');

Route::get('/shopee/manualRefresh', [ShopeeLivePushController::class, 'manualRefreshToken'])->name('webhook.shopee.manualRefresh');
Route::get('/shopee/bersihkanBuffer', [\App\Http\Controllers\Webhook\BufferController::class, 'bersihkanBuffer'])->name('webhook.shopee.bersihkanBuffer');
Route::get('/shopee/updateBufferCancel', [\App\Http\Controllers\Webhook\BufferController::class, 'updateBufferCancel'])->name('webhook.shopee.updateBufferCancel');
Route::get('/shopee/sync-stok', [\App\Http\Controllers\Webhook\ShopeeStockSyncController::class, 'sync'])->name('webhook.shopee.syncStok');
Route::get('/shopee/finish-shipped', [\App\Http\Controllers\Webhook\BufferController::class, 'completeShippedOrders'])->name('webhook.shopee.finishShipped');
Route::get('/shopee/sync-returns', [ShopeeReturnSyncController::class, 'sync'])->name('webhook.shopee.syncReturns');

// Buffer Controller Routes
Route::prefix('buffer')->name('buffer.')->group(function () {
    Route::get('/wallet', [\App\Http\Controllers\Webhook\BufferController::class, 'wallet'])->name('wallet');
    Route::get('/pending', [\App\Http\Controllers\Webhook\BufferController::class, 'cekBufferPending'])->name('pending');
    Route::get('/proses', [\App\Http\Controllers\Webhook\BufferController::class, 'prosesBuffer'])->name('proses');
    Route::get('/proses/{nota}', [\App\Http\Controllers\Webhook\BufferController::class, 'prosesBufferNota'])->name('proses.nota');
    Route::get('/updateProjectMpDetail', [\App\Http\Controllers\Webhook\BufferController::class, 'updateProjectMpDetail'])->name('updateProjectMpDetail');
    Route::get('/hapus-cancel', [\App\Http\Controllers\Webhook\BufferController::class, 'hapusCancelShopee'])->name('hapusCancelShopee');
    Route::get('/bersihkan', [\App\Http\Controllers\Webhook\BufferController::class, 'bersihkanBuffer'])->name('bersihkan');
    Route::get('/update', [\App\Http\Controllers\Webhook\BufferController::class, 'updateBuffer'])->name('update');
});

Route::get('/absensi/sync', [\App\Http\Controllers\Admin\AbsensiController::class, 'syncFromApi'])->name('absensi.sync');

// Cron eksternal: penyusutan aset tetap bulanan.
Route::get('/cron/aset-penyusutan', AsetPenyusutanController::class)->name('cron.aset.penyusutan');
Route::get('/cron/absensi-jam-pulang', AbsensiJamPulangController::class)->name('cron.absensi.jam.pulang');

/**
 * Auth Routes
 */
Auth::routes();



Route::group(['namespace' => 'App\Http\Controllers'], function()
{
    Route::middleware(['auth', \App\Http\Middleware\RestrictKontenRole::class])->group(function () {

        Route::get('/whattodo', 'HomeController@index')->name('whattodo');
        Route::get('/profile', 'ProfileController@show')->name('profile.show');
        Route::get('/profile/{id}/cuti', 'ProfileController@cuti')->name('profile.cuti');
        Route::get('/profile/{id}/gaji', 'ProfileController@gaji')->name('profile.gaji');
        Route::get('/profile/{id}/lembur', 'ProfileController@lembur')->name('profile.lembur');
        Route::patch('/profile/{id}/update', 'ProfileController@update')->name('profile.update');

        Route::get('/deleteOrders', 'HomeController@DeleteOrders')->name('deleteOrders');

        //whattodo
        Route::get('/whattodo/create', 'HomeController@create')->name('whattodo.create');
        Route::post('/whattodo/create', 'HomeController@store')->name('whattodo.store');
        Route::get('/whattodo/{what}/edit', 'HomeController@edit')->name('whattodo.edit');
        Route::patch('/whattodo/{what}/update', 'HomeController@update')->name('whattodo.update');
        Route::delete('/whattodo/{what}/delete', 'HomeController@destroy')->name('whattodo.destroy');

        Route::resource('roles', RolesController::class);

        Route::resource('permissions', PermissionsController::class);

        Route::group(['prefix' => 'users'], function() {
            Route::get('/', 'UserController@index')->name('users.index');
            Route::get('/create', 'UserController@create')->name('users.create');
            Route::post('/create', 'UserController@store')->name('users.store');
            Route::get('/{user}/edit', 'UserController@edit')->name('users.edit');
            Route::patch('/{user}/update', 'UserController@update')->name('users.update');
            Route::delete('/{user}/delete', 'UserController@destroy')->name('users.destroy');
        });

        Route::group(['prefix' => 'admin', 'namespace' => 'Admin'], function () {
            // Dashboard
            Route::get('/dashboard', 'DashboardController@index')->name('dashboard');

            // Referensi HPP dari lembar perhitungan bahan dan ID card.
            Route::get('/hpp', 'HppReferensiController@index')->middleware('can:hpp_access')->name('hpp.index');
            Route::get('/hpp/cari-produk', 'HppReferensiController@cariProduk')->middleware('can:hpp_access')->name('hpp.cariProduk');
            Route::get('/hpp/cari-produk-tali', 'HppReferensiController@cariProdukTali')->middleware('can:hpp_access')->name('hpp.cariProdukTali');
            Route::post('/hpp/tali', 'HppReferensiController@storeTali')->middleware('can:hpp_access')->name('hpp.tali.store');
            Route::post('/hpp/idcard-satuan', 'HppReferensiController@storeIdcardSatuan')->middleware('can:hpp_access')->name('hpp.idcard-satuan.store');
            Route::patch('/hpp/{id}', 'HppReferensiController@update')->middleware('can:hpp_access')->name('hpp.update');
            Route::post('/hpp/{id}/terapkan', 'HppReferensiController@terapkan')->middleware('can:hpp_access')->name('hpp.terapkan');

            Route::resource('akuns', 'AkunController');

            // akun details
            Route::resource('akunDetails', 'AkunDetailController');
            Route::get('/akunDetails/{akunDetail}/bukuBesar', 'AkunDetailController@bukubesar')->name('akundetail.bukubesar');
            Route::post('/akunDetails/{akunDetail}/modalAwal', 'AkunDetailController@storeModalAwal')->middleware('can:akun_kategori_create')->name('akundetail.modalAwal.store');
            Route::get('/akunDetails/{akunDetail}/transfer', 'AkunDetailController@transfer')->name('akundetail.transfer');
            Route::post('/transfer/create', 'AkunDetailController@transferStore')->name('transfer.store');
            Route::get('/akunDetails/{akunDetail}/transferLain', 'AkunDetailController@transferLain')->name('akundetail.transferLain');
            Route::post('/transferLain/create', 'AkunDetailController@transferStoreLain')->name('transferLain.store');
            Route::get('/kas', 'AkunDetailController@kas')->name('akunDetail.kas');

            Route::get('/pembayaran', 'PembayaranController@index')->name('pembayaran.index');

            Route::resource('akunKategoris', 'AkunKategoriController');

            // member
            Route::resource('members', 'MemberController');
            Route::get('/nonaktif', 'MemberController@nonaktif')->name('members.nonaktif');
            Route::get('/cuti/{member}', 'MemberController@cuti')->name('members.cuti');
            Route::get('/kasbon/{member}', 'MemberController@kasbon')->name('members.kasbon');
            Route::get('/lembur/{member}', 'MemberController@lembur')->name('members.lembur');
            Route::get('/tunjangan/{member}', 'MemberController@tunjangan')->name('members.tunjangan');
            Route::get('/penggajian/{member}', 'MemberController@penggajian')->name('members.penggajian');
            Route::get('/gaji/{member}', 'MemberController@gaji')->name('members.gaji');
            Route::get('/ijin/{member}', 'MemberController@ijin')->name('members.ijin');
            Route::get('/freelance', 'MemberController@freelance')->name('members.freelance');
            Route::get('/freelance/create', 'MemberController@freelanceCreate')->name('freelance.create');
            Route::post('/freelance/create', 'MemberController@freelanceStore')->name('freelance.store');
            Route::get('/freelance/{member}/show', 'MemberController@showFreelance')->name('members.showFreelance');
            Route::get('/freelance/{member}/edit', 'MemberController@editFreelance')->name('freelance.edit');
            Route::patch('/freelance/{member}/update', 'MemberController@updateFreelance')->name('freelance.update');
            Route::get('/freelance/penggajian/{member}', 'MemberController@penggajianFreelance')->name('members.penggajianFreelance');
            Route::get('/freelance/{member}/tagihan', 'MemberController@freelanceTagihan')->name('members.freelanceTagihan');
            Route::get('/freelance/tagihan/{freelanceTagihan}/bayar', 'MemberController@bayarTagihan')->name('members.freelanceTagihan.bayar');
            Route::post('/freelance/tagihan/bayar', 'MemberController@storeBayarTagihan')->name('members.freelanceTagihan.storeBayar');
            Route::get('/freelance/{member}/tagihan/bayar-semua', 'MemberController@bayarSemuaTagihan')->name('members.freelanceTagihan.bayarSemua');
            Route::post('/freelance/{member}/tagihan/bayar-semua', 'MemberController@storeBayarSemuaTagihan')->name('members.freelanceTagihan.storeBayarSemua');

            // absensi
            Route::get('/absensi', 'AbsensiController@index')->name('absensi.index');
            Route::get('/absensi/create', 'AbsensiController@create')->name('absensi.create');
            Route::post('/absensi', 'AbsensiController@store')->name('absensi.store');
            Route::delete('/absensi/{absensi}', 'AbsensiController@destroy')->name('absensi.destroy');

            // absen wfh (input absen untuk member WFH)
            Route::get('/members/{member}/absenWfh', 'MemberController@absenWfh')->name('members.absenWfh');
            Route::post('/members/{member}/absenWfh', 'MemberController@absenWfhStore')->name('members.absenWfhStore');

            //cuti
            Route::get('/members/{member}/cuti', 'CutiController@create')->name('cuti.create');
            Route::get('/members/{member}/ijin', 'CutiController@createIjin')->name('ijin.create');
            Route::post('/cuti/create', 'CutiController@store')->name('cuti.store');
            Route::post('/ijin/create', 'CutiController@storeIjin')->name('ijin.store');
            Route::get('/cuti/{cuti}/edit', 'CutiController@edit')->name('cuti.edit');
            Route::patch('/cuti/{cuti}/update', 'CutiController@update')->name('cuti.update');

            //lembur
            Route::get('/members/{member}/lembur', 'LemburController@create')->name('lembur.create');
            Route::post('/lembur/create', 'LemburController@store')->name('lembur.store');
            Route::get('/lembur/{lembur}/edit', 'LemburController@edit')->name('lembur.edit');
            Route::patch('/lembur/{lembur}/update', 'LemburController@update')->name('lembur.update');
            Route::get('/lembur/{lembur}/approve', 'LemburController@approve')->name('lembur.approve');
            Route::get('/lembur/{lembur}/reject', 'LemburController@reject')->name('lembur.reject');

            //kasbon
            Route::get('/members/{member}/kasbon', 'KasbonController@create')->name('kasbon.create');
            Route::post('/kasbon/create', 'KasbonController@store')->name('kasbon.store');
            Route::get('/kasbon/{kasbon}/edit', 'KasbonController@edit')->name('kasbon.edit');
            Route::patch('/kasbon/{kasbon}/update', 'KasbonController@update')->name('kasbon.update');
            Route::get('/members/{member}/bayar', 'KasbonController@bayar')->name('kasbon.bayar');
            Route::post('/kasbon/bayarStore', 'KasbonController@bayarStore')->name('kasbon.bayarStore');

            // tunjangan
            Route::get('/members/{member}/tunjangan', 'TunjanganController@create')->name('tunjangan.create');
            Route::post('/tunjangan/create', 'TunjanganController@store')->name('tunjangan.store');
            Route::get('/tunjangan/{tunjangan}/edit', 'TunjanganController@edit')->name('tunjangan.edit');
            Route::patch('/tunjangan/{tunjangan}/update', 'TunjanganController@update')->name('tunjangan.update');

            //level
            Route::resource('level', 'LevelController');

            //bagian
            Route::resource('bagian', 'BagianController');

            // gaji
            Route::get('/members/{member}/gaji', 'GajiController@create')->name('gaji.create');
            Route::post('/gaji/create', 'GajiController@store')->name('gaji.store');

            // penggajian
            Route::get('/members/{member}/penggajian', 'PenggajianController@create')->name('penggajian.create');
            Route::get('/penggajian/{penggajian}/slip', 'PenggajianController@slip')->name('penggajian.slip');
            Route::post('/penggajian/create', 'PenggajianController@store')->name('penggajian.store');
            Route::get('/freelance/{member}/penggajian', 'PenggajianController@createFreelance')->name('penggajian.createFreelance');
            Route::post('/freelance/penggajian/create', 'PenggajianController@storeFreelance')->name('penggajian.storeFreelance');

            //produkStoks
            Route::get('/produk/{produk}/produkStok', 'ProdukStokController@index')->name('produkStok.index');
            Route::get('/produk/{produk}/produk/create', 'ProdukStokController@create')->name('produkStok.create');
            Route::post('/produkStok', 'ProdukStokController@store')->name('produkStok.store');
            Route::get('/opnames', 'ProdukStokController@opname')->name('opnames.index');
            Route::post('/opnames/{produkStok}/editStore', 'ProdukStokController@editStore')->name('produkStok.editStore');
            Route::get('/pindah-gudang', 'PindahGudangController@index')->name('pindahGudang.index');
            Route::post('/pindah-gudang', 'PindahGudangController@store')->name('pindahGudang.store');
            Route::get('/pecah-stok', 'PecahStokController@index')->name('pecahStok.index');
            Route::post('/pecah-stok', 'PecahStokController@store')->name('pecahStok.store');

            // pemakaian
            Route::get('/pemakaian', 'PemakaianController@index')->name('pemakaian.index');
            Route::get('/pemakaian/create', 'PemakaianController@create')->name('pemakaian.create');
            Route::post('/pemakaian', 'PemakaianController@store')->name('pemakaian.store');
            Route::get('/pemakaian/{pemakaian}/edit', 'PemakaianController@edit')->name('pemakaian.edit');
            Route::patch('/pemakaian/{pemakaian}/update', 'PemakaianController@update')->name('pemakaian.update');

            // kontak
            Route::patch('/kontaks/{kontak}/blacklist', 'KontakController@updateBlacklist')->name('kontaks.blacklist');
            Route::resource('kontaks', 'KontakController');

            // produksi
            Route::resource('produksis', 'ProduksiController');
            Route::post('/produksis/update-urutan', 'ProduksiController@updateUrutan')->name('produksis.updateUrutan');

            // kalender dan proses konten
            Route::get('/konten/jadwal', 'KontenController@jadwal')->name('konten.jadwal');
            Route::get('/konten/semua', 'KontenController@semua')->name('konten.semua');
            Route::get('/konten/proses', 'KontenController@proses')->name('konten.proses');
            Route::get('/konten/create', 'KontenController@create')->name('konten.create');
            Route::post('/konten', 'KontenController@store')->name('konten.store');
            Route::get('/konten/{konten}/edit', 'KontenController@edit')->name('konten.edit');
            Route::patch('/konten/{konten}', 'KontenController@update')->name('konten.update');
            Route::delete('/konten/{konten}', 'KontenController@destroy')->name('konten.destroy');
            Route::patch('/konten/{konten}/tab', 'KontenController@updateTab')->name('konten.updateTab');
            Route::get('/konten/{konten}/chat', 'KontenController@chats')->name('konten.chat.index');
            Route::post('/konten/{konten}/chat', 'KontenController@storeChat')->name('konten.chat.store');
            Route::middleware(\App\Http\Middleware\EnsureKontenSetupRole::class)->group(function () {
                Route::get('/konten/setup', 'KontenTabController@index')->name('konten.setup');
                Route::post('/konten/setup', 'KontenTabController@store')->name('konten.tab.store');
                Route::patch('/konten/setup/{tab}', 'KontenTabController@update')->name('konten.tab.update');
                Route::delete('/konten/setup/{tab}', 'KontenTabController@destroy')->name('konten.tab.destroy');
                Route::post('/konten/setup/urutan', 'KontenTabController@reorder')->name('konten.tab.reorder');
            });

            // desain
            Route::middleware('can:desain_setup_access')->group(function () {
                Route::get('/desain/setup', 'DesainTabController@index')->name('desain.setup');
                Route::post('/desain/setup', 'DesainTabController@store')->name('desain.tab.store');
                Route::patch('/desain/setup/{tab}', 'DesainTabController@update')->name('desain.tab.update');
                Route::delete('/desain/setup/{tab}', 'DesainTabController@destroy')->name('desain.tab.destroy');
                Route::post('/desain/setup/urutan', 'DesainTabController@reorder')->name('desain.tab.reorder');
                Route::post('/desain/setup/kategori', 'DesainTabController@storeGroup')->name('desain.group.store');
                Route::post('/desain/setup/kategori/urutan', 'DesainTabController@reorderGroups')->name('desain.group.reorder');
                Route::patch('/desain/setup/kategori/{group}', 'DesainTabController@updateGroup')->name('desain.group.update');
                Route::delete('/desain/setup/kategori/{group}', 'DesainTabController@destroyGroup')->name('desain.group.destroy');
            });
            Route::middleware('can:desain_access')->group(function () {
                Route::get('/desain', 'DesainController@index')->name('desain.index');
                Route::get('/desain/proses', 'DesainController@proses')->name('desain.proses');
                Route::get('/desain/create', 'DesainController@create')->name('desain.create');
                Route::post('/desain', 'DesainController@store')->name('desain.store');
                Route::get('/desain/{desain}', 'DesainController@show')->name('desain.show');
                Route::post('/desain/{desain}/chat', 'DesainController@storeChat')->name('desain.chat.store');
                Route::get('/desain/{desain}/edit', 'DesainController@edit')->name('desain.edit');
                Route::patch('/desain/{desain}', 'DesainController@update')->name('desain.update');
                Route::delete('/desain/{desain}', 'DesainController@destroy')->name('desain.destroy');
                Route::patch('/desain/{desain}/tab', 'DesainController@updateTab')->name('desain.updateTab');
                Route::patch('/desain/{desain}/pemproses', 'DesainController@updatePemproses')->name('desain.updatePemproses');
            });

            // speks
            Route::resource('speks', 'SpekController');

            // pemproses
            Route::get('/pemproses', 'PemprosesController@index')->name('pemproses.index');
            Route::get('/pemproses/create', 'PemprosesController@create')->name('pemproses.create');
            Route::post('/pemproses', 'PemprosesController@store')->name('pemproses.store');
            Route::get('/pemproses/{pemproses}/edit', 'PemprosesController@edit')->name('pemproses.edit');
            Route::patch('/pemproses/{pemproses}/update', 'PemprosesController@update')->name('pemproses.update');

            // ars
            Route::resource('ars', 'ArController');

            //kategori
            Route::get('/kategori', 'KategoriController@index')->name('kategori.index');
            Route::get('/kategori/create', 'KategoriController@create')->name('kategori.create');
            Route::post('/kategori', 'KategoriController@store')->name('kategori.store');
            Route::get('/kategori/{kategori}/edit', 'KategoriController@edit')->name('kategori.edit');
            Route::patch('/kategori/{kategori}/update', 'KategoriController@update')->name('kategori.update');

            // sistem
            Route::get('/sistem', 'SistemController@index')->name('sistem.index');
            Route::get('/sistem/create', 'SistemController@create')->name('sistem.create');
            Route::post('/sistem', 'SistemController@store')->name('sistem.store');
            Route::get('/sistem/edit', 'SistemController@edit')->name('sistem.edit');
            Route::post('/sistem/update', 'SistemController@update')->name('sistem.update');

            // cabang
            Route::get('/cabang/switch/all', 'CabangController@switchAll')->name('cabang.switch.all');
            Route::get('/cabang/switch/{cabang}', 'CabangController@switch')->name('cabang.switch');
            Route::get('/cabang', 'CabangController@index')->name('cabang.index');
            Route::get('/cabang/create', 'CabangController@create')->name('cabang.create');
            Route::post('/cabang', 'CabangController@store')->name('cabang.store');
            Route::get('/cabang/{cabang}/edit', 'CabangController@edit')->name('cabang.edit');
            Route::patch('/cabang/{cabang}/update', 'CabangController@update')->name('cabang.update');

            // belanja
            Route::get('/belanja', 'BelanjaController@index')->name('belanja.index');
            Route::get('/belanja/create', 'BelanjaController@create')->name('belanja.create');
            Route::post('/belanja', 'BelanjaController@store')->name('belanja.store');
            Route::get('/belanja/{belanja}/edit', 'BelanjaController@edit')->name('belanja.edit');
            Route::put('/belanja/{belanja}', 'BelanjaController@update')->name('belanja.update');
            Route::get('/belanja/{belanja}', 'BelanjaController@detail')->name('belanja.detail');
            Route::delete('/belanja/{belanja}', 'BelanjaController@destroy')->name('belanja.destroy');

            //order
            Route::get('/order', 'OrderController@index')->name('order.index');
            Route::get('/order/marketplace', 'OrderController@marketplace')->name('order.marketplace');
            Route::get('/order/create', 'OrderController@create')->name('order.create');
            Route::post('/order', 'OrderController@store')->name('order.store');
            Route::get('/konsumen/api', 'OrderController@apiKonsumen')->name('order.konsumen');
            Route::get('/kontak/api', 'OrderController@apiKontak')->name('order.kontak');
            Route::get('/supplier/api', 'OrderController@apiSupplier')->name('order.supplier');
            Route::get('/produk/api', 'OrderController@apiProduk')->name('order.produk');
            Route::get('/produk/{produk}/resep', 'ProdukCustomResepController@index')->name('produkCustom.resep');
            Route::get('/produk/{produk}/resep/komponen', 'ProdukCustomResepController@apiKomponen')->name('produkCustom.resep.komponen');
            Route::post('/produk/{produk}/resep', 'ProdukCustomResepController@store')->name('produkCustom.resep.store');
            Route::put('/produk/{produk}/resep/{resep}', 'ProdukCustomResepController@update')->name('produkCustom.resep.update');
            Route::delete('/produk/{produk}/resep/{resep}', 'ProdukCustomResepController@destroy')->name('produkCustom.resep.destroy');
            Route::get('/produkBeli/api', 'OrderController@apiProdukBeli')->name('order.produkBeli');
            Route::get('/produkProduksi/api', 'OrderController@apiProdukProduksi')->name('order.produkProduksi');
            Route::get('/produksi/api', 'OrderController@apiProduksi')->name('order.produksi');
            Route::get('/produkStok/api', 'OrderController@apiProdukStok')->name('order.produkStok');
            Route::get('/order/dashboard', 'OrderController@dashboard')->name('order.dashboard');
            Route::get('/order/dashboardOnline', 'OrderController@dashboardOnline')->name('order.dashboardOnline');
            Route::get('/order/{order}/edit', 'OrderController@edit')->name('order.edit');
            Route::patch('/order/{order}/update', 'OrderController@update')->name('order.update');
            Route::get('/order/{order}/invoice', 'OrderController@invoice')->name('order.invoice');
            Route::get('/order/belumLunas', 'OrderController@unpaid')->name('order.unpaid');
            Route::get('/order/{order}/pembayaran', 'PembayaranController@show')->name('order.pembayaran');
            Route::get('/order/{order}/bayar', 'OrderController@bayar')->name('order.bayar');
            Route::post('/order/bayar', 'OrderController@storeBayar')->name('order.storeBayar');
            Route::post('/order/{order}/chat', 'OrderController@storeChat')->name('order.chatStore');
            Route::get('/order/{order}/chat', function ($order) {
                return redirect()->route('order.detail', $order);
            });
            Route::get('/order/omzet', 'OrderController@omzet')->name('order.omzet');
            Route::get('/order/omzetBulan', 'OrderController@omzetBulan')->name('order.omzetBulan');
            Route::get('/marketplace/omzetBulan', 'MarketplaceController@omzetBulan')->name('marketplaces.omzetBulan');
            Route::get('/order/arsip', 'OrderController@arsip')->name('order.arsip');
            Route::post('/order/hapusCancel', 'OrderController@hapusCancel')->name('order.hapusCancel');

            //order detail
            Route::get('/order/{order}/detail', 'OrderDetailController@index')->name('order.detail');
            Route::get('/order/{order}', 'OrderDetailController@create')->name('orderDetail.add');
            Route::post('/orderDetail/create', 'OrderDetailController@store')->name('orderDetail.store');
            Route::get('/orderDetail/{detail}/gambar', 'OrderDetailController@gambar')->name('orderDetail.gambar');
            Route::post('/orderDetail/upload', 'OrderDetailController@upload')->name('orderDetail.upload');
            Route::patch('/orderDetail/{detail}/status', 'OrderDetailController@updateStatus')->name('orderDetail.status');
            Route::patch('/orderDetail/{detail}/next-status', 'OrderDetailController@advanceStatus')->name('orderDetail.nextStatus');
            Route::patch('/order/{order}/pemproses', 'OrderController@updatePemproses')->name('order.pemproses');
            Route::patch('/orderDetail/{detail}/pemproses', 'OrderDetailController@updatePemproses')->name('orderDetail.pemproses');
            Route::get('/orderDetail/{detail}/edit', 'OrderDetailController@edit')->name('orderDetail.edit');
            Route::patch('/orderDetail/{detail}/update', 'OrderDetailController@update')->name('orderDetail.update');
            Route::get('/orderDetail/{detail}/editGambar', 'OrderDetailController@editGambar')->name('orderDetail.editGambar');
            Route::patch('/orderDetail/{detail}/updateGambar', 'OrderDetailController@updateGambar')->name('orderDetail.updateGambar');

            // catatan produk gagal saat proses produksi
            Route::get('/gagal-produksi', 'GagalProduksiController@index')->name('gagalProduksi.index');
            Route::post('/order/{order}/gagal-produksi', 'GagalProduksiController@storeOrder')->name('gagalProduksi.storeOrder');
            Route::post('/projectMp/{projectMp}/gagal-produksi', 'GagalProduksiController@storeProjectMp')->name('gagalProduksi.storeProjectMp');
            Route::delete('/gagal-produksi/{gagalProduksi}', 'GagalProduksiController@destroy')->name('gagalProduksi.destroy');

            //komplain
            Route::get('/komplain', 'KomplainController@index')->name('komplain.index');
            Route::post('/komplain', 'KomplainController@store')->name('komplain.store');
            Route::get('/komplain/{komplain}', 'KomplainController@show')->name('komplain.show');
            Route::patch('/komplain/{komplain}/approve', 'KomplainController@approve')->name('komplain.approve');
            Route::patch('/komplain/{komplain}/reject', 'KomplainController@reject')->name('komplain.reject');

            // retur Shopee
            Route::middleware('can:marketplace_access')->group(function () {
                Route::get('/shopee-returns', 'ShopeeReturnController@index')->name('shopeeReturn.index');
                Route::post('/shopee-returns/sync', 'ShopeeReturnController@sync')->name('shopeeReturn.sync');
                Route::get('/shopee-returns/{shopeeReturn}', 'ShopeeReturnController@show')->name('shopeeReturn.show');
            });

            //marketplaces
            Route::resource('marketplaces', 'MarketplaceController');
            Route::post('/marketplaces/{id}/uploadKeuangan', 'MarketplaceController@uploadKeuangan')->name('marketplaces.uploadKeuangan');
            Route::post('/marketplaces/{id}/uploadOrder', 'MarketplaceController@uploadOrder')->name('marketplaces.uploadOrder');
            Route::post('/marketplaces/{id}/uploadOrderTiktok', 'MarketplaceController@uploadOrderTiktok')->name('marketplaces.uploadOrderTiktok');
            Route::post('/marketplaces/{id}/uploadStok', 'MarketplaceController@uploadStok')->name('marketplaces.uploadStok');
            Route::get('/marketplaceProduk', 'MarketplaceController@produk')->name('marketplaces.produk');
            Route::post('/marketplaceProduk/updateHargaVarian', 'MarketplaceController@updateHargaVarian')->name('marketplaces.updateHargaVarian');
            Route::post('/marketplaceProduk/updateHargaModel', 'MarketplaceController@updateHargaModel')->name('marketplaces.updateHargaModel');
            Route::post('/marketplaceProduk/updateMargin', 'MarketplaceController@updateMargin')->name('marketplaces.updateMargin');
            Route::post('/marketplaceProduk/bulkStokMin', 'MarketplaceController@bulkStokMin')->name('marketplaces.bulkStokMin');
            Route::post('/marketplaces/{id}/updateHarga', 'MarketplaceController@updateHarga')->name('marketplaces.updateHarga');
            Route::post('/marketplaceProduk/updateHargaSemuaToko', 'MarketplaceController@updateHargaSemuaToko')->name('marketplaces.updateHargaSemuaToko');
            Route::get('/marketplaceSyncStok', 'MarketplaceController@syncStokStatus')->name('marketplaces.syncStokStatus');
            // Route::post('/marketplaces/{id}/uploadKeuanganTiktok', 'MarketplaceController@uploadKeuanganTiktok')->name('marketplaces.uploadKeuanganTiktok');
            Route::post('/marketplaces/{id}/uploadKeuanganTiktokBaru', 'MarketplaceController@uploadKeuanganTiktokBaru')->name('marketplaces.uploadKeuanganTiktokBaru');
            Route::get('/analisaMarketplace', 'MarketplaceController@analisa')->name('marketplaces.analisa');

            // Project Marketplace Dashboard
            Route::get('/projectmp/dashboard', 'ProjectMpController@dashboard')->name('projectmp.dashboard');
            Route::get('/projectmp/packing', 'ProjectMpController@packing')->name('projectmp.packing');
            Route::get('/projectmp/buffer-pending', 'ProjectMpController@bufferPending')->name('projectmp.bufferPending');
            Route::post('/projectmpDetail/{projectmp}/chat', 'ProjectMpController@storeChat')->name('projectMp.chatStore');
            Route::get('/projectmpDetail/{projectmp}/chat', function ($projectmp) {
                return redirect()->route('projectmp.detail', $projectmp);
            });
            Route::get('/projectmp', 'ProjectMpController@index')->name('projectmp.index');

            // ProjectMpDetail
            Route::get('/projectMpDetail/{projectMp}', 'ProjectMpDetailController@detail')->name('projectmp.detail');
            Route::get('/projectMp/{projectMp}/order/add', 'ProjectMpDetailController@createOrderProduk')->name('projectMpOrder.add');
            Route::post('/projectMpOrder/create', 'ProjectMpDetailController@storeOrderProduk')->name('projectMpOrder.store');
            Route::patch('/projectMpDetail/{projectMp}/status', 'ProjectMpDetailController@updateStatus')->name('projectMpDetail.status');
            Route::patch('/projectMpDetail/{detail}/next-status', 'ProjectMpDetailController@advanceStatus')->name('projectMpDetail.nextStatus');
            Route::patch('/projectMp/{projectMp}/pemproses', 'ProjectMpController@updatePemproses')->name('projectMp.pemproses');
            Route::patch('/projectMpDetail/{detail}/pemproses', 'ProjectMpDetailController@updatePemproses')->name('projectMpDetail.pemproses');
            Route::get('/projectMpDetail/{detail}/gambar', 'ProjectMpDetailController@gambar')->name('projectMpDetail.gambar');
            Route::post('/projectMpDetail/upload', 'ProjectMpDetailController@upload')->name('projectMpDetail.upload');
            Route::get('/projectMpDetail/{detail}/editGambar', 'ProjectMpDetailController@editGambar')->name('projectMpDetail.editGambar');
            Route::patch('/projectMpDetail/{detail}/updateGambar', 'ProjectMpDetailController@updateGambar')->name('projectMpDetail.updateGambar');
            Route::get('/projectMpDetail/{detail}/edit', 'ProjectMpDetailController@edit')->name('projectMpDetail.edit');
            Route::patch('/projectMpDetail/{detail}/update', 'ProjectMpDetailController@update')->name('projectMpDetail.update');

            // produk-kategori-utama
            Route::resource('produk-kategori-utama', 'ProdukKategoriUtamaController');

            // produk-kategori
            Route::resource('produk-kategori', 'ProdukKategoriController');

            // produk model
            Route::get('produkModel/gambar/{filename}', 'ProdukModelController@gambar')->name('produkModel.gambar');
            Route::resource('produkModel', 'ProdukModelController');

            // produk
            Route::resource('produks', 'ProdukController');
            Route::get('/produk/{produk}/stok', 'ProdukController@stok')->name('produk.stok');
            Route::get('/aset', 'ProdukController@aset')->name('produk.aset');
            Route::get('/aset/{kategori}', 'ProdukController@asetDetail')->name('produk.asetDetail');
            Route::get('/produk/omzet', 'ProdukController@omzet')->name('produk.omzet');
            Route::get('/produk/omzet/{kategori}', 'ProdukController@omzetDetail')->name('produk.omzetDetail');
            Route::get('/produk/{produk}/belanja', 'ProdukController@belanja')->name('produk.belanja');
            Route::delete('/produk/{produk}/delete/{kategori}', 'ProdukController@destroy')->name('produk.destroy');

            // laporan
            Route::middleware(\App\Http\Middleware\EnsureRingkasanRole::class)->group(function () {
                Route::get('/direktur-keuangan', function () {
                    return redirect()->route('laporan.ringkasanHutang');
                })->name('laporan.direkturKeuangan');
                Route::get('/ringkasan-hutang', 'DirekturKeuanganController@index')->name('laporan.ringkasanHutang');
                Route::get('/ringkasan-keuangan', 'DirekturKeuanganController@keuangan')->name('laporan.ringkasanKeuangan');
                Route::get('/ringkasan-detail/{scope}/{metric}', 'DirekturKeuanganController@detail')->name('laporan.ringkasanDetail');
            });
            Route::get('/neraca', 'LaporanController@neraca')->name('laporan.neraca');
            Route::get('/labarugi', 'LaporanController@labarugi')->name('laporan.labarugi');
            Route::get('/laporan-bahan', 'LaporanController@bahan')->middleware('can:laporan_access')->name('laporan.bahan');
            Route::get('/hutangbelanja', 'LaporanController@hutangBelanja')->name('laporan.hutangbelanja');
            Route::get('/labakotor', 'LaporanController@labakotor')->name('laporan.labakotor');
            Route::get('/labakotordetail', 'LaporanController@labakotordetail')->name('laporan.labakotordetail');
            Route::get('/tunjangan', 'LaporanController@tunjangan')->name('laporan.tunjangan');
            Route::get('/penggajian', 'LaporanController@penggajian')->name('laporan.penggajian');
            Route::get('/operasional', 'LaporanController@operasional')->name('laporan.operasional');
            Route::get('/operasionaldetail', 'LaporanController@operasionaldetail')->name('laporan.operasionaldetail');

            // hutang
            Route::get('/hutang', 'HutangController@index')->name('hutang.index');
            Route::get('/hutang/create/{jenis}', 'HutangController@create')->name('hutang.create');
            Route::post('/hutang', 'HutangController@store')->name('hutang.store');
            Route::get('/hutang/{hutang}/detail', 'HutangController@detail')->name('hutang.detail');
            Route::get('/hutang/{hutang}/bayar', 'HutangController@bayar')->name('hutang.bayar');
            Route::post('/hutang/bayar', 'HutangController@bayarStore')->name('hutang.bayarStore');

            // aset tetap
            Route::get('/aset-tetap', 'AsetController@index')->name('aset.index');
            Route::get('/aset-tetap/habis', 'AsetController@habis')->name('aset.habis');
            Route::get('/aset-tetap/create', 'AsetController@create')->name('aset.create');
            Route::post('/aset-tetap', 'AsetController@store')->name('aset.store');
            Route::get('/aset-tetap/produk/api', 'AsetController@apiProduk')->name('aset.produk.api');
            Route::get('/aset-tetap/kontak/api', 'AsetController@apiKontak')->name('aset.kontak.api');
            Route::get('/aset-tetap/{aset}/riwayat', 'AsetController@riwayat')->name('aset.riwayat');
            Route::get('/aset-tetap/{aset}/edit', 'AsetController@edit')->name('aset.edit');
            Route::patch('/aset-tetap/{aset}', 'AsetController@update')->name('aset.update');
            Route::get('/aset-tetap/{aset}/jual', 'AsetController@jual')->name('aset.jual');
            Route::post('/aset-tetap/{aset}/jual', 'AsetController@jualStore')->name('aset.jual.store');

            // produksis
            Route::get('/produksi', 'ProduksiProdukController@index')->name('produksi.index');
            Route::get('/produksi/create', 'ProduksiProdukController@create')->name('produksi.create');
            Route::post('/produksi', 'ProduksiProdukController@store')->name('produksi.store');
            Route::get('/produksi/{produksi}', 'ProduksiProdukController@show')->name('produksi.show');
            Route::post('/produksi/{produksi}/chat', 'ProduksiProdukController@storeChat')->name('produksi.chatStore');
            Route::get('/produksi/{produksi}/chat', function ($produksi) {
                return redirect()->route('produksi.show', $produksi);
            });
            Route::get('/produksi/{produksi}/edit', 'ProduksiProdukController@edit')->name('produksi.edit');
            Route::patch('/produksi/{produksi}/update', 'ProduksiProdukController@update')->name('produksi.update');
            Route::get('/produksi/{produksi}/selesai', 'ProduksiProdukController@selesai')->name('produksi.selesai');
            Route::post('/produksi/{produksi}/selesaiStore', 'ProduksiProdukController@selesaiStore')->name('produksi.selesaiStore');
            Route::get('/produksi/{produksi}/belanja', 'ProduksiProdukController@belanja')->name('produksi.belanja');
            Route::post('/produksi/{produksi}/belanja', 'ProduksiProdukController@belanjaStore')->name('produksi.belanjaStore');
            Route::delete('/produksi/{produksi}/belanja/{belanja}', 'ProduksiProdukController@belanjaDestroy')->name('produksi.belanjaDestroy');
            Route::get('/produksi/{produksi}/ambilBahan', 'ProduksiProdukController@ambilBahan')->name('produksi.ambilBahan');
            Route::post('/produksi/{produksi}/ambilBahan', 'ProduksiProdukController@ambilBahanStore')->name('produksi.ambilBahanStore');
            Route::delete('/produksi/{produksi}/ambilBahan/{bahan}', 'ProduksiProdukController@ambilBahanDestroy')->name('produksi.ambilBahanDestroy');

            // produk produksi
            Route::get('/produkProduksi', 'ProdukProduksiController@index')->name('produkProduksi.index');
            Route::get('/produkProduksi/create', 'ProdukProduksiController@create')->name('produkProduksi.create');
            Route::post('/produkProduksi', 'ProdukProduksiController@store')->name('produkProduksi.store');
            Route::delete('/produkProduksi/{produkProduksi}', 'ProdukProduksiController@destroy')->name('produkProduksi.destroy');
            Route::get('/produksi/{produksi}/hasilProduksi', 'ProdukProduksiController@hasilProduksi')->name('produksi.hasilProduksi');
            Route::post('/produksi/{produksi}/hasilProduksi', 'ProdukProduksiController@hasilProduksiStore')->name('produksi.hasilProduksiStore');
            Route::delete('/produksi/{produksi}/hasilProduksi/{hasil}', 'ProdukProduksiController@hasilProduksiDestroy')->name('produksi.hapusHasilProduksi');
            Route::get('/produksi/{produksi}/hasilProduksi/{hasil}/edit', 'ProdukProduksiController@editHasilProduksi')->name('produksi.editHasilProduksi');
            Route::patch('/produksi/{produksi}/hasilProduksi/{hasil}/update', 'ProdukProduksiController@updateHasilProduksi')->name('produksi.updateHasilProduksi');
            Route::post('/produksi/{produksi}/selesaiProduksi', 'ProdukProduksiController@selesaiProduksi')->name('produksi.selesaiProduksi');
            Route::post('/produksi/{produksi}/hasilProduksi/{hasil}/selesai', 'ProdukProduksiController@selesaiHasilProduksiSatuan')->name('produksi.selesaiHasilProduksi');
            Route::get('/produksi/{produksi}/produksiLagi', 'ProdukProduksiController@produksiLagi')->name('produksi.produksiLagi');

            // po
            Route::get('/po', 'POController@index')->name('po.index');
            Route::get('/po/create', 'POController@create')->name('po.create');
            Route::post('/po', 'POController@store')->name('po.store');
            Route::get('/po/{po}/edit', 'POController@edit')->name('po.edit');
            Route::patch('/po/{po}/update', 'POController@update')->name('po.update');
            Route::get('/po/{po}/show', 'POController@show')->name('po.show');
            Route::patch('/po/{po}/selesaiStore', 'POController@selesaiStore')->name('po.selesaiStore');
            Route::patch('/po/{po}/selesai', 'POController@selesai')->name('po.selesai');
            Route::get('/po/{po}/detail/{detail}/edit', 'POController@detailEdit')->name('po.detail.edit');
            Route::patch('/po/{po}/detail/{detail}/update', 'POController@detailUpdate')->name('po.detail.update');
            Route::delete('/po/{po}/detail/{detail}/destroy', 'POController@detailDestroy')->name('po.detail.destroy');
            Route::get('/po/{po}/detail/create', 'POController@detailCreate')->name('po.detail.create');
            Route::post('/po/{po}/detail/store', 'POController@detailStore')->name('po.detail.store');
            Route::get('/po/{po}/deposit', 'POController@deposit')->name('po.deposit');
            Route::post('/po/{po}/deposit/store', 'POController@depositStore')->name('po.deposit.store');
            Route::get('/po/{po}/belanja/create', 'POController@belanjaCreate')->name('po.belanja.create');
            Route::post('/po/{po}/belanja/store', 'POController@belanjaStore')->name('po.belanja.store');

            // analisa
            Route::get('/analisa/beban', 'AnalisaController@beban')->name('analisa.beban');
            Route::get('/analisa/beban/data', 'AnalisaController@getDataBeban')->name('analisa.beban.data');
            Route::get('/analisa/operasional', 'AnalisaController@operasional')->name('analisa.operasional');
            Route::get('/analisa/operasional/data', 'AnalisaController@getDataOperasional')->name('analisa.operasional.data');
            Route::get('/analisa/stok', 'AnalisaController@stok')->name('analisa.stok');
            Route::get('/analisa/stok/data', 'AnalisaController@getDataStok')->name('analisa.stok.data');
            Route::get('/analisa/stok/kategori', 'AnalisaController@getKategoriStok')->name('analisa.stok.kategori');

            // Link Pages (seperti Linktree)
            Route::resource('linkPages', 'LinkPageController');
            Route::get('/linkPages/{linkPage}/items', 'LinkPageController@items')->name('linkPages.items');
            Route::get('/linkPages/{linkPage}/items/create', 'LinkPageController@createItem')->name('linkPages.items.create');
            Route::post('/linkPages/{linkPage}/items', 'LinkPageController@storeItem')->name('linkPages.items.store');
            Route::get('/linkPages/{linkPage}/items/{item}/edit', 'LinkPageController@editItem')->name('linkPages.items.edit');
            Route::put('/linkPages/{linkPage}/items/{item}', 'LinkPageController@updateItem')->name('linkPages.items.update');
            Route::delete('/linkPages/{linkPage}/items/{item}', 'LinkPageController@destroyItem')->name('linkPages.items.destroy');
        });
    });
});
