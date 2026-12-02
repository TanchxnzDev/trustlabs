<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\BookingPhoto;
use Apps\certificates\Models\Certificate;
use Apps\certificates\Models\CertificateSendLog;
use Apps\certificates\Services\CertificatePresenter;
use Apps\jobs\Models\Job;
use Apps\jobs\Models\WorkflowEvent;
use Apps\notifications\Models\StaffNotification;
use Apps\notifications\Services\Mailer;
use Core\Support\AfterResponse;
use Tests\TestCase;

/**
 * Phase 6: inspection and certificates. The first five tests are ports of the old
 * tests_workflows.py cases; the rest cover the old views (jobs, certificates, Lab Cam, login).
 */
final class InspectionWorkflowTest extends TestCase
{
    use WorkflowHarness;

    private static function photo(): string
    {
        $im = imagecreatetruecolor(8, 8);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 0, 0));
        ob_start();
        imagepng($im);
        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }

    private static function uuid(): string
    {
        $h = bin2hex(random_bytes(16));
        return sprintf('%s-%s-4%s-a%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3), substr($h, 17, 3), substr($h, 20, 12));
    }

    private function finishedJob(array $result = ['status' => 'completed', 'result' => 'authentic', 'tag_code' => 'TAG-001', 'expert_source' => 'Inspector']): Job
    {
        $this->login($this->user);
        [$b] = $this->createBooking(['request_key' => self::uuid()]);
        $j = $this->checkin($b);
        $this->login($this->admin);
        [$s, $r] = $this->call('PUT', "/api/jobs/{$j->pk}", $result);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        return Job::objects()->get(['pk' => $j->pk]);
    }

    // ------------------------------------------------------------------ old tests_workflows.py

    public function testCertificateRequiresResultTagAndPhysicalPackage(): void
    {
        [$b] = $this->createBooking();
        $j = $this->checkin($b);
        $this->login($this->admin);
        $this->assertSame(400, $this->call('POST', '/api/certificates', ['job_id' => $j->pk])[0]);
        $result = ['status' => 'completed', 'result' => 'authentic', 'tag_code' => 'TAG-001', 'expert_source' => 'Inspector'];
        $this->assertSame(200, $this->call('PUT', "/api/jobs/{$j->pk}", $result)[0]);
        $cert = Certificate::objects()->get(['job' => $j]);
        $this->assertSame(15, $cert->validity_days);
        $this->assertEqualsWithDelta(15 * 86400, $cert->expires_at->getTimestamp() - time(), 10);
        $cert->expires_at = now()->modify('-1 second');
        $cert->save();
        $this->login(null);
        $this->assertSame('expired', $this->call('GET', "/api/public/verify/{$cert->cert_code}")[1]['status']);
    }

    public function testPhotoNeverGetsCertificate(): void
    {
        [$b] = $this->createBooking(['service_package' => 'photo_review', 'photos' => [self::photo()]]);
        $j = $this->checkin($b);
        $this->login($this->admin);
        $this->assertSame(200, $this->call('PUT', "/api/jobs/{$j->pk}", ['status' => 'completed', 'result' => 'authentic', 'expert_source' => 'Inspector'])[0]);
        $this->assertSame(400, $this->call('POST', '/api/certificates', ['job_id' => $j->pk])[0]);
        $this->assertFalse(Certificate::objects()->exists());
    }

    public function testPdfCertificateCanRender(): void
    {
        $j = $this->finishedJob(['status' => 'completed', 'result' => 'authentic', 'tag_code' => 'TAG-PDF', 'expert_source' => 'Inspector']);
        $cert = Certificate::objects()->get(['job' => $j]);
        $res = $this->kernel->handle(\Core\Http\Request::create('GET', "/api/certificates/{$cert->cert_code}/pdf"));
        $this->assertSame(200, $res->status);
        $this->assertStringStartsWith('%PDF', $res->content);
    }

    public function testCertificateDatesUseBangkokDay(): void
    {
        [$b] = $this->createBooking();
        $j = $this->checkin($b);
        $created = new \DateTimeImmutable('2026-09-16 18:00:00', new \DateTimeZone('UTC'));
        $cert = Certificate::create(['job' => $j, 'cert_code' => 'TIMEZONE-TEST', 'validity_days' => 15, 'expires_at' => $created->modify('+15 days')]);
        Certificate::objects()->filter(['pk' => $cert->pk])->update(['created_at' => $created]);
        $data = CertificatePresenter::toArray(Certificate::objects()->get(['pk' => $cert->pk]));
        $this->assertSame('2026-09-17', $data['issue_date']);
        $this->assertSame('2026-10-02', $data['expire_date']);
    }

    public function testInspectionCanStartWithoutFinalResult(): void
    {
        [$b] = $this->createBooking();
        $j = $this->checkin($b);
        $this->login(StaffUser::create(['username' => 'expert-test', 'password' => '!', 'role' => 'expert']));
        [$s] = $this->call('PUT', "/api/jobs/{$j->pk}", ['status' => 'in_progress', 'result' => 'pending']);
        $this->assertSame(200, $s);
        $j = Job::objects()->get(['pk' => $j->pk]);
        $this->assertSame('in_progress', $j->status);
        $this->assertNull($j->result);
        $this->assertFalse(Certificate::objects()->exists());
    }

    public function testCertificateSerializerFields(): void
    {
        $j = $this->finishedJob();
        $data = CertificatePresenter::toArray(Certificate::objects()->get(['job' => $j]));
        foreach (['expert_name', 'certificate_id', 'price_snapshot', 'photos', 'all_photos'] as $k) {
            $this->assertArrayHasKey($k, $data);
        }
    }

    // ------------------------------------------------------------------ job_update

    public function testJobUpdateRecordsExpertBookingAndNotifications(): void
    {
        [$b] = $this->createBooking();
        $j = $this->checkin($b);
        $expert = StaffUser::create(['username' => 'expert-2', 'password' => '!', 'role' => 'expert', 'full_name' => 'Khun Expert']);
        $this->login($this->admin);
        [$s, $r] = $this->call('PUT', "/api/jobs/" . \Apps\jobs\Serializers\JobSerializer::jobId($j) . "", ['expert_id' => $expert->pk, 'status' => 'in_progress']);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Khun Expert', $r['expert_source']);
        $this->assertSame('Khun Expert', $r['expert_name']);
        $this->assertSame(1, StaffNotification::objects()->filter(['event_type' => 'job_updated', 'channel' => 'line'])->count());
        // Same stage again: no new notification.
        $this->call('PUT', "/api/jobs/{$j->pk}", ['expert_id' => $expert->pk, 'status' => 'in_progress']);
        $this->assertSame(1, StaffNotification::objects()->filter(['event_type' => 'job_updated', 'channel' => 'line'])->count());

        [$s, $r] = $this->call('PUT', "/api/jobs/{$j->pk}", ['expert_id' => $expert->pk, 'status' => 'completed', 'result' => 'fake']);
        $this->assertSame(200, $s);
        $this->assertSame('unauthentic', Certificate::objects()->get(['job' => $j])->cert_status);
        $this->assertSame('completed', \Apps\bookings\Models\Booking::objects()->get(['pk' => $b->pk])->status);
        $this->assertSame(3, WorkflowEvent::objects()->filter(['job' => $j, 'action' => 'inspection'])->count());

        // Locked once a certificate exists; payment is never changed here.
        $this->assertSame(400, $this->call('PUT', "/api/jobs/{$j->pk}", ['status' => 'completed', 'result' => 'authentic'])[0]);
        $this->assertSame(400, $this->call('PUT', "/api/jobs/{$j->pk}", ['payment_status' => 'paid'])[0]);
        $this->assertSame(400, $this->call('PUT', "/api/jobs/{$j->pk}", ['status' => 'completed', 'result' => ''])[0]);
        $this->assertSame(400, $this->call('PUT', '/api/jobs/999999', ['status' => 'pending'])[0]);
    }

    public function testCompletedInspectionEmailsTheCustomer(): void
    {
        $this->customer->email = 'buyer@example.com';
        $this->customer->save(['email']);
        Mailer::$outbox = [];
        $this->finishedJob();
        $subjects = array_column(Mailer::$outbox, 'subject');
        $this->assertCount(1, array_filter($subjects, fn ($s) => str_starts_with($s, '[TRUST LAB] แจ้งผลการตรวจสอบสินค้า JOB-')));
    }

    // ------------------------------------------------------------------ certificates

    public function testCertificateCodeEditRevokeExpireAndSend(): void
    {
        $j = $this->finishedJob();
        $cert = Certificate::objects()->get(['job' => $j]);
        $this->assertSame('TAG-001', $j->tag_code);
        $other = $this->finishedJob(['status' => 'completed', 'result' => 'authentic', 'tag_code' => 'TAG-002', 'expert_source' => 'X']);
        $otherCode = Certificate::objects()->get(['job' => $other])->cert_code;

        $this->login($this->front);
        $this->assertSame(400, $this->call('PUT', "/api/certificates/{$cert->cert_code}", ['cert_code' => 'A/B'])[0]);
        $this->assertSame(400, $this->call('PUT', "/api/certificates/{$cert->cert_code}", ['cert_code' => $otherCode])[0]);
        $j->tag_code = (string) $cert->cert_code;
        $j->save(['tag_code']);
        [$s, $r] = $this->call('PUT', "/api/certificates/{$cert->cert_code}", ['cert_code' => 'TL-NEW-0001']);
        $this->assertSame(200, $s);
        $this->assertSame('TL-NEW-0001', $r['certificate_id']);
        $this->assertSame('TL-NEW-0001', Job::objects()->get(['pk' => $j->pk])->tag_code);
        $this->assertSame(404, $this->call('GET', '/api/certificates/NOPE-404')[0]);

        // Front desk may send, but not revoke or expire.
        [$s, $log] = $this->call('POST', '/api/certificates/TL-NEW-0001/send', ['method' => 'LINE', 'recipient' => ' U123 ']);
        $this->assertSame(201, $s);
        $this->assertSame(['line', 'U123'], [$log['method'], $log['recipient']]);
        $this->assertSame(403, $this->call('POST', '/api/certificates/TL-NEW-0001/revoke', ['reason' => 'x'])[0]);
        [, $logs] = $this->call('GET', '/api/certificates/TL-NEW-0001/send-logs');
        $this->assertCount(1, $logs);
        $this->assertSame(1, CertificateSendLog::objects()->count());

        $this->login($this->admin);
        [$s, $r] = $this->call('POST', '/api/certificates/TL-NEW-0001/revoke', ['reason' => 'Wrong data']);
        $this->assertSame([200, 'revoked'], [$s, $r['cert_status']]);
        $this->assertSame('Wrong data', $r['revoke_reason']);
        [, $r] = $this->call('POST', "/api/certificates/{$otherCode}/expire", []);
        $this->assertSame('expired', $r['cert_status']);
        $this->assertNotNull($r['expired_at']);
    }

    public function testCertificatePhotoSelection(): void
    {
        $j = $this->finishedJob();
        $cert = Certificate::objects()->get(['job' => $j]);
        $this->login($this->admin);
        [$s] = $this->call('POST', "/api/jobs/{$j->pk}/photos", ['photos' => [self::photo(), 'data:image/png;base64,broken', self::photo()]]);
        $this->assertSame(201, $s);
        [$s, $photos] = $this->call('GET', "/api/jobs/{$j->pk}/photos");
        $this->assertSame(200, $s);
        $this->assertCount(2, $photos);
        $ids = array_column($photos, 'photo_id');
        $this->assertStringStartsWith('http', $photos[0]['photo_url']);

        $this->assertSame(400, $this->call('POST', "/api/certificates/{$cert->cert_code}/photos", ['photo_ids' => ['x']])[0]);
        [$s, $r] = $this->call('POST', "/api/certificates/{$cert->cert_code}/photos", ['photo_ids' => [(string) $ids[1], $ids[0]]]);
        $this->assertSame(200, $s);
        $this->assertSame([$ids[1], $ids[0]], Certificate::objects()->get(['pk' => $cert->pk])->selected_photos);
        $this->assertSame([1, 1], array_column($r['all_photos'], 'selected_for_cert'));
        $this->assertSame(0, $r['all_photos'][1]['display_order']);
        // Front desk cannot choose certificate photos (inspectors only).
        $this->login($this->front);
        $this->assertSame(403, $this->call('POST', "/api/certificates/{$cert->cert_code}/photos", ['photo_ids' => []])[0]);
    }

    public function testPhotoExportZip(): void
    {
        [$b] = $this->createBooking();
        $j = $this->checkin($b);
        $this->login($this->front);
        $this->call('POST', "/api/bookings/{$b->pk}/photos", ['photos' => [self::photo()]]);
        $this->session = \Core\Session\Session::array();
        $boot = \Core\Http\Request::create('GET', '/');
        $boot->attributes['session'] = $this->session;
        \Core\Auth\Auth::login($boot, $this->front);
        $req = \Core\Http\Request::create('GET', "/api/jobs/{$j->pk}/photos-export");
        $req->attributes['session'] = $this->session;
        $res = $this->kernel->handle($req);
        $this->assertSame(200, $res->status);
        $tmp = tempnam(sys_get_temp_dir(), 'zt');
        file_put_contents($tmp, $res->content);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp));
        $this->assertSame("Job {$j->pk}\nChanel Classic\nSerial: -\n", $zip->getFromName('job.txt'));
        $photo = BookingPhoto::objects()->filter(['booking' => $b])->first();
        $this->assertNotFalse($zip->getFromName("staff-{$photo->pk}.png"));
        $zip->close();
        @unlink($tmp);
    }

    // ------------------------------------------------------------------ Lab Cam + login

    public function testLabCamListAndBookingDetail(): void
    {
        [$b] = $this->createBooking();
        $this->login($this->user);
        $this->assertSame(403, $this->call('GET', '/api/bookings/today')[0]);
        $this->login($this->front);
        [$s, $rows] = $this->call('GET', '/api/bookings/today', ['date' => $b->booking_date->format('Y-m-d')]);
        $this->assertSame(200, $s);
        $this->assertSame([$b->pk], array_column($rows, 'id'));
        [, $rows] = $this->call('GET', '/api/bookings/today'); // created today
        $this->assertContains($b->pk, array_column($rows, 'id'));
        [$s, $one] = $this->call('GET', '/api/bookings/BK-' . $b->pk);
        $this->assertSame([200, $b->pk], [$s, $one['id']]);
        $this->assertSame(404, $this->call('GET', '/api/bookings/BK-999999')[0]);
    }

    public function testApiLoginStartsSessionAndUsersIsAdminOnly(): void
    {
        \Apps\accounts\Models\StaffUser::objects()->filter(['pk' => $this->front->pk])->update(['password' => \Core\Auth\Auth::hasher()->make('password123', 'saltsalt12')]);
        $this->login(null);
        [$s, $r] = $this->call('POST', '/api/auth/login', ['username' => 'front-test', 'password' => 'bad']);
        $this->assertSame([401, 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'], [$s, $r['error']]);
        $this->assertSame(400, $this->call('POST', '/api/auth/login', ['username' => 'front-test'])[0]);
        [$s, $r] = $this->call('POST', '/api/auth/login', ['username' => 'front-test', 'password' => 'password123']);
        $this->assertSame(200, $s);
        $this->assertSame('front', $r['user']['role']);
        $this->assertNotEmpty($r['token']);
        $this->assertArrayNotHasKey('password', $r['user']);
        $this->assertNotNull(\Core\Auth\Auth::user((function () { $q = \Core\Http\Request::create('GET', '/'); $q->attributes['session'] = $this->session; return $q; })()));

        $this->login(StaffUser::objects()->get(['pk' => $this->front->pk]));
        $this->assertSame(403, $this->call('GET', '/api/users')[0]);
        $this->login($this->admin);
        [$s, $users] = $this->call('GET', '/api/users');
        $this->assertSame(200, $s);
        $this->assertSame(['user_id', 'username', 'email', 'role', 'branch', 'full_name', 'phone', 'is_active', 'line_user_id'], array_keys($users[0]));
    }

    public function testBackOfficePagesNeedStaff(): void
    {
        foreach (['jobs', 'queue', 'auth/progress', 'auth/completed', 'auth/qr', 'auth/certificates'] as $p) {
            $this->login(null);
            $this->assertSame(302, $this->page("/authenzs/administator/{$p}")->status, $p);
            $this->login($this->user);
            $this->assertSame(302, $this->page("/authenzs/administator/{$p}")->status, $p);
            $this->login($this->front);
            $this->assertSame(200, $this->page("/authenzs/administator/{$p}")->status, $p);
        }
    }

    public function testLoginPageAndLabCamGates(): void
    {
        $this->login(null);
        $this->assertSame(200, $this->page('/login')->status);
        $this->assertSame(200, $this->page('/trustlabcam')->status);
        $this->assertSame('/trustlabcam', parse_url($this->page('/trustlabcam/jobs')->getHeader('Location'), PHP_URL_PATH));
        $this->assertSame('/trustlabcam', parse_url($this->page('/trustlabcam/jobs/BK-1')->getHeader('Location'), PHP_URL_PATH));
        $this->assertStringStartsWith('/login?next=', (string) strstr((string) $this->page('/authenzs/expert/jobs')->getHeader('Location'), '/login'));

        $this->login($this->front);
        $this->assertStringEndsWith('/authenzs/administator/walk-in', (string) $this->page('/login')->getHeader('Location'));
        $this->assertStringEndsWith('/trustlabcam/jobs', (string) $this->page('/trustlabcam')->getHeader('Location'));
        $this->assertSame(200, $this->page('/trustlabcam/jobs')->status);
        $this->assertSame(200, $this->page('/trustlabcam/jobs/BK-1')->status);
        $this->assertSame(200, $this->page('/authenzs/expert/jobs')->status);
        $this->login(StaffUser::create(['username' => 'expert-x', 'password' => '!', 'role' => 'expert']));
        $this->assertStringEndsWith('/authenzs/expert/jobs', (string) $this->page('/login')->getHeader('Location'));
    }

    private function page(string $path): \Core\Http\Response
    {
        $this->session = \Core\Session\Session::array();
        $boot = \Core\Http\Request::create('GET', '/');
        $boot->attributes['session'] = $this->session;
        if ($this->as !== null) {
            \Core\Auth\Auth::login($boot, $this->as);
        }
        $req = \Core\Http\Request::create('GET', $path);
        $req->attributes['session'] = $this->session;
        return $this->kernel->handle($req);
    }
}
