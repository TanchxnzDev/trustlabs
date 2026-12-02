<?php

declare(strict_types=1);

/*
 * Root URL configuration (Django ROOT_URLCONF). Keep the old public URLs unchanged,
 * especially /verify?id=... which is printed in certificate QR codes.
 *
 * @var Core\Routing\Router $router
 */

use Core\Http\MediaController;

$router->include('', base_path('apps/public_site/urls.php'));
$router->include('', base_path('apps/accounts/urls.php'));
$router->include('api/', base_path('apps/certificates/urls.php'));
$router->include('api/', base_path('apps/bookings/urls.php'));
$router->include('api/', base_path('apps/jobs/urls.php'));
$router->path('booking', [Apps\bookings\Controllers\BookingPageController::class, 'wizard'], 'booking', methods: ['GET']);
$router->path('booking/result', [Apps\bookings\Controllers\BookingPageController::class, 'result'], 'booking-result', methods: ['GET']);
// Back office (old /authenzs/administator/... paths).
$router->path('authenzs/administator/walk-in', [Apps\bookings\Controllers\WalkinPageController::class, 'show'], 'admin-walk-in', methods: ['GET']);
$router->path('authenzs/administator/jobs', [Apps\jobs\Controllers\AdminPageController::class, 'jobs'], 'admin-jobs', methods: ['GET']);
$router->path('authenzs/administator/queue', [Apps\jobs\Controllers\AdminPageController::class, 'queue'], 'admin-queue', methods: ['GET']);
$router->path('authenzs/administator/auth/progress', [Apps\jobs\Controllers\AdminPageController::class, 'progress'], 'admin-progress', methods: ['GET']);
$router->path('authenzs/administator/auth/completed', [Apps\jobs\Controllers\AdminPageController::class, 'completed'], 'admin-completed', methods: ['GET']);
$router->path('authenzs/administator/auth/qr', [Apps\jobs\Controllers\AdminPageController::class, 'qr'], 'admin-qr', methods: ['GET']);
$router->path('authenzs/administator/auth/certificates', [Apps\jobs\Controllers\AdminPageController::class, 'certificates'], 'admin-certificates', methods: ['GET']);
$router->path('authenzs/administator/operations', [Apps\jobs\Controllers\AdminPageController::class, 'operations'], 'admin-operations', methods: ['GET']);
$router->path('authenzs/administator/booking', [Apps\jobs\Controllers\AdminPageController::class, 'bookings'], 'admin-booking', methods: ['GET']);
$router->path('authenzs/administator/dashboard', [Apps\jobs\Controllers\AdminPageController::class, 'dashboard'], 'admin-dashboard', methods: ['GET']);
$router->path('authenzs/administator/analytics', [Apps\jobs\Controllers\AdminPageController::class, 'analytics'], 'admin-analytics', methods: ['GET']);
$router->path('authenzs/administator/reports', [Apps\jobs\Controllers\AdminPageController::class, 'reports'], 'admin-reports', methods: ['GET']);
$router->path('authenzs/administator/customers', [Apps\jobs\Controllers\AdminPageController::class, 'customers'], 'admin-customers', methods: ['GET']);
$router->path('authenzs/administator/membership', [Apps\jobs\Controllers\AdminPageController::class, 'membership'], 'admin-membership', methods: ['GET']);
$router->path('authenzs/administator/contacts', [Apps\jobs\Controllers\AdminPageController::class, 'contacts'], 'admin-contacts', methods: ['GET']);
$router->path('authenzs/administator/settings/users', [Apps\jobs\Controllers\AdminPageController::class, 'users'], 'admin-users', methods: ['GET']);
$router->path('authenzs/administator/settings/pricing', [Apps\jobs\Controllers\AdminPageController::class, 'pricing'], 'admin-pricing', methods: ['GET']);
$router->path('authenzs/administator/settings/promo-codes', [Apps\jobs\Controllers\AdminPageController::class, 'promoCodes'], 'admin-promo-codes', methods: ['GET']);
$router->path('authenzs/administator/settings/system', [Apps\jobs\Controllers\AdminPageController::class, 'system'], 'admin-system', methods: ['GET']);
$router->path('authenzs/administator/settings/checkout', [Apps\jobs\Controllers\AdminPageController::class, 'checkout'], 'admin-checkout', methods: ['GET']);
// /verify?id=... is printed in every certificate QR code: never change this path.
$router->path('verify', [Apps\certificates\Controllers\VerifyController::class, 'page'], 'verify', methods: ['GET']);

$router->path('media/<path:path>', [MediaController::class, 'serve'], 'media', methods: ['GET']);

// Expert portal and TrustLab Cam (old /authenzs/expert/... and /trustlabcam/... pages).
$router->path('authenzs/expert/jobs', [Apps\jobs\Controllers\LabPageController::class, 'expertJobs'], 'expert-jobs', methods: ['GET']);
$router->path('trustlabcam', [Apps\jobs\Controllers\LabPageController::class, 'camLogin'], 'cam-login', methods: ['GET']);
$router->path('trustlabcam/jobs', [Apps\jobs\Controllers\LabPageController::class, 'camJobs'], 'cam-jobs', methods: ['GET']);
$router->path('trustlabcam/jobs/<str:job_id>', [Apps\jobs\Controllers\LabPageController::class, 'camJob'], 'cam-job', methods: ['GET']);

// Member portal (old app/(public)/member/*) and LINE login callback.
$router->path('member', [Apps\customers\Controllers\MemberPageController::class, 'dashboard'], 'member', methods: ['GET']);
$router->path('member/profile', [Apps\customers\Controllers\MemberPageController::class, 'profile'], 'member-profile', methods: ['GET']);
$router->path('member/login', [Apps\customers\Controllers\MemberPageController::class, 'login'], 'member-login', methods: ['GET']);
$router->path('member/register', [Apps\customers\Controllers\MemberPageController::class, 'register'], 'member-register', methods: ['GET']);
$router->path('login/line-callback', [Apps\customers\Controllers\MemberPageController::class, 'lineCallback'], 'line-callback', methods: ['GET']);
$router->path('authenzs/administator', [Apps\customers\Controllers\MemberPageController::class, 'adminHome'], 'admin-home', methods: ['GET']);
