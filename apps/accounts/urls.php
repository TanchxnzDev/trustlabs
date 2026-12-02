<?php

declare(strict_types=1);

/** @var Core\Routing\Router $router */

use Apps\accounts\Controllers\AuthController;

// Temporary staff login (phase 1); the real /login page is ported with the back office.
$router->path('login', [AuthController::class, 'login'], 'login', methods: ['GET', 'POST']);
$router->path('logout', [AuthController::class, 'logout'], 'logout', methods: ['POST']);
// Old API paths (under /api/).
$router->path('api/auth/login', [Apps\accounts\Controllers\AuthApiController::class, 'login'], 'api-auth-login', methods: ['POST']);
$router->path('api/users', [Apps\accounts\Controllers\AuthApiController::class, 'users'], 'api-users', methods: ['GET', 'POST']);
$router->path('api/users/<int:pk>', [Apps\accounts\Controllers\AuthApiController::class, 'user'], 'api-user', methods: ['GET', 'PUT', 'DELETE']);
$router->path('api/auth/customer/register', [Apps\customers\Controllers\MemberApiController::class, 'register'], 'api-customer-register', methods: ['POST']);
$router->path('api/auth/line-login', [Apps\accounts\Controllers\AuthApiController::class, 'lineLogin'], 'api-line-login', methods: ['GET', 'POST']);
$router->path('api/auth/line/callback', [Apps\accounts\Controllers\AuthApiController::class, 'lineLogin'], 'api-line-callback', methods: ['GET', 'POST']);
// Called by LINE's servers (no CSRF token); it only logs ids and answers ok.
$router->path('api/notifications/line/webhook', [Apps\accounts\Controllers\AuthApiController::class, 'lineWebhook'], 'api-line-webhook', methods: ['GET', 'POST'], middleware: ['csrf_exempt']);
$router->path('api/customer/dashboard', [Apps\customers\Controllers\MemberApiController::class, 'dashboard'], 'api-customer-dashboard', methods: ['GET']);
$router->path('api/customer/profile', [Apps\customers\Controllers\MemberApiController::class, 'profile'], 'api-customer-profile', methods: ['PUT']);
$router->path('api/public/customer-lookup', [Apps\customers\Controllers\MemberApiController::class, 'lookup'], 'api-customer-lookup', methods: ['GET']);
$router->path('api/members', [Apps\customers\Controllers\MemberApiController::class, 'members'], 'api-members', methods: ['GET']);
