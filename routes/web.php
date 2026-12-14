<?php

use App\Enums\EditablePage;
use App\Http\Controllers\Account\AccountDetailsShowController;
use App\Http\Controllers\Account\AccountDetailsUpdateController;
use App\Http\Controllers\Account\OrderCancelController;
use App\Http\Controllers\Account\OrderIndexController;
use App\Http\Controllers\Account\OrderShowController;
use App\Http\Controllers\Account\OrderWithdrawalCreateController;
use App\Http\Controllers\Account\OrderWithdrawalStoreController;
use App\Http\Controllers\Admin\Categories\AdminCategoryArchiveController;
use App\Http\Controllers\Admin\Categories\AdminCategoryCreateController;
use App\Http\Controllers\Admin\Categories\AdminCategoryDestroyController;
use App\Http\Controllers\Admin\Categories\AdminCategoryEditController;
use App\Http\Controllers\Admin\Categories\AdminCategoryIndexController;
use App\Http\Controllers\Admin\Categories\AdminCategoryStoreController;
use App\Http\Controllers\Admin\Categories\AdminCategoryUpdateController;
use App\Http\Controllers\Admin\Complaints\AdminComplaintCreateController;
use App\Http\Controllers\Admin\Complaints\AdminComplaintIndexController;
use App\Http\Controllers\Admin\Complaints\AdminComplaintShowController;
use App\Http\Controllers\Admin\Complaints\AdminComplaintStoreController;
use App\Http\Controllers\Admin\Complaints\AdminComplaintUpdateController;
use App\Http\Controllers\Admin\Delivery\AdminPolkurierAvailableCarriersRefreshController;
use App\Http\Controllers\Admin\Delivery\AdminPolkurierDiagnosticsController;
use App\Http\Controllers\Admin\Delivery\AdminPolkurierValuationTestController;
use App\Http\Controllers\Admin\Manufacturers\AdminManufacturerEditController;
use App\Http\Controllers\Admin\Manufacturers\AdminManufacturerIndexController;
use App\Http\Controllers\Admin\Manufacturers\AdminManufacturerUpdateController;
use App\Http\Controllers\Admin\Orders\AdminOrderCancelController;
use App\Http\Controllers\Admin\Orders\AdminOrderIndexController;
use App\Http\Controllers\Admin\Orders\AdminOrderNoteController;
use App\Http\Controllers\Admin\Orders\AdminOrderShipmentController;
use App\Http\Controllers\Admin\Orders\AdminOrderShowController;
use App\Http\Controllers\Admin\Orders\AdminPolkurierPickupTimesController;
use App\Http\Controllers\Admin\Orders\AdminShipmentCancelController;
use App\Http\Controllers\Admin\Orders\AdminShipmentLabelController;
use App\Http\Controllers\Admin\Orders\AdminShipmentProtocolController;
use App\Http\Controllers\Admin\Orders\AdminShipmentStatusRefreshController;
use App\Http\Controllers\Admin\Orders\OrderFulfilmentController;
use App\Http\Controllers\Admin\Pages\AdminPageEditController;
use App\Http\Controllers\Admin\Pages\AdminPageIndexController;
use App\Http\Controllers\Admin\Pages\AdminPageResetController;
use App\Http\Controllers\Admin\Pages\AdminPageUpdateController;
use App\Http\Controllers\Admin\Products\AdminProductActivatePricedVariantsController;
use App\Http\Controllers\Admin\Products\AdminProductCreateController;
use App\Http\Controllers\Admin\Products\AdminProductDefaultImageUpdateController;
use App\Http\Controllers\Admin\Products\AdminProductEditController;
use App\Http\Controllers\Admin\Products\AdminProductImageStoreController;
use App\Http\Controllers\Admin\Products\AdminProductIndexController;
use App\Http\Controllers\Admin\Products\AdminProductPackageDimensionsUpdateController;
use App\Http\Controllers\Admin\Products\AdminProductPricesUpdateController;
use App\Http\Controllers\Admin\Products\AdminProductStockStatusUpdateController;
use App\Http\Controllers\Admin\Products\AdminProductStoreController;
use App\Http\Controllers\Admin\Products\AdminProductUpdateController;
use App\Http\Controllers\Admin\Products\AdminProductVariantPackageDimensionsUpdateController;
use App\Http\Controllers\Admin\Products\AdminProductVariantPricesUpdateController;
use App\Http\Controllers\Admin\Products\AdminProductVariantStockStatusUpdateController;
use App\Http\Controllers\Admin\Rental\AdminRentalItemCreateController;
use App\Http\Controllers\Admin\Rental\AdminRentalItemDestroyController;
use App\Http\Controllers\Admin\Rental\AdminRentalItemEditController;
use App\Http\Controllers\Admin\Rental\AdminRentalItemIndexController;
use App\Http\Controllers\Admin\Rental\AdminRentalItemStoreController;
use App\Http\Controllers\Admin\Rental\AdminRentalItemUpdateController;
use App\Http\Controllers\Admin\Shop\AdminShopReadinessController;
use App\Http\Controllers\Admin\Withdrawals\AdminWithdrawalIndexController;
use App\Http\Controllers\Admin\Withdrawals\AdminWithdrawalItemInspectionUpdateController;
use App\Http\Controllers\Admin\Withdrawals\AdminWithdrawalItemPhotoShowController;
use App\Http\Controllers\Admin\Withdrawals\AdminWithdrawalShowController;
use App\Http\Controllers\BrandIndexController;
use App\Http\Controllers\BrandShowController;
use App\Http\Controllers\CartItemDestroyController;
use App\Http\Controllers\CartItemStoreController;
use App\Http\Controllers\CartItemUpdateController;
use App\Http\Controllers\CartShowController;
use App\Http\Controllers\CartSummaryController;
use App\Http\Controllers\CategoryIndexController;
use App\Http\Controllers\CategoryProductIndexController;
use App\Http\Controllers\Checkout\CheckoutShippingQuoteController;
use App\Http\Controllers\Checkout\InPostParcelLockerSearchController;
use App\Http\Controllers\Checkout\PolkurierMapTokenController;
use App\Http\Controllers\CheckoutPlaceOrderController;
use App\Http\Controllers\CheckoutShowController;
use App\Http\Controllers\ContactMessageStoreController;
use App\Http\Controllers\EditablePageShowController;
use App\Http\Controllers\GuestOrderCancelController;
use App\Http\Controllers\GuestOrderShowController;
use App\Http\Controllers\GuestOrderTrackLookupController;
use App\Http\Controllers\GuestOrderTrackShowController;
use App\Http\Controllers\GuestOrderWithdrawalCreateController;
use App\Http\Controllers\GuestOrderWithdrawalStoreController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HumanChallengeController;
use App\Http\Controllers\LegacyProductPlaceholderController;
use App\Http\Controllers\Payments\PaymentRetryController;
use App\Http\Controllers\Payments\PaymentReturnController;
use App\Http\Controllers\Payments\PaynowNotificationController;
use App\Http\Controllers\ProductShowController;
use App\Http\Controllers\RentalController;
use App\Http\Controllers\RentalEnquiryStoreController;
use App\Http\Controllers\RentalItemShowController;
use App\Http\Controllers\RobotsTxtController;
use App\Http\Controllers\SitemapController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/human-check', [HumanChallengeController::class, 'show'])
    ->name('traffic.challenge');
