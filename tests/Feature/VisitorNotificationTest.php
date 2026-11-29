<?php

namespace Tests\Feature;

use App\Http\Middleware\NotifyOwnerOfVisit;
use App\Mail\VisitorNotificationMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VisitorNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->withHeader('User-Agent', self::CHROME);
    }

    public function test_it_is_a_noop_when_disabled_or_unconfigured(): void
    {
        Mail::fake();

        config([
            'visitor.enabled' => false,
            'visitor.to' => 'owner@example.com',
        ]);

        $this->get('/')->assertOk();

        config([
            'visitor.enabled' => true,
            'visitor.to' => null,
        ]);

        $this->get('/cv')->assertOk();

        config([
            'visitor.enabled' => true,
            'visitor.to' => 'not-an-email',
        ]);

        $this->get('/')->assertOk();

        Mail::assertNothingSent();
    }

    public function test_it_emails_the_owner_once_per_session_after_the_response_is_built(): void
    {
        $this->enableNotifications();
        $this->travelTo('2026-06-15 12:00:00');

        [$middleware, $request, $response] = $this->passThrough('/blog/hello', server: [
            'HTTP_USER_AGENT' => self::CHROME,
            'HTTP_REFERER' => 'https://example.com/article',
        ], query: ['utm_source' => 'twitter', 'utm_medium' => 'social', 'foo' => 'ignore']);

        $this->assertSame('ok', $response->getContent());
        Mail::assertNothingSent();

        $middleware->terminate($request, $response);

        Mail::assertSent(VisitorNotificationMail::class, function (VisitorNotificationMail $mail) {
            $html = $mail->render();

            return $mail->hasTo('owner@example.com')
                && $mail->visit['visited_at'] === '2026-06-15 15:00:00'
                && $mail->visit['timezone'] === 'Asia/Riyadh'
                && $mail->visit['path'] === '/blog/hello'
                && $mail->visit['referrer'] === 'https://example.com/article'
                && $mail->visit['browser'] === 'Chrome'
                && $mail->visit['os'] === 'Windows'
                && $mail->visit['device'] === 'Desktop'
                && $mail->visit['utm'] === ['utm_source' => 'twitter', 'utm_medium' => 'social']
                && str_contains($html, '2026-06-15 15:00:00')
                && str_contains($html, 'twitter');
        });

        [$middleware, $request, $response] = $this->passThrough('/cv');
        $middleware->terminate($request, $response);

        Mail::assertSent(VisitorNotificationMail::class, 1);
        $this->assertNotInstanceOf(ShouldQueue::class, new VisitorNotificationMail([]));
    }

    public function test_a_second_http_request_in_the_same_session_does_not_email_again(): void
    {
        $this->enableNotifications();

        $first = $this->get('/?utm_source=newsletter&utm_campaign=june');
        $first->assertOk();

        // Drop in-memory session attributes so the second request has to
        // reload the saved session from the cookie, the way PHP-FPM does.
        $this->flushSession();

        $this->withSessionCookie($first)->get('/cv')->assertOk();

        Mail::assertSent(VisitorNotificationMail::class, 1);
    }

    public function test_daily_cap_blocks_further_visitors(): void
    {
        $this->enableNotifications(['visitor.daily_cap' => 1]);

        $this->get('/')->assertOk();
        $this->flushSession();
        $this->get('/cv')->assertOk();

        Mail::assertSent(VisitorNotificationMail::class, 1);
    }

    public function test_a_zero_daily_cap_sends_nothing(): void
    {
        $this->enableNotifications(['visitor.daily_cap' => 0]);

        $this->get('/')->assertOk();

        Mail::assertNothingSent();
    }

    public function test_bots_prefetch_assets_admin_and_non_get_are_skipped(): void
    {
        $this->enableNotifications();

        $this->get('/', [
            'User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        ])->assertOk();

        $this->get('/', ['Sec-Purpose' => 'prefetch'])->assertOk();
        $this->get('/', ['User-Agent' => ''])->assertOk();
        $this->postJson('/send-message', [])->assertStatus(422);
        $this->get('/up');

        [$middleware, $request, $response] = $this->passThrough('/admin/dashboard');
        $middleware->terminate($request, $response);

        [$middleware, $request, $response] = $this->passThrough('/assets/css/style.css');
        $middleware->terminate($request, $response);

        [$middleware, $request, $response] = $this->passThrough('/favicon.ico');
        $middleware->terminate($request, $response);

        Mail::assertNothingSent();
    }

    public function test_a_cubot_phone_is_not_treated_as_a_bot(): void
    {
        $this->enableNotifications();

        $this->get('/', [
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 10; CUBOT KINGKONG) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/88.0.4324.181 Mobile Safari/537.36',
        ])->assertOk();

        Mail::assertSent(VisitorNotificationMail::class, function (VisitorNotificationMail $mail) {
            return $mail->visit['browser'] === 'Chrome'
                && $mail->visit['os'] === 'Android'
                && $mail->visit['device'] === 'Mobile';
        });
    }

    public function test_location_headers_are_used_without_a_lookup_for_local_ips(): void
    {
        $this->enableNotifications();

        $this->get('/', [
            'CF-IPCountry' => 'SA',
            'CF-IPCity' => 'Jeddah',
        ])->assertOk();

        Http::assertNothingSent();

        Mail::assertSent(VisitorNotificationMail::class, function (VisitorNotificationMail $mail) {
            return $mail->visit['location'] === 'Jeddah, SA'
                && $mail->visit['country_code'] === 'SA';
        });
    }

    public function test_public_ip_country_comes_from_the_free_lookup(): void
    {
        $this->enableNotifications();

        Http::fake([
            'https://ipwho.is/*' => Http::response([
                'success' => true,
                'country' => 'Saudi Arabia',
                'country_code' => 'SA',
                'city' => 'Riyadh',
            ]),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get('/')->assertOk();

        Mail::assertSent(VisitorNotificationMail::class, function (VisitorNotificationMail $mail) {
            return $mail->visit['ip'] === '8.8.8.8'
                && $mail->visit['location'] === 'Riyadh, Saudi Arabia'
                && $mail->visit['country_code'] === 'SA';
        });
    }

    public function test_cloudflare_connecting_ip_is_trusted_only_with_cf_ray(): void
    {
        $this->enableNotifications();

        Http::fake([
            'https://ipwho.is/*' => Http::response([
                'success' => true,
                'country' => 'Saudi Arabia',
                'country_code' => 'SA',
                'city' => 'Dammam',
            ]),
        ]);

        $this->get('/', ['CF-Connecting-IP' => '8.8.8.8'])->assertOk();

        Mail::assertSent(VisitorNotificationMail::class, function (VisitorNotificationMail $mail) {
            return $mail->visit['ip'] === '127.0.0.1';
        });

        $this->flushSession();

        $this->get('/', [
            'CF-Connecting-IP' => '8.8.8.8',
            'CF-Ray' => 'abcdef123-JED',
        ])->assertOk();

        Mail::assertSent(VisitorNotificationMail::class, function (VisitorNotificationMail $mail) {
            return $mail->visit['ip'] === '8.8.8.8'
                && $mail->visit['city'] === 'Dammam';
        });
    }

    public function test_a_failed_lookup_still_sends_the_email(): void
    {
        $this->enableNotifications();

        Http::fake(function () {
            throw new ConnectionException('timed out');
        });

        $this->withServerVariables(['REMOTE_ADDR' => '1.1.1.1'])->get('/')->assertOk();

        Mail::assertSent(VisitorNotificationMail::class, function (VisitorNotificationMail $mail) {
            return $mail->visit['ip'] === '1.1.1.1'
                && $mail->visit['location'] === 'Unknown';
        });
    }

    public function test_a_broken_mail_transport_does_not_fail_the_page(): void
    {
        config([
            'visitor.enabled' => true,
            'visitor.to' => 'owner@example.com',
            'visitor.daily_cap' => 50,
            'visitor.timezone' => 'Asia/Riyadh',
            'visitor.mailer' => 'exploding',
        ]);

        $this->app->make(MailManager::class)->extend('exploding', function () {
            throw new \RuntimeException('smtp blocked');
        });

        $this->get('/')->assertOk();
    }

    public function test_the_resend_mailer_builds_from_the_configured_api_key(): void
    {
        config(['services.resend.key' => 're_test_key']);

        $mailer = $this->app->make(MailManager::class)->mailer('resend');

        $this->assertSame('resend', (string) $mailer->getSymfonyTransport());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function enableNotifications(array $overrides = []): void
    {
        Mail::fake();

        config(array_merge([
            'visitor.enabled' => true,
            'visitor.to' => 'owner@example.com',
            'visitor.mailer' => null,
            'visitor.daily_cap' => 50,
            'visitor.timezone' => 'Asia/Riyadh',
            'visitor.geo.enabled' => true,
            'visitor.geo.url' => 'https://ipwho.is/{ip}',
        ], $overrides));
    }

    /**
     * @param  array<string, string>  $server
     * @param  array<string, string>  $query
     * @return array{0: NotifyOwnerOfVisit, 1: Request, 2: \Symfony\Component\HttpFoundation\Response}
     */
    private function passThrough(string $uri, array $server = [], array $query = []): array
    {
        $server = array_merge(['HTTP_USER_AGENT' => self::CHROME], $server);
        $request = Request::create($uri, 'GET', $query, server: $server);
        $session = $this->app['session']->driver();

        if (! $session->isStarted()) {
            $session->start();
        }

        $request->setLaravelSession($session);

        $middleware = $this->app->make(NotifyOwnerOfVisit::class);
        $response = $middleware->handle($request, fn () => response('ok', 200));

        return [$middleware, $request, $response];
    }

    private function withSessionCookie(\Illuminate\Testing\TestResponse $response): static
    {
        $name = (string) config('session.cookie');
        $cookie = $response->getCookie($name);

        $this->assertNotNull($cookie);

        return $this->withCookie($name, $cookie->getValue());
    }
}
