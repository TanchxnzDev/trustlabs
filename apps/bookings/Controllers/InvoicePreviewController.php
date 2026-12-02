<?php

declare(strict_types=1);

namespace Apps\bookings\Controllers;

use Apps\bookings\Documents\InvoicePreview;
use Core\Http\Request;
use Core\Http\Response;
use Core\Template\View;

/**
 * GET/POST api/public/invoice/preview[?slip=1] (old public_invoice_preview, AllowAny).
 * Renders only what it is sent (no database access); "data" is the JSON from the Walk-in page.
 */
final class InvoicePreviewController
{
    public function show(Request $request): Response
    {
        $raw = $request->post['data'] ?? ($request->json()['data'] ?? ($request->query['data'] ?? '{}'));
        $d = is_string($raw) ? json_decode($raw, true) : null;
        $ctx = InvoicePreview::context(is_array($d) ? $d : []);
        $logo = base_path('public/logo-trust-lab.png');
        $ctx['logo'] = is_file($logo) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logo)) : '/logo-trust-lab.png';
        $slip = ($request->query['slip'] ?? null) === '1';
        $response = View::render($slip ? '@bookings/invoice_slip.html.twig' : '@bookings/invoice_a4.html.twig', $ctx);
        $response->setHeader('Content-Type', 'text/html; charset=utf-8');
        return $response;
    }
}