Route::post('/human-check', [HumanChallengeController::class, 'verify'])
    ->name('traffic.challenge.verify');

Route::get('/', HomeController::class)->name('home');

Route::get('/categories', CategoryIndexController::class)
    ->name('categories.index');

Route::get('/marki', BrandIndexController::class)
    ->name('brands.index');
Route::get('/marki/{brand}', BrandShowController::class)
    ->where('brand', '[a-z0-9-]{1,100}')
    ->name('brands.show');
Route::get('/categories/{category:slug}', CategoryProductIndexController::class)
    ->name('categories.show');

$legacyProductPlaceholders = config('legacy-product-placeholders', []);
$legacyProductPlaceholderSlugs = array_keys($legacyProductPlaceholders);

foreach ($legacyProductPlaceholders as $slug => $placeholder) {
    foreach (($placeholder['source_paths'] ?? []) as $sourcePath) {
        Route::permanentRedirect($sourcePath, '/products/'.$slug);
    }
}

if ($legacyProductPlaceholderSlugs !== []) {
    Route::get('/products/{slug}', LegacyProductPlaceholderController::class)
        ->whereIn('slug', $legacyProductPlaceholderSlugs)
        ->name('legacy-products.placeholder');
}

Route::get('/products/{product:slug}', ProductShowController::class)
    ->name('products.show');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', RobotsTxtController::class)->name('robots');

