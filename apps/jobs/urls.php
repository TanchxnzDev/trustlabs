<?php

declare(strict_types=1);

/**
 * Job API, included under "api/" with the old paths.
 *
 * @var Core\Routing\Router $router
 */

use Apps\jobs\Controllers\JobApiController as C;

$router->path('jobs', [C::class, 'index'], 'jobs', methods: ['GET', 'POST']);
$router->path('jobs/<str:pk>/photos-export', [C::class, 'exportPhotos'], 'job-photos-export', methods: ['GET']);
$router->path('jobs/<str:pk>', [C::class, 'update'], 'job-update', methods: ['PUT', 'POST']);
$router->path('jobs/<str:pk>/photos', [C::class, 'photos'], 'job-photos', methods: ['GET', 'POST']);
