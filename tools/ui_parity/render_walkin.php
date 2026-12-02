<?php
// Offline render of the Walk-in page for UI tests: an unsaved stand-in user, no session or DB account.
require __DIR__ . '/../../vendor/autoload.php';
\Core\App::boot();
$r = \Core\Http\Request::create('GET', '/authenzs/administator/walk-in');
$r->attributes['session'] = \Core\Session\Session::array();
$r->user = new \Apps\accounts\Models\StaffUser(['username' => 'ui-test', 'full_name' => 'Dev Admin', 'role' => 'admin']);
\Core\Template\View::setRequest($r);
echo \Core\Template\View::render('@bookings/admin_walkin.html.twig', ['page_title' => 'Walk-in / New Sale'])->content;
