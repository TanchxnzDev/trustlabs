<?php

declare(strict_types=1);

namespace Tests\Core;

use Apps\accounts\Models\StaffUser;
use Core\Auth\Auth;
use Core\Http\HttpException;
use Core\Http\JsonResponse;
use Core\Http\Kernel;
use Core\Http\Request;
use Core\Http\Response;
use Core\Routing\Router;
use Core\Security\Csrf;
use Core\Session\Session;
use Tests\TestCase;

final class HttpTest extends TestCase
{
    private Router $router;
    private Kernel $kernel;
    private Session $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->router = new Router();
        Router::setInstance($this->router);
        $r = $this->router;
        $r->path('', fn () => new Response('home'), 'home');
        $r->path('login', fn () => new Response('login page'), 'login');
        $r->path('jobs/<int:pk>', fn (Request $req, int $pk) => ['pk' => $pk], 'job-detail', methods: ['GET']);
        $r->path('verify', fn (Request $req) => ['id' => $req->query['id'] ?? null], 'verify');
        $r->path('form', fn (Request $req) => ['ok' => true, 'name' => $req->input('name')], 'form', methods: ['POST']);
        $r->path('webhook', fn () => ['received' => true], 'webhook', methods: ['POST'], middleware: ['csrf_exempt']);
        $r->group('api/', function (Router $r): void {
            $r->path('me', fn (Request $req) => ['user' => $req->user->username], 'me');
            $r->path('admin-only', fn () => ['secret' => 1], 'admin-only', middleware: ['role:admin,manager']);
        }, middleware: ['auth']);
        $r->path('staff/dashboard', fn () => new Response('dash'), 'dash', middleware: ['auth']);

        $this->kernel = new Kernel($r, (array) settings('MIDDLEWARE'), (array) settings('ROUTE_MIDDLEWARE'));
        $this->session = Session::array();
    }

    private function send(Request $request): Response
    {
        $request->attributes['session'] = $this->session;
        return $this->kernel->handle($request);
    }

    public function testRoutingConvertersAndReverse(): void
    {
        $res = $this->send(Request::create('GET', '/jobs/42'));
        $this->assertSame(200, $res->status);
        $this->assertSame(['pk' => 42], $res->data);
        $this->assertSame(200, $this->send(Request::create('GET', '/jobs/42/'))->status, 'trailing slash accepted like the old API');
        $this->assertSame(404, $this->send(Request::create('GET', '/jobs/abc'))->status);
        $this->assertSame(405, $this->send(Request::create('DELETE', '/jobs/1'))->status);
        $this->assertSame('/jobs/7', url('job-detail', ['pk' => 7]));
        $this->assertSame('/verify?id=TL-0001', url('verify', [], ['id' => 'TL-0001']));
        $this->assertSame(['id' => 'TL-0001'], $this->send(Request::create('GET', '/verify?id=TL-0001'))->data);
    }

    public function testCsrfRequiredForPost(): void
    {
        $res = $this->send(Request::create('POST', '/form', ['name' => 'x']));
        $this->assertSame(403, $res->status);

        $token = Csrf::token($this->session);
        $res = $this->send(Request::create('POST', '/form', ['name' => 'x', Csrf::FIELD => $token]));
        $this->assertSame(200, $res->status);

        $res = $this->send(Request::create('POST', '/form', [], ['X-CSRFToken' => $token], json: '{"name":"สมชาย"}'));
        $this->assertSame(['ok' => true, 'name' => 'สมชาย'], $res->data);

        $res = $this->send(Request::create('POST', '/form', [Csrf::FIELD => $token], ['Origin' => 'https://evil.example']));
        $this->assertSame(403, $res->status, 'cross-site origin rejected');

        $this->assertSame(200, $this->send(Request::create('POST', '/webhook'))->status, 'csrf_exempt route');
    }

    public function testAuthAndRoles(): void
    {
        $this->assertSame(401, $this->send(Request::create('GET', '/api/me'))->status);
        $redirect = $this->send(Request::create('GET', '/staff/dashboard'));
        $this->assertSame(302, $redirect->status);
        $this->assertSame('/login?next=%2Fstaff%2Fdashboard', $redirect->getHeader('Location'));

        $user = new StaffUser(['username' => 'front1', 'role' => 'front']);
        Auth::setPassword($user, 'Front#2026');
        $user->save();
        $this->assertNull(Auth::authenticate('front1', 'wrong'));
        $found = Auth::authenticate('FRONT1', 'Front#2026');
        $this->assertNotNull($found);

        $login = Request::create('GET', '/');
        $login->attributes['session'] = $this->session;
        Auth::login($login, $found);

        $res = $this->send(Request::create('GET', '/api/me'));
        // /api/ success answers are enveloped like the old EnvelopedJSONRenderer.
        $this->assertSame(['data' => ['user' => 'front1']], $res->data);
        $this->assertSame(403, $this->send(Request::create('GET', '/api/admin-only'))->status);

        $user->role = 'manager';
        $user->save(['role']);
        $this->assertSame(200, $this->send(Request::create('GET', '/api/admin-only'))->status);

        // Changing the password ends other sessions.
        Auth::setPassword($user, 'Another#2026');
        $user->save(['password']);
        $this->assertSame(401, $this->send(Request::create('GET', '/api/me'))->status);
    }

    public function testInactiveUserCannotLogIn(): void
    {
        $user = new StaffUser(['username' => 'gone', 'is_active' => false]);
        Auth::setPassword($user, 'Gone#2026x');
        $user->save();
        $this->assertNull(Auth::authenticate('gone', 'Gone#2026x'));
    }

    public function testSecurityHeadersAndJsonErrors(): void
    {
        $res = $this->send(Request::create('GET', '/'));
        $this->assertStringContainsString("default-src 'self'", (string) $res->getHeader('Content-Security-Policy'));
        $this->assertSame('DENY', $res->getHeader('X-Frame-Options'));

        $this->router->path('boom', fn () => throw HttpException::badRequest('ข้อมูลไม่ครบ', ['field' => 'x']), 'boom');
        $res = $this->send(Request::create('GET', '/boom', [], ['Accept' => 'application/json']));
        $this->assertInstanceOf(JsonResponse::class, $res);
        $this->assertSame(['detail' => 'ข้อมูลไม่ครบ', 'field' => 'x'], $res->data);

        $res = $this->send(Request::create('GET', '/', [], ['Host' => 'evil.example']));
        $this->assertSame(400, $res->status, 'ALLOWED_HOSTS');
    }
}
