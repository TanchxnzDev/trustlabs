<?php

declare(strict_types=1);

/**
 * Included under "api/" (same paths the old site used).
 *
 * @var Core\Routing\Router $router
 */

use Apps\certificates\Controllers\CertificateApiController as CertApi;
use Apps\certificates\Controllers\CertificatePdfController;
use Apps\certificates\Controllers\VerifyController;

$router->path('certificates', [CertApi::class, 'create'], 'certificate-create', methods: ['POST']);
$router->path('certificates/<str:pk>/pdf', [CertificatePdfController::class, 'show'], 'certificate-pdf', methods: ['GET']);
$router->path('certificates/<str:pk>/photos', [CertApi::class, 'photos'], 'certificate-photos', methods: ['POST']);
$router->path('certificates/<str:pk>/send-logs', [CertApi::class, 'sendLogs'], 'certificate-send-logs', methods: ['GET']);
$router->path('certificates/<str:pk>/send', [CertApi::class, 'send'], 'certificate-send', methods: ['POST']);
$router->path('certificates/<str:pk>/revoke', [CertApi::class, 'revoke'], 'certificate-revoke', methods: ['POST']);
$router->path('certificates/<str:pk>/expire', [CertApi::class, 'expire'], 'certificate-expire', methods: ['POST']);
$router->path('certificates/<str:pk>', [CertApi::class, 'detail'], 'certificate-detail', methods: ['GET', 'PUT', 'PATCH']);
$router->path('public/verify/<str:pk>', [VerifyController::class, 'api'], 'api-public-verify', methods: ['GET']);