Route::get('/cart', CartShowController::class)->name('cart.show');
Route::post('/cart/items', CartItemStoreController::class)->name('cart.items.store');
Route::patch('/cart/items/{cartItem}', CartItemUpdateController::class)->name('cart.items.update');
Route::delete('/cart/items/{cartItem}', CartItemDestroyController::class)->name('cart.items.destroy');
Route::get('/cart/summary', CartSummaryController::class)->name('cart.summary');

Route::get('/checkout', CheckoutShowController::class)->name('checkout.show');
Route::post('/checkout', CheckoutPlaceOrderController::class)->name('checkout.place');
Route::get('/checkout/success', PaymentReturnController::class)
    ->name('checkout.success');
Route::post('/orders/{order}/payment/retry', PaymentRetryController::class)
    ->middleware('throttle:10,1')
    ->name('payments.retry');
Route::get('/checkout/inpost-parcel-lockers', InPostParcelLockerSearchController::class)
    ->name('checkout.inpost-parcel-lockers');
Route::get('/checkout/polkurier-map-token', PolkurierMapTokenController::class)
    ->middleware('throttle:30,1')
    ->name('checkout.polkurier-map-token');
Route::post('/checkout/shipping-quote', CheckoutShippingQuoteController::class)
    ->name('checkout.shipping-quote');

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/orders', AdminOrderIndexController::class)
            ->name('orders.index');

        Route::get('/orders/{order}', AdminOrderShowController::class)
            ->name('orders.show');

        Route::get('/orders/{order}/polkurier-pickup-times', AdminPolkurierPickupTimesController::class)
            ->name('orders.polkurier-pickup-times');

        Route::patch('/orders/{order}/fulfilment/{action}', OrderFulfilmentController::class)
            ->name('orders.fulfilment.update');

        Route::patch('/orders/{order}/notes', AdminOrderNoteController::class)
            ->name('orders.notes.update');

        Route::patch('/orders/{order}/cancel', AdminOrderCancelController::class)
            ->name('orders.cancel');

        Route::get('/orders/{orderId}/withdrawal', OrderWithdrawalCreateController::class)
            ->name('orders.withdrawals.create');

        Route::post('/orders/{orderId}/withdrawal', OrderWithdrawalStoreController::class)
            ->name('orders.withdrawals.store');

        Route::post('/orders/{order}/shipments', AdminOrderShipmentController::class)
            ->name('orders.shipments.store');

        Route::get('/shipments/{shipment}/label', AdminShipmentLabelController::class)
            ->name('shipments.label');

        Route::get('/shipments/{shipment}/protocol', AdminShipmentProtocolController::class)
            ->name('shipments.protocol');

        Route::patch('/shipments/{shipment}/status', AdminShipmentStatusRefreshController::class)
            ->name('shipments.status.refresh');

        Route::patch('/shipments/{shipment}/cancel', AdminShipmentCancelController::class)
            ->name('shipments.cancel');

        Route::get('/products', AdminProductIndexController::class)
            ->name('products.index');

        Route::get('/products/create', AdminProductCreateController::class)
            ->name('products.create');

        Route::post('/products', AdminProductStoreController::class)
            ->name('products.store');

        Route::get('/products/{product}/edit', AdminProductEditController::class)
            ->name('products.edit');

        Route::patch('/products/{product}', AdminProductUpdateController::class)
            ->name('products.update');

        Route::post('/products/{product}/images', AdminProductImageStoreController::class)
            ->name('products.images.store');

        Route::patch('/products/{product}/default-image', AdminProductDefaultImageUpdateController::class)
            ->name('products.default-image.update');

        Route::patch('/products/{product}/prices', AdminProductPricesUpdateController::class)
            ->name('products.prices.update');

        Route::patch('/products/{product}/variants/prices', AdminProductVariantPricesUpdateController::class)
            ->name('products.variants.prices.update');

        Route::patch('/products/{product}/variants/activate-priced', AdminProductActivatePricedVariantsController::class)
            ->name('products.variants.activate-priced');

        Route::patch('/products/{product}/stock-status', AdminProductStockStatusUpdateController::class)
            ->name('products.stock-status.update');

        Route::patch('/products/{product}/variants/stock-status', AdminProductVariantStockStatusUpdateController::class)
            ->name('products.variants.stock-status.update');

        Route::patch('/products/{product}/package-dimensions', AdminProductPackageDimensionsUpdateController::class)
            ->name('products.package-dimensions.update');

        Route::patch('/products/{product}/variants/package-dimensions', AdminProductVariantPackageDimensionsUpdateController::class)
            ->name('products.variants.package-dimensions.update');

        Route::get('/categories', AdminCategoryIndexController::class)
            ->name('categories.index');

        Route::get('/categories/create', AdminCategoryCreateController::class)
            ->name('categories.create');

        Route::post('/categories', AdminCategoryStoreController::class)
            ->name('categories.store');

        Route::get('/categories/{category}/edit', AdminCategoryEditController::class)
            ->name('categories.edit');

        Route::patch('/categories/{category}', AdminCategoryUpdateController::class)
            ->name('categories.update');

        Route::patch('/categories/{category}/archive', AdminCategoryArchiveController::class)
            ->name('categories.archive');

        Route::delete('/categories/{category}', AdminCategoryDestroyController::class)
            ->name('categories.destroy');

        Route::get('/pages', AdminPageIndexController::class)
            ->name('pages.index');

        Route::get('/pages/{editablePage}/edit', AdminPageEditController::class)
            ->name('pages.edit');

        Route::patch('/pages/{editablePage}', AdminPageUpdateController::class)
            ->name('pages.update');

        Route::delete('/pages/{editablePage}', AdminPageResetController::class)
            ->name('pages.reset');

        Route::get('/manufacturers', AdminManufacturerIndexController::class)
            ->name('manufacturers.index');

        Route::get('/manufacturers/{attributeValue}/edit', AdminManufacturerEditController::class)
            ->name('manufacturers.edit');

        Route::patch('/manufacturers/{attributeValue}', AdminManufacturerUpdateController::class)
            ->name('manufacturers.update');

        Route::get('/rental', AdminRentalItemIndexController::class)
            ->name('rental.index');

        Route::get('/rental/create', AdminRentalItemCreateController::class)
            ->name('rental.create');

        Route::post('/rental', AdminRentalItemStoreController::class)
            ->name('rental.store');

        Route::get('/rental/{rentalItem}/edit', AdminRentalItemEditController::class)
            ->name('rental.edit');

        Route::patch('/rental/{rentalItem}', AdminRentalItemUpdateController::class)
            ->name('rental.update');

        Route::delete('/rental/{rentalItem}', AdminRentalItemDestroyController::class)
            ->name('rental.destroy');

        Route::get('/polkurier', AdminPolkurierDiagnosticsController::class)
            ->name('polkurier.index');

        Route::post('/polkurier/available-carriers/refresh', AdminPolkurierAvailableCarriersRefreshController::class)
            ->name('polkurier.available-carriers.refresh');

        Route::post('/polkurier/valuation-test', AdminPolkurierValuationTestController::class)
            ->name('polkurier.valuation-test');

        Route::get(
            '/production-readiness',
            AdminShopReadinessController::class
        )->name('shop.readiness');

        Route::patch(
            '/production-readiness',
            [AdminShopReadinessController::class, 'update']
        )->name('shop.readiness.update');

        Route::get('/withdrawals', AdminWithdrawalIndexController::class)
            ->name('withdrawals.index');

        Route::get('/withdrawals/{withdrawalRequest}', AdminWithdrawalShowController::class)
            ->name('withdrawals.show');

        Route::patch(
            '/withdrawals/{withdrawalRequest}/items/{item}/inspection',
            AdminWithdrawalItemInspectionUpdateController::class
        )->scopeBindings()->name('withdrawals.items.inspection.update');

        Route::get('/withdrawal-photos/{photo}', AdminWithdrawalItemPhotoShowController::class)
            ->name('withdrawals.photos.show');

        Route::get('/complaints', AdminComplaintIndexController::class)
            ->name('complaints.index');

        Route::get('/complaints/create', AdminComplaintCreateController::class)
            ->name('complaints.create');

        Route::post('/complaints', AdminComplaintStoreController::class)
            ->name('complaints.store');

        Route::get('/complaints/{complaint}', AdminComplaintShowController::class)
            ->name('complaints.show');

        Route::patch('/complaints/{complaint}', AdminComplaintUpdateController::class)
            ->name('complaints.update');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('account')->name('account.')->group(function () {
        Route::get('/details', AccountDetailsShowController::class)
            ->name('details.show');

        Route::patch('/details', AccountDetailsUpdateController::class)
            ->name('details.update');

        Route::get('/orders', OrderIndexController::class)->name('orders.index');

        Route::get('/orders/{orderId}', OrderShowController::class)
            ->name('orders.show');

        Route::post('/orders/{orderId}/cancel', OrderCancelController::class)
            ->name('orders.cancel');

        Route::get('/orders/{orderId}/withdrawal', OrderWithdrawalCreateController::class)
            ->name('orders.withdrawals.create');

        Route::post('/orders/{orderId}/withdrawal', OrderWithdrawalStoreController::class)
            ->name('orders.withdrawals.store');
    });
});

