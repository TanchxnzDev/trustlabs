<?php

declare(strict_types=1);

namespace Apps\bookings\Controllers;

use Apps\bookings\Services\BookingFlow;
use Apps\public_site\Controllers\PageController;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;

/** Public /booking wizard and /booking/result (signed receipt link). */
final class BookingPageController
{
    public function wizard(Request $request): Response
    {
        return PageController::render($request, '@bookings/booking.html.twig');
    }

    public function result(Request $request): Response
    {
        $token = $request->query['token'] ?? '';
        $context = ['receipt' => null, 'error' => null];
        try {
            $context['receipt'] = BookingFlow::receipt(is_string($token) ? $token : '');
        } catch (HttpException $e) {
            $context['error'] = $e->getMessage();
        }
        return PageController::render($request, '@bookings/booking_result.html.twig', null, $context);
    }
}
