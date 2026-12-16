<?php

use App\Http\Controllers\Admin\Auth\AdminAuthenticatedSessionController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EnquiryController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SpecificationController;
use App\Http\Controllers\Admin\SpecificationGroupController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\PopupController;
use App\Http\Controllers\Admin\PopupLeadController;
use App\Http\Controllers\Admin\BrandImportController;
use App\Http\Controllers\Admin\FaqImportController;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
| Full replacement for the Phase 7 admin.php — adds CSV Import (Phase 8).
| Everything from earlier phases is unchanged.
*/

Route::prefix('admin')->name('admin.')->group(function () {

    Route::middleware('guest')->group(function () {
        Route::get('login', [AdminAuthenticatedSessionController::class, 'create'])
            ->name('login');

        Route::post('login', [AdminAuthenticatedSessionController::class, 'store'])
            ->middleware('throttle:5,1');
    });

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::post('logout', [AdminAuthenticatedSessionController::class, 'destroy'])
            ->name('logout');

        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('dashboard', [DashboardController::class, 'index']);

        Route::resource('categories', CategoryController::class)->except('show');
        Route::resource('brands', BrandController::class)->except('show');
        Route::get('brands/import', [BrandImportController::class, 'create'])->name('brands.import.create');
        Route::get('brands/import/sample', [BrandImportController::class, 'sample'])->name('brands.import.sample');
        Route::post('brands/import/preview', [BrandImportController::class, 'preview'])->name('brands.import.preview');
        Route::post('brands/import/run', [BrandImportController::class, 'run'])->name('brands.import.run');
        Route::get('brands/export', [BrandImportController::class, 'export'])->name('brands.export');
        Route::post('brands/bulk', [BrandController::class, 'bulk'])->name('brands.bulk');

        Route::get('specifications', [SpecificationGroupController::class, 'index'])->name('specifications.index');
        Route::post('specification-groups', [SpecificationGroupController::class, 'store'])->name('specification-groups.store');
        Route::put('specification-groups/{specificationGroup}', [SpecificationGroupController::class, 'update'])->name('specification-groups.update');
        Route::delete('specification-groups/{specificationGroup}', [SpecificationGroupController::class, 'destroy'])->name('specification-groups.destroy');
        Route::post('specifications', [SpecificationController::class, 'store'])->name('specifications.store');
        Route::put('specifications/{specification}', [SpecificationController::class, 'update'])->name('specifications.update');
        Route::delete('specifications/{specification}', [SpecificationController::class, 'destroy'])->name('specifications.destroy');

        Route::resource('products', ProductController::class)->except('show');
        Route::post('products/bulk', [ProductController::class, 'bulk'])->name('products.bulk');
        Route::get('products-export', [ProductController::class, 'export'])->name('products.export');
        Route::post('products/{product}/duplicate', [ProductController::class, 'duplicate'])->name('products.duplicate');
        Route::delete('products/{product}/images/{image}', [ProductController::class, 'deleteImage'])->name('products.images.destroy');
        Route::post('products/{product}/images/{image}/primary', [ProductController::class, 'setPrimaryImage'])->name('products.images.primary');

        Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
        Route::get('imports/create', [ImportController::class, 'create'])->name('imports.create');
        Route::post('imports/preview', [ImportController::class, 'preview'])->name('imports.preview');
        Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
        Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
        Route::get('imports/{import}/errors', [ImportController::class, 'downloadErrors'])->name('imports.errors');

        Route::get('enquiries', [EnquiryController::class, 'index'])->name('enquiries.index');
        Route::get('enquiries/{enquiry}', [EnquiryController::class, 'show'])->name('enquiries.show');
        Route::put('enquiries/{enquiry}/status', [EnquiryController::class, 'updateStatus'])->name('enquiries.status');

        Route::resource('blog', BlogController::class)->except('show')->parameters(['blog' => 'post']);
        Route::post('blog-categories', [BlogCategoryController::class, 'store'])->name('blog-categories.store');
        Route::delete('blog-categories/{blogCategory}', [BlogCategoryController::class, 'destroy'])->name('blog-categories.destroy');

        Route::resource('pages', PageController::class)->except('show');
        Route::resource('banners', BannerController::class)->except('show');
        Route::resource('faqs', FaqController::class)->except('show');
        Route::get('faqs/import', [FaqImportController::class, 'create'])->name('faqs.import.create');
        Route::get('faqs/import/sample', [FaqImportController::class, 'sample'])->name('faqs.import.sample');
        Route::post('faqs/import/preview', [FaqImportController::class, 'preview'])->name('faqs.import.preview');
        Route::post('faqs/import/run', [FaqImportController::class, 'run'])->name('faqs.import.run');
        Route::get('faqs/export', [FaqImportController::class, 'export'])->name('faqs.export');
        Route::post('faqs/bulk', [FaqController::class, 'bulk'])->name('faqs.bulk');

        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

        Route::middleware('role:super_admin')->group(function () {
            Route::resource('users', UserController::class)->except('show');
        });

        Route::resource('popups', PopupController::class)->except('show');
        Route::patch('popups/{popup}/toggle', [PopupController::class, 'toggle'])->name('popups.toggle');

        Route::get('popup-leads', [PopupLeadController::class, 'index'])->name('popup-leads.index');
        Route::get('popup-leads/export', [PopupLeadController::class, 'export'])->name('popup-leads.export');
        Route::patch('popup-leads/{popupLead}/status', [PopupLeadController::class, 'toggleStatus'])->name('popup-leads.status');
        Route::delete('popup-leads/{popupLead}', [PopupLeadController::class, 'destroy'])->name('popup-leads.destroy');

        // Still open: customers list, users management, 2FA.
    });
});