Route::prefix('guest/orders')->name('guest.orders.')->group(function () {
    Route::get('/track', GuestOrderTrackShowController::class)
        ->name('track.show');

    Route::post('/track', GuestOrderTrackLookupController::class)
        ->name('track.lookup');

    Route::get('/status/{order}', GuestOrderShowController::class)
        ->name('show');

    Route::post('/status/{order}/cancel', GuestOrderCancelController::class)
        ->name('cancel');

    Route::get('/status/{order}/withdrawal', GuestOrderWithdrawalCreateController::class)
        ->name('withdrawals.create');

    Route::post('/status/{order}/withdrawal', GuestOrderWithdrawalStoreController::class)
        ->name('withdrawals.store');
});

Route::post('/payments/paynow/notifications', PaynowNotificationController::class)
    ->withoutMiddleware([
        PreventRequestForgery::class,
    ])
    ->name('payments.paynow.notifications');

Route::redirect('/content/7-regulamin', '/terms-and-conditions', 301);
Route::redirect('/content/19-reklamacje-i-zwroty', '/returns-and-withdrawal', 301);
Route::redirect('/content/9-warunki-dostawy', '/delivery-and-payments', 301);
Route::redirect('/content/16-polityka-prywatnosci', '/privacy-policy', 301);
Route::redirect('/content/8-refundacja-nfz', '/refundacje-nfz', 301);
Route::redirect('/content/15-kontakt', '/contact', 301);
// The contact page carries the seller identity that the legacy "O nas" page described.
Route::redirect('/content/6-o-nas', '/contact', 301);
Route::redirect('/content/17-wkladki-ortopedyczne-indywidualne', '/wkladki-ortopedyczne-na-wymiar', 301);
Route::redirect('/content/11-wypozyczalnia-sprzetu-medycznego', '/wypozyczalnia-sprzetu-medycznego', 301);

