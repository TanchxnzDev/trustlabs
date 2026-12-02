<?php

declare(strict_types=1);

/**
 * Booking, checkout and walk-in API, included under "api/" with the old paths.
 *
 * @var Core\Routing\Router $router
 */

use Apps\bookings\Controllers\BookingApiController as C;

$router->path('walk-in', [C::class, 'walkin'], 'walk-in', methods: ['GET', 'POST', 'PUT']);
$router->path('walk-in/qr', [C::class, 'walkinQr'], 'walk-in-qr', methods: ['POST']);
$router->path('booking-receipt', [C::class, 'receipt'], 'booking-receipt', methods: ['GET']);
$router->path('service-packages', [C::class, 'packages'], 'service-packages', methods: ['GET']);
$router->path('checkout/quote', [C::class, 'quote'], 'checkout-quote', methods: ['POST']);
$router->path('bookings/<int:pk>/check-in', [C::class, 'checkIn'], 'booking-check-in', methods: ['POST']);
$router->path('bookings/<int:pk>/payment-review', [C::class, 'paymentReview'], 'booking-payment-review', methods: ['GET', 'POST']);
$router->path('bookings/<int:pk>/counter-payment', [C::class, 'counterPayment'], 'booking-counter-payment', methods: ['POST']);
$router->path('payments/bank-transfer', [C::class, 'bankTransfer'], 'bank-transfer', methods: ['GET']);
$router->path('payments/promptpay/generate', [C::class, 'promptpay'], 'promptpay-generate', methods: ['POST']);
$router->path('bookings', [C::class, 'bookings'], 'bookings', methods: ['GET', 'POST']);
$router->path('bookings/today', [C::class, 'today'], 'bookings-today', methods: ['GET']);
$router->path('bookings/<str:pk>/photos', [C::class, 'photos'], 'booking-photos', methods: ['GET', 'POST', 'DELETE']);
$router->path('bookings/<str:pk>/photos/<int:photo_id>', [C::class, 'deletePhotoRoute'], 'booking-photo-delete', methods: ['DELETE']);
$router->path('bookings/<str:pk>', [C::class, 'detail'], 'booking-detail', methods: ['GET']);
$router->path('customers/search', [C::class, 'customerSearch'], 'customers-search', methods: ['GET']);
$router->path('brands', [Apps\bookings\Controllers\BookingApiController::class, 'brands'], 'brands', methods: ['GET', 'POST']);
$router->path('public/invoice/preview', [Apps\bookings\Controllers\InvoicePreviewController::class, 'show'], 'invoice-preview', methods: ['GET', 'POST']);
$router->path('branches', [C::class, 'branches'], 'branches', methods: ['GET']);
$router->path('public/qrcode', [C::class, 'qrcode'], 'public-qrcode', methods: ['GET']);

// Phase 7: cancellations, refunds, return shipping, credit, checkout settings (old workflows.py paths).
use Apps\bookings\Controllers\OperationsApiController as Ops;

