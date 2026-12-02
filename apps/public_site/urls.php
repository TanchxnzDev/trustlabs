<?php

declare(strict_types=1);

/**
 * Public website. Paths are exactly the old site's paths.
 *
 * @var Core\Routing\Router $router
 */

use Apps\public_site\Controllers\InquiryController;
use Apps\public_site\Controllers\PageController;

$router->path('', [PageController::class, 'home'], 'home', methods: ['GET']);
$router->path('about', [PageController::class, 'about'], 'about', methods: ['GET']);
$router->path('services', [PageController::class, 'services'], 'services', methods: ['GET']);
$router->path('authentication-process', [PageController::class, 'authenticationProcess'], 'authentication-process', methods: ['GET']);
$router->path('sitemap.xml', [PageController::class, 'sitemap'], 'sitemap', methods: ['GET']);
$router->path('faq', [PageController::class, 'faq'], 'faq', methods: ['GET']);
$router->path('terms', [PageController::class, 'terms'], 'terms', methods: ['GET']);
$router->path('privacy-policy', [PageController::class, 'privacyPolicy'], 'privacy-policy', methods: ['GET']);
$router->path('contact', [InquiryController::class, 'contactPage'], 'contact', methods: ['GET']);
$router->path('partner', [InquiryController::class, 'partnerPage'], 'partner', methods: ['GET']);

// Form endpoints (same paths as the old Django API).
$router->path('api/public/contacts', [InquiryController::class, 'submitContact'], 'api-public-contacts', methods: ['POST']);
$router->path('api/public/partners', [InquiryController::class, 'submitPartner'], 'api-public-partners', methods: ['POST']);