Route::get('/wypozyczalnia-sprzetu-medycznego', RentalController::class)
    ->name('rental.index');
Route::post('/contact', ContactMessageStoreController::class)
    ->middleware('throttle:5,10')
    ->name('contact.message');
Route::post('/wypozyczalnia-sprzetu-medycznego/zapytanie', RentalEnquiryStoreController::class)
    ->middleware('throttle:5,10')
    ->name('rental.enquiry');
Route::get('/wypozyczalnia-sprzetu-medycznego/{rentalItem:slug}', RentalItemShowController::class)
    ->name('rental.items.show');

Route::view('/terms-and-conditions', 'pages.legal.terms-and-conditions', ['title' => 'Regulamin sklepu'])
    ->name('legal.terms');

Route::view('/privacy-policy', 'pages.legal.privacy-policy', ['title' => 'Polityka prywatności'])
    ->name('legal.privacy');

// Texts of these pages are edited in the admin "Edytor stron".
Route::get('/returns-and-withdrawal', EditablePageShowController::class)
    ->defaults('editablePage', EditablePage::RETURNS_AND_WITHDRAWAL->value)
    ->name('legal.returns');

Route::get('/complaints-and-warranty', EditablePageShowController::class)
    ->defaults('editablePage', EditablePage::COMPLAINTS_AND_WARRANTY->value)
    ->name('legal.complaints');

