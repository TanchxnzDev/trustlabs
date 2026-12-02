<?php

declare(strict_types=1);

namespace Apps\bookings\Controllers;

use Apps\accounts\Support\Perm;
use Core\Http\Request;
use Core\Http\Response;
use Core\Template\View;

/** Back office: /authenzs/administator/walk-in (counter sale / intake). */
final class WalkinPageController
{
    public function show(Request $request): Response
    {
        return Perm::staffPage($request) ?? View::render('@bookings/admin_walkin.html.twig', ['page_title' => 'Walk-in / New Sale']);
    }
}
