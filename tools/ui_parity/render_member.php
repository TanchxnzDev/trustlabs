<?php
// Offline render of the member dashboard / profile for UI tests (unsaved stand-in customer, no session).
//   php tools/ui_parity/render_member.php dashboard|profile > page.html
require __DIR__ . '/../../vendor/autoload.php';
\Core\App::boot();
$page = $argv[1] ?? 'dashboard';
$r = \Core\Http\Request::create('GET', $page === 'profile' ? '/member/profile' : '/member');
$r->attributes['session'] = \Core\Session\Session::array();
$r->user = new \Apps\accounts\Models\StaffUser(['username' => 'somchai', 'full_name' => 'Somchai Test', 'role' => 'customer']);
\Core\Template\View::setRequest($r);
echo \Apps\public_site\Controllers\PageController::render($r, '@customers/member.html.twig', null, ['page' => $page, 'page_title' => 'Member'])->content;