Route::get('/delivery-and-payments', EditablePageShowController::class)
    ->defaults('editablePage', EditablePage::DELIVERY_AND_PAYMENTS->value)
    ->name('legal.delivery-payments');

Route::get('/refundacje-nfz', EditablePageShowController::class)
    ->defaults('editablePage', EditablePage::NFZ->value)
    ->name('legal.nfz');

Route::get('/wkladki-ortopedyczne-na-wymiar', EditablePageShowController::class)
    ->defaults('editablePage', EditablePage::INSOLES->value)
    ->name('services.insoles');

Route::get('/contact', EditablePageShowController::class)
    ->defaults('editablePage', EditablePage::CONTACT->value)
    ->name('legal.contact');

Route::view('/cookie-policy', 'pages.legal.cookie-policy', ['title' => 'Polityka cookies'])
    ->name('legal.cookie-policy');

Route::view('/withdraw-from-contract', 'pages.withdrawals.start', ['title' => 'Odstąpienie od umowy'])
    ->name('withdrawals.start');

require __DIR__.'/settings.php';

if (! Route::has('admin.categories.index')) {
    Route::middleware(['auth', 'admin'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function (): void {
            Route::get('/categories', AdminCategoryIndexController::class)
                ->name('categories.index');

            Route::get('/categories/create', AdminCategoryCreateController::class)
                ->name('categories.create');

            Route::post('/categories', AdminCategoryStoreController::class)
                ->name('categories.store');

            Route::get('/categories/{category}/edit', AdminCategoryEditController::class)
                ->name('categories.edit');

            Route::patch('/categories/{category}', AdminCategoryUpdateController::class)
                ->name('categories.update');

            Route::patch('/categories/{category}/archive', AdminCategoryArchiveController::class)
                ->name('categories.archive');

            Route::delete('/categories/{category}', AdminCategoryDestroyController::class)
                ->name('categories.destroy');
        });
}

if (! Route::has('admin.shop.readiness.update')) {
    Route::patch(
        '/admin/production-readiness',
        [AdminShopReadinessController::class, 'update']
    )
        ->middleware(['auth', 'admin'])
        ->name('admin.shop.readiness.update');
}
