<?php

use App\Http\Controllers\Admin\AccountManagementController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\CommodityController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MarketController;
use App\Http\Controllers\Admin\MlIntegrationController;
use App\Http\Controllers\Admin\PriceImportController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Middleware\AdminPermission;
use App\Http\Middleware\AuditAdminActivity;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', EnsureAdmin::class, AuditAdminActivity::class])
    ->group(function () {

        Route::get('/prices', [PriceImportController::class, 'index'])->name('prices.index');
        Route::get('/prices/template', [PriceImportController::class, 'template'])->name('prices.template');
        Route::post('/prices/import', [PriceImportController::class, 'store'])
            ->middleware(AdminPermission::class.':data')->name('prices.import');
        Route::get('/users', [AccountManagementController::class, 'index'])
            ->middleware(AdminPermission::class.':users')->name('users.index');
        Route::patch('/users/{account}', [AccountManagementController::class, 'update'])
            ->middleware(AdminPermission::class.':users')->name('users.update');
        Route::get('/accounts', [AccountManagementController::class, 'index'])
            ->middleware(AdminPermission::class.':accounts')->name('accounts.index');
        Route::patch('/accounts/{account}', [AccountManagementController::class, 'update'])
            ->middleware(AdminPermission::class.':accounts')->name('accounts.update');
        Route::post('/accounts', [AccountManagementController::class, 'store'])
            ->middleware(AdminPermission::class.':accounts')->name('accounts.store');
        Route::get('/audit', [AuditController::class, 'index'])
            ->middleware(AdminPermission::class.':audit')->name('audit.index');

        Route::get('/', [
            DashboardController::class,
            'index',
        ])->name('dashboard');

        Route::get('/commodities', [
            CommodityController::class,
            'index',
        ])->name('commodities.index');

        Route::get('/commodities/create', [
            CommodityController::class,
            'create',
        ])->middleware(AdminPermission::class.':data')->name('commodities.create');

        Route::post('/commodities', [
            CommodityController::class,
            'store',
        ])->middleware(AdminPermission::class.':data')->name('commodities.store');

        Route::get('/commodities/{commodity}/edit', [
            CommodityController::class,
            'edit',
        ])->middleware(AdminPermission::class.':data')->name('commodities.edit');

        Route::put('/commodities/{commodity}', [
            CommodityController::class,
            'update',
        ])->middleware(AdminPermission::class.':data')->name('commodities.update');

        Route::patch('/commodities/{commodity}/status', [
            CommodityController::class,
            'toggleStatus',
        ])->middleware(AdminPermission::class.':data')->name('commodities.toggle-status');

        Route::get('/markets', [
            MarketController::class, 'index',
        ])->name('markets.index');

        Route::get('/markets/create', [
            MarketController::class, 'create',
        ])->middleware(AdminPermission::class.':data')->name('markets.create');

        Route::post('/markets', [
            MarketController::class, 'store',
        ])->middleware(AdminPermission::class.':data')->name('markets.store');

        Route::get('/markets/{market}/edit', [
            MarketController::class, 'edit',
        ])->middleware(AdminPermission::class.':data')->name('markets.edit');

        Route::put('/markets/{market}', [
            MarketController::class, 'update',
        ])->middleware(AdminPermission::class.':data')->name('markets.update');

        Route::patch('/markets/{market}/status', [
            MarketController::class, 'toggleStatus',
        ])->middleware(AdminPermission::class.':data')->name('markets.toggle-status');

        Route::get('/forecasting', [MlIntegrationController::class, 'forecasts'])->name('ml.forecasts');
        Route::get('/models/evaluation', [MlIntegrationController::class, 'evaluations'])->name('ml.evaluations');
        Route::get('/recommendations', [MlIntegrationController::class, 'recommendations'])->name('ml.recommendations');

        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    });
