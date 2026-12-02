<?php

declare(strict_types=1);

namespace Apps\jobs\Controllers;

use Apps\accounts\Support\Perm;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Template\View;

/** TrustLab Cam (old /trustlabcam pages) and the expert portal (old /authenzs/expert/jobs). */
final class LabPageController
{
    /** /trustlabcam: staff login; logged-in staff go straight to the list, as before. */
    public function camLogin(Request $request): Response
    {
        if (Perm::isStaff($request->user)) {
            return new RedirectResponse(url('cam-jobs'));
        }
        return View::render('@jobs/labcam.html.twig', ['page' => 'login', 'page_title' => 'TrustLab Cam']);
    }

    public function camJobs(Request $request): Response
    {
        return $this->camGate($request) ?? View::render('@jobs/labcam.html.twig', ['page' => 'jobs', 'page_title' => 'TrustLab Cam']);
    }

    public function camJob(Request $request, string $jobId): Response
    {
        return $this->camGate($request) ?? View::render('@jobs/labcam.html.twig', ['page' => 'job', 'booking_id' => $jobId, 'page_title' => 'TrustLab Cam']);
    }

    /** Without a staff login the old pages sent the user back to /trustlabcam. */
    private function camGate(Request $request): ?Response
    {
        return Perm::isStaff($request->user) ? null : new RedirectResponse(url('cam-login'));
    }

    public function expertJobs(Request $request): Response
    {
        return Perm::staffPage($request) ?? View::render('@jobs/expert_jobs.html.twig', ['page_title' => 'Expert']);
    }
}
