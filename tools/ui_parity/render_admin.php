<?php
// Offline render of a back-office page for UI tests: an unsaved stand-in user, no session or DB account.
//   php tools/ui_parity/render_admin.php jobs|queue|progress|completed|qr|certificates|operations|booking > page.html
//   php tools/ui_parity/render_admin.php dashboard|analytics|reports|customers|membership|contacts|users|pricing|promos|system
require __DIR__ . '/../../vendor/autoload.php';
\Core\App::boot();
$page = $argv[1] ?? 'jobs';
$paths = ['jobs' => 'jobs', 'queue' => 'queue', 'progress' => 'auth/progress', 'completed' => 'auth/completed', 'qr' => 'auth/qr', 'certificates' => 'auth/certificates', 'operations' => 'operations', 'booking' => 'booking', 'users' => 'settings/users', 'pricing' => 'settings/pricing', 'promos' => 'settings/promo-codes', 'system' => 'settings/system'];
$r = \Core\Http\Request::create('GET', '/authenzs/administator/' . ($paths[$page] ?? $page));
$r->attributes['session'] = \Core\Session\Session::array();
$r->user = new \Apps\accounts\Models\StaffUser(['username' => 'ui-test', 'full_name' => 'Dev Admin', 'role' => 'admin']);
\Core\Template\View::setRequest($r);
$more = ['dashboard', 'analytics', 'reports', 'customers', 'membership', 'contacts', 'users', 'pricing', 'promos', 'system'];
if (in_array($page, $more, true)) {
    echo \Core\Template\View::render('@jobs/admin_spa.html.twig', ['page_title' => 'x', 'root_id' => 'tl-am', 'page' => $page,
        'styles' => ['adminpages.css', 'adminmore.css'], 'script' => 'adminmore.js', 'api_base' => 'http://localhost:8000/api'])->content;
    exit;
}
$spa = ['operations' => ['tl-op', ['operations.css'], 'operations.js'], 'booking' => ['tl-bl', ['adminpages.css', 'bookinglist.css'], 'bookinglist.js']];
if (isset($spa[$page])) {
    [$id, $css, $js] = $spa[$page];
    echo \Core\Template\View::render('@jobs/admin_spa.html.twig', ['page_title' => 'x', 'root_id' => $id, 'styles' => $css, 'script' => $js])->content;
    exit;
}
echo $page === 'certificates'
    ? \Core\Template\View::render('@jobs/admin_certificates.html.twig', ['page_title' => 'Certificate'])->content
    : \Core\Template\View::render('@jobs/admin_page.html.twig', ['page' => $page, 'page_title' => 'x'])->content;
