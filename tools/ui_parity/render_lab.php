<?php
// Offline render of the expert / TrustLab Cam pages for UI tests (unsaved stand-in user, no session).
//   php tools/ui_parity/render_lab.php expert|cam-jobs|cam-job > page.html
require __DIR__ . '/../../vendor/autoload.php';
\Core\App::boot();
$page = $argv[1] ?? 'expert';
$path = ['expert' => '/authenzs/expert/jobs', 'cam-jobs' => '/trustlabcam/jobs', 'cam-job' => '/trustlabcam/jobs/BK-261201-012'][$page];
$r = \Core\Http\Request::create('GET', $path);
$r->attributes['session'] = \Core\Session\Session::array();
$r->user = new \Apps\accounts\Models\StaffUser(['username' => 'ui-test', 'full_name' => 'Dev Admin', 'role' => 'admin']);
\Core\Template\View::setRequest($r);
echo (match ($page) {
    'expert' => \Core\Template\View::render('@jobs/expert_jobs.html.twig', ['page_title' => 'Expert']),
    'cam-jobs' => \Core\Template\View::render('@jobs/labcam.html.twig', ['page' => 'jobs', 'page_title' => 'TrustLab Cam']),
    'cam-job' => \Core\Template\View::render('@jobs/labcam.html.twig', ['page' => 'job', 'booking_id' => 'BK-261201-012', 'page_title' => 'TrustLab Cam']),
})->content;
