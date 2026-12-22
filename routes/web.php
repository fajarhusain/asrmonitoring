<?php

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\KecamatanController;
use App\Http\Controllers\Admin\KdmpController;
use App\Http\Controllers\Admin\PolicyController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CloseShiftController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReorderRequestController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'create'])->name('login');
    Route::post('/masuk', [AuthController::class, 'store'])->middleware('throttle:20,1');
});

Route::middleware(['auth', 'auth.session', 'ready'])->group(function () {
    Route::post('/keluar', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/kata-sandi', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('/kata-sandi', [AuthController::class, 'updatePassword'])->name('password.update');

    Route::get('/', HomeController::class);
    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications');
    Route::get('/notifikasi/terbaru', [NotificationController::class, 'latest'])->name('notifications.latest');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'readAll']);
    Route::get('/notifikasi/{id}', [NotificationController::class, 'open']);

    // Dipakai kedua peran; pembatasan per KDMP ada di policy dan ReportFilter.
    Route::get('/laporan', [CloseShiftController::class, 'index'])->name('reports.index');
    Route::get('/laporan/{report}', [CloseShiftController::class, 'show'])->whereNumber('report')->name('reports.show');
    Route::get('/laporan/{report}/template-berita-acara', [DocumentTemplateController::class, 'forReport'])->name('reports.difference-minutes-template');
    Route::get('/laporan/{report}/pdf', [CloseShiftController::class, 'pdf'])->name('reports.pdf');
    Route::get('/bukti/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
    Route::get('/template/berita-acara-selisih', [DocumentTemplateController::class, 'show'])->name('templates.difference-minutes');
    Route::get('/rekap', [ExportController::class, 'index'])->name('exports.index');
    Route::get('/rekap/{report}/{format}', [ExportController::class, 'download'])->whereIn('format', ['xlsx', 'pdf'])->name('exports.download');
    Route::get('/pesanan-ulang', [ReorderRequestController::class, 'index'])->name('reorders.index');

    Route::middleware('role:manajer_kdmp')->group(function () {
        Route::get('/beranda', [HomeController::class, 'manager'])->name('manager.home');
        Route::get('/laporan/baru', [CloseShiftController::class, 'create'])->name('reports.create');
        Route::post('/laporan', [CloseShiftController::class, 'store'])->name('reports.store');
        Route::get('/laporan/{report}/ubah', [CloseShiftController::class, 'edit'])->name('reports.edit');
        Route::put('/laporan/{report}', [CloseShiftController::class, 'update'])->name('reports.update');
        Route::post('/laporan/{report}/kirim', [CloseShiftController::class, 'submit'])->name('reports.submit');
        Route::post('/laporan/{report}/susulan', [CloseShiftController::class, 'late'])->name('reports.late');
        Route::post('/laporan/{report}/koreksi', [VerificationController::class, 'requestCorrection'])->name('corrections.store');
        Route::post('/laporan/{report}/bukti', [AttachmentController::class, 'store'])->name('attachments.store');
        Route::post('/laporan/{report}/bukti/scan-transfer', [AttachmentController::class, 'scanTransfer'])->name('attachments.scan-transfer');
        Route::delete('/bukti/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
        Route::post('/pesanan-ulang', [ReorderRequestController::class, 'store'])->name('reorders.store');
        Route::post('/pesanan-ulang/{order}/barang-tiba', [ReorderRequestController::class, 'reportArrival'])->name('reorders.arrival');
    });

    Route::middleware('role:asr_admin,asr_verifikator,asr_wilayah')->group(function () {
        Route::get('/dashboard', [HomeController::class, 'dashboard'])->name('dashboard');
        Route::post('/laporan/{report}/verifikasi', [VerificationController::class, 'store'])->name('verifications.store');
        Route::post('/laporan/{report}/normalisasi', [VerificationController::class, 'normalize'])->name('verifications.normalize');
        Route::post('/koreksi/{correction}', [VerificationController::class, 'decideCorrection'])->name('corrections.decide');
        Route::post('/pesanan-ulang/{order}/keputusan', [ReorderRequestController::class, 'decideRequest'])->name('reorders.decide');
        Route::post('/pesanan-ulang/{order}/verifikasi-barang', [ReorderRequestController::class, 'verifyArrival'])->name('reorders.verify-arrival');
        Route::post('/pesanan-ulang/{order}/wms', [ReorderRequestController::class, 'markWms'])->name('reorders.wms');
        Route::post('/pesanan-ulang/supplier', [ReorderRequestController::class, 'storeSupplier'])->name('reorders.suppliers.store');
        Route::post('/pesanan-ulang/supplier/{supplier}', [ReorderRequestController::class, 'updateSupplier'])->name('reorders.suppliers.update');
        Route::post('/pesanan-ulang/supplier/{supplier}/status', [ReorderRequestController::class, 'setSupplierActive'])->name('reorders.suppliers.status');
        Route::post('/pesanan-ulang/supplier/{supplier}/produk', [ReorderRequestController::class, 'storeSupplierProduct'])->name('reorders.products.store');
        Route::post('/pesanan-ulang/produk/{product}', [ReorderRequestController::class, 'updateSupplierProduct'])->name('reorders.products.update');
        Route::post('/pesanan-ulang/produk/{product}/status', [ReorderRequestController::class, 'setSupplierProductActive'])->name('reorders.products.status');
    });

    Route::middleware('role:asr_admin')->prefix('pengaturan')->name('admin.')->group(function () {
        Route::get('/kecamatan', [KecamatanController::class, 'index'])->name('kecamatans');
        Route::post('/kecamatan', [KecamatanController::class, 'store']);
        Route::get('/kebijakan', [PolicyController::class, 'index'])->name('policies');
        Route::post('/kebijakan', [PolicyController::class, 'store']);
        Route::post('/kebijakan/{policy}/akhiri', [PolicyController::class, 'end']);
        Route::post('/template-berita-acara', [DocumentTemplateController::class, 'store'])->name('difference-minutes-template');
        Route::get('/shift', [ShiftController::class, 'index'])->name('shifts');
        Route::post('/shift/{shift?}', [ShiftController::class, 'store']);
        Route::get('/audit', AuditController::class)->name('audit');
    });

    Route::middleware('role:asr_admin,asr_wilayah')->prefix('pengaturan')->name('admin.')->group(function () {
        Route::get('/kdmp', [KdmpController::class, 'index'])->name('kdmps');
        Route::post('/kdmp/impor', [KdmpController::class, 'import']);
        Route::post('/kdmp/{kdmp?}', [KdmpController::class, 'store']);
        Route::get('/pengguna', [UserController::class, 'index'])->name('users');
        Route::post('/pengguna/{user}/reset-sandi', [UserController::class, 'resetPassword']);
        Route::post('/pengguna/{user?}', [UserController::class, 'store']);
    });
});