$router->path('operations', [Ops::class, 'feed'], 'operations', methods: ['GET']);
$router->path('settings/checkout', [Ops::class, 'pricingSettings'], 'settings-checkout', methods: ['GET', 'PUT']);
$router->path('cancellations/<int:pk>/review', [Ops::class, 'cancelReview'], 'cancellation-review', methods: ['POST']);
$router->path('bookings/<str:pk>/cancel-review', [Ops::class, 'bookingCancelReview'], 'booking-cancel-review', methods: ['POST']);
$router->path('bookings/<str:pk>/cancel', [Ops::class, 'cancel'], 'booking-cancel', methods: ['PUT', 'POST']);
$router->path('topups/<int:pk>/review', [Ops::class, 'topupReview'], 'topup-review', methods: ['GET', 'POST']);
$router->path('jobs/<str:pk>/label', [Ops::class, 'label'], 'job-label', methods: ['GET']);
$router->path('jobs/<str:pk>/shipping', [Ops::class, 'shipping'], 'job-shipping', methods: ['POST']);
$router->path('members/credit', [Ops::class, 'creditAdjust'], 'members-credit', methods: ['POST']);
$router->path('members/transactions', [Ops::class, 'creditHistory'], 'members-transactions', methods: ['GET']);
$router->path('customer/topup/initiate', [Ops::class, 'topupInitiate'], 'topup-initiate', methods: ['POST']);
$router->path('customer/topup/submit-slip', [Ops::class, 'topupSlip'], 'topup-slip', methods: ['POST']);
$router->path('customer/topup/charge-card', [Ops::class, 'disabledPayment'], 'topup-charge-card', methods: ['POST']);
$router->path('payments/charge', [Ops::class, 'disabledPayment'], 'payments-charge', methods: ['POST']);
// Called by the payment provider (not a browser), so no CSRF token: still a stub that accepts nothing.
$router->path('payments/promptpay/webhook', [Ops::class, 'disabledPayment'], 'payments-webhook', methods: ['POST'], middleware: ['csrf_exempt']);

// Phase 9: master data, promo codes, reports, inquiries (old views.py paths).
$router->path('services', [Apps\catalog\Controllers\CatalogApiController::class, 'services'], 'services-api', methods: ['GET', 'POST']);
$router->path('services/<int:pk>', [Apps\catalog\Controllers\CatalogApiController::class, 'service'], 'service-api', methods: ['GET', 'PUT', 'DELETE']);
$router->path('brands/pricing', [Apps\catalog\Controllers\CatalogApiController::class, 'brandPricing'], 'brand-pricing', methods: ['GET']);
$router->path('brands/<int:pk>', [Apps\catalog\Controllers\CatalogApiController::class, 'deleteBrand'], 'brand-delete', methods: ['DELETE']);
$router->path('membership-pricing', [Apps\catalog\Controllers\CatalogApiController::class, 'membershipPricing'], 'membership-pricing', methods: ['GET']);
$router->path('public/booking-availability', [Apps\catalog\Controllers\CatalogApiController::class, 'availability'], 'booking-availability', methods: ['GET']);
$router->path('promo-codes/validate', [Apps\catalog\Controllers\CatalogApiController::class, 'validatePromo'], 'promo-validate', methods: ['POST']);
$router->path('promo-codes', [Apps\catalog\Controllers\CatalogApiController::class, 'promos'], 'promo-codes', methods: ['GET', 'POST']);
$router->path('promo-codes/<int:pk>', [Apps\catalog\Controllers\CatalogApiController::class, 'promo'], 'promo-code', methods: ['GET', 'PUT', 'DELETE']);
$router->path('notifications/wechat/trigger', [Apps\catalog\Controllers\CatalogApiController::class, 'wechat'], 'wechat-trigger', methods: ['POST']);
$router->path('reports/daily', [Apps\jobs\Controllers\ReportApiController::class, 'daily'], 'reports-daily', methods: ['GET']);
$router->path('reports/daily/pdf', [Apps\jobs\Controllers\ReportApiController::class, 'pdf'], 'reports-daily-pdf', methods: ['GET']);
$router->path('customers', [Apps\customers\Controllers\MemberApiController::class, 'create'], 'customers-create', methods: ['POST']);
$router->path('contacts', [Apps\public_site\Controllers\InquiryAdminController::class, 'contacts'], 'contacts-api', methods: ['GET']);
$router->path('contacts/<int:pk>', [Apps\public_site\Controllers\InquiryAdminController::class, 'contact'], 'contact-api', methods: ['PUT', 'DELETE']);
$router->path('partners', [Apps\public_site\Controllers\InquiryAdminController::class, 'partners'], 'partners-api', methods: ['GET']);
$router->path('partners/<int:pk>', [Apps\public_site\Controllers\InquiryAdminController::class, 'partner'], 'partner-api', methods: ['PUT', 'DELETE']);
