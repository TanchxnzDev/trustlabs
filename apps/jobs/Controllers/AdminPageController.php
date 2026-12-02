<?php

declare(strict_types=1);

namespace Apps\jobs\Controllers;

use Apps\accounts\Support\Perm;
use Core\Http\Request;
use Core\Http\Response;
use Core\Template\View;

/**
 * Back-office pages of the inspection flow (old app/authenzs/administator/...). The pages are
 * drawn by static/js/adminjobs.js and certificates.js from the same JSON API the old pages used.
 */
final class AdminPageController
{
    private const PAGES = [
        'jobs' => 'Job List',
        'queue' => 'Queue Management',
        'progress' => 'In Progress',
        'completed' => 'Completed',
        'qr' => 'QR Verification',
    ];

    public function page(Request $request, string $page): Response
    {
        return Perm::staffPage($request)
            ?? View::render('@jobs/admin_page.html.twig', ['page' => $page, 'page_title' => self::PAGES[$page]]);
    }

    public function jobs(Request $r): Response { return $this->page($r, 'jobs'); }
    public function queue(Request $r): Response { return $this->page($r, 'queue'); }
    public function progress(Request $r): Response { return $this->page($r, 'progress'); }
    public function completed(Request $r): Response { return $this->page($r, 'completed'); }
    public function qr(Request $r): Response { return $this->page($r, 'qr'); }

    public function certificates(Request $request): Response
    {
        return Perm::staffPage($request)
            ?? View::render('@jobs/admin_certificates.html.twig', ['page_title' => 'Certificate']);
    }
    /** Operations & Delivery (old operations/page.tsx). */
    public function operations(Request $request): Response
    {
        return Perm::staffPage($request) ?? View::render('@jobs/admin_spa.html.twig', [
            'page_title' => 'Operations & Delivery', 'root_id' => 'tl-op', 'styles' => ['operations.css'], 'script' => 'operations.js',
        ]);
    }

    /** Booking List (old booking/page.tsx). */
    public function bookings(Request $request): Response
    {
        return Perm::staffPage($request) ?? View::render('@jobs/admin_spa.html.twig', [
            'page_title' => 'Booking', 'root_id' => 'tl-bl', 'styles' => ['adminpages.css', 'bookinglist.css'], 'script' => 'bookinglist.js',
        ]);
    }

    /**
     * Phase 9 pages (old dashboard, analytics, reports, customers, membership, contacts and
     * settings/*), all drawn by static/js/adminmore.js.
     */
    private function more(Request $request, string $page, string $title, array $extra = []): Response
    {
        return Perm::staffPage($request) ?? View::render('@jobs/admin_spa.html.twig', [
            'page_title' => $title, 'root_id' => 'tl-am', 'page' => $page,
            'styles' => ['adminpages.css', 'adminmore.css'], 'script' => 'adminmore.js',
        ] + $extra);
    }

    public function dashboard(Request $r): Response { return $this->more($r, 'dashboard', 'Dashboard'); }
    public function analytics(Request $r): Response { return $this->more($r, 'analytics', 'Analytics'); }
    public function reports(Request $r): Response { return $this->more($r, 'reports', 'Reports'); }
    public function customers(Request $r): Response { return $this->more($r, 'customers', 'Customers'); }
    public function membership(Request $r): Response { return $this->more($r, 'membership', 'Membership'); }
    public function contacts(Request $r): Response { return $this->more($r, 'contacts', 'Partners & Contacts'); }
    public function users(Request $r): Response { return $this->more($r, 'users', 'Users'); }
    public function pricing(Request $r): Response { return $this->more($r, 'pricing', 'Services & Pricing'); }
    public function promoCodes(Request $r): Response { return $this->more($r, 'promos', 'Promo Codes'); }
    public function system(Request $r): Response
    {
        return $this->more($r, 'system', 'System Settings', ['api_base' => (string) settings('API_BASE_URL')]);
    }

    /** Old settings/checkout page only redirected to settings/pricing. */
    public function checkout(Request $r): Response
    {
        return Perm::staffPage($r) ?? new \Core\Http\RedirectResponse('/authenzs/administator/settings/pricing');
    }
}
