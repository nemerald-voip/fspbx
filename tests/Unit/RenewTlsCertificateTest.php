<?php

namespace Tests\Unit;

use App\Jobs\RenewTlsCertificate;
use App\Jobs\RetryTlsCertificateSync;
use App\Services\FreeswitchEslService;
use App\Services\LetsEncryptService;
use App\Services\ScheduledAnnouncements\AuthoritativeDnsActiveNodeGuard;
use App\Services\TlsCertificateNotifications;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use skoerfgen\ACMECert\ACMECert;
use Tests\TestCase;

class RenewTlsCertificateTest extends TestCase
{
    private const CURRENT = ['reload' => 'unchanged', 'messages' => ['success' => ['Certificate already current.']]];
    private const OLD_ERROR = 'Certificate installed locally but failed to replicate to peer node(s): https://pbx1.example.com '
        .'(cURL error 7: Failed to connect (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://pbx1.example.com/api/letsencrypt/receive-certificate).';
    private const SECRET = 'a-fake-shared-secret';

    private string $dir;
    private ScheduledTlsService $service;
    private AuthoritativeDnsActiveNodeGuard $guard;
    private FreeswitchEslService $esl;
    private string $ownership = 'active';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'tls_test',
            'database.connections.tls_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'mail.default' => 'array',
            'mail.from.address' => 'pbx@example.com',
        ]);
        Schema::create('v_default_settings', function (Blueprint $table) {
            $table->string('default_setting_uuid')->primary();
            $table->string('default_setting_category');
            $table->string('default_setting_subcategory');
            $table->string('default_setting_name');
            $table->text('default_setting_value')->nullable();
            $table->string('default_setting_enabled');
        });

        $this->travelTo(now()->setDate(2026, 12, 26)->setTime(3, 30));
        Event::fake([MessageSending::class, MessageSent::class]);
        Log::spy();
        Http::preventStrayRequests();
        Queue::fake()->serializeAndRestore();

        $this->dir = sys_get_temp_dir().'/fspbx-tls-'.bin2hex(random_bytes(8));
        mkdir($this->dir, 0700);
        $this->esl = Mockery::mock(FreeswitchEslService::class);
        $this->service = new ScheduledTlsService($this->esl, $this->dir);
        $this->service->saveScheduledJobToggle(true);
        $this->service->saveSetting('domain', 'pbx.example.com pbx1.example.com');
        $this->service->saveSetting('account_email', 'alerts@example.com');
        $this->service->saveSetting('push_secret', self::SECRET);
        $this->service->saveSetting('staging', 'false');
        $this->service->saveSetting('webroot', $this->dir);
        $this->service->saveSetting('last_error', '');
        $this->service->placeCertificate(58);

        $this->guard = Mockery::mock(AuthoritativeDnsActiveNodeGuard::class);
        $this->guard->shouldReceive('canExecute')->with(null, 'pbx.example.com', ['192.0.2.2'])
            ->andReturnUsing(fn () => ['status' => $this->ownership, 'active' => $this->ownership === 'active']);
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            File::deleteDirectory($this->dir);
        }
        DB::purge('tls_test');
        parent::tearDown();
    }

    public function test_short_outage_recovers_silently_and_clears_legacy_error(): void
    {
        $this->service->saveSetting('last_error', self::OLD_ERROR);
        Http::fakeSequence()->pushFailedConnection('cURL error 7')->push(self::CURRENT);
        $this->assertSame(58, $this->service->status()['certificate']['days_remaining']);
        $this->runDaily();

        $this->assertSame(self::OLD_ERROR, $this->error());
        $this->assertSame([], $this->mail());
        $this->service->saveSetting('push_secret', 'rotated-secret');
        $retry = $this->retryAt(5);
        $this->runRetry($retry); // duplicate queue delivery
        Queue::assertPushed(RetryTlsCertificateSync::class, 1);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->hasHeader('X-FsPbx-Cert-Secret', 'rotated-secret'));
        $this->assertSame('', $this->error());
        $this->assertSame([], $this->mail());
        $this->assertSame(0, $this->service->issuances);
        $this->esl->shouldNotHaveReceived('executeCommand');
    }

    public function test_only_failed_peer_retries_until_0345_and_next_daily_sync_clears_the_error(): void
    {
        $this->service->saveSetting('domain', 'pbx.example.com pbx1.example.com pbx3.example.com');
        Http::fake([
            'pbx1.example.com/*' => Http::sequence()->pushFailedConnection()->pushStatus(502)->pushStatus(504)->push(self::CURRENT),
            'pbx3.example.com/*' => Http::response(self::CURRENT),
        ]);
        $this->runDaily();
        $retry = $this->retryAt(5);
        $this->runRetry($retry);
        $this->assertSame([], $this->mail());
        $this->assertSame('', $this->error());
        $last = $this->retryAt(15);
        $this->runRetry($last);

        Queue::assertPushed(RetryTlsCertificateSync::class, 2);
        Http::assertSentCount(4);
        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), 'pbx3.')));
        $this->assertCount(1, $this->mail());
        [$subject, $body] = $this->mail()[0];
        $this->assertSame('FreeSWITCH TLS certificate sync failed for pbx1.example.com', $subject);
        $this->assertStringContainsString('3 attempts', $body);
        $this->assertStringContainsString('HTTP 504', $body);
        $this->assertStringContainsString('Local certificate valid until:', $body);
        $this->assertStringNotContainsString('pbx3.', $body);
        $this->assertStringContainsString('HTTP 504', $this->error());

        $this->travel(1)->day();
        $this->runDaily();
        $this->assertSame('', $this->error());
        $this->assertCount(1, $this->mail());
        Http::assertSentCount(6);
    }

    public function test_local_renewal_completes_once_with_polycom_ca_and_one_deferred_success(): void
    {
        $this->prepareRenewal();
        Http::fakeSequence()->pushStatus(503)->push(self::CURRENT);
        $this->runDaily();

        $this->assertSame([], $this->mail());
        $this->assertNotEmpty($this->service->config()['last_issued']);
        $this->retryAt(5);
        $this->assertSame(1, $this->service->issuances);
        $this->assertCount(1, $this->mail());
        $this->assertSame('TLS certificate renewed: pbx.example.com', $this->mail()[0][0]);
        $this->assertStringContainsString('Replicated to 1 peer', $this->mail()[0][1]);
        $this->assertCount(2, Http::recorded(fn ($request) =>
            $request['polycom_ca'] === trim($this->service->issuedPem)
            && $request['certificate'] === file_get_contents($this->dir.'/all.pem')
        ));
    }

    public function test_unreachable_peer_after_issuance_reports_local_success_once(): void
    {
        $this->prepareRenewal();
        Http::fake(['*' => Http::failedConnection()]);
        $this->runDaily();
        $this->retryAt(5);
        $this->retryAt(15);

        $this->assertSame(1, $this->service->issuances);
        $this->assertCount(1, $this->mail());
        $this->assertStringContainsString('sync failed', $this->mail()[0][0]);
        $this->assertStringContainsString('renewal completed locally', $this->mail()[0][1]);
        $this->assertStringContainsString('3 attempts', $this->error());
    }

    public function test_mixed_failures_alert_immediately_but_retry_only_the_temporary_failure(): void
    {
        $this->service->saveSetting('domain', 'pbx.example.com pbx1.example.com pbx3.example.com');
        Http::fake([
            'pbx1.example.com/*' => Http::response([], 403),
            'pbx3.example.com/*' => Http::sequence()->pushStatus(503)->push(self::CURRENT),
        ]);
        $this->runDaily();
        $this->assertCount(1, $this->mail());
        $this->assertStringContainsString('pbx1.example.com', $this->mail()[0][0]);
        $this->assertStringContainsString('pbx3.example.com', $this->mail()[0][0]);
        $this->retryAt(5);
        Http::assertSentCount(3);
        $this->assertCount(1, $this->mail());
        $this->assertStringContainsString('HTTP 403', $this->error());
        $this->assertStringNotContainsString('pbx3.', $this->error());
    }

    public function test_missing_secret_is_immediately_actionable(): void
    {
        $this->service->saveSetting('push_secret', '');
        $this->runDaily();
        $this->assertStringContainsString('no peer push secret', $this->error());
        $this->assertCount(1, $this->mail());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_unreadable_bundle_on_retry_is_an_immediate_delivery_failure(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $this->runDaily();
        unlink($this->dir.'/all.pem');
        $this->retryAt(5);
        Http::assertSentCount(1);
        Queue::assertPushed(RetryTlsCertificateSync::class, 1);
        $this->assertStringContainsString('all.pem', $this->error());
        $this->assertSame(0, $this->service->issuances);
    }

    public function test_queue_failure_reports_outstanding_peers_without_leaking_the_exception(): void
    {
        Http::fake(['*' => Http::failedConnection(self::SECRET)]);
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException(self::SECRET));
        $this->runDaily();
        $this->assertCount(1, $this->mail());
        $this->assertStringContainsString('Unable to queue', $this->error());
        $this->assertStringNotContainsString(self::SECRET, $this->error().$this->mail()[0][1]);
    }

    public static function skippedRetries(): array
    {
        return array_map(fn ($reason) => [$reason], ['standby', 'active_unknown', 'disabled', 'removed', 'replaced', 'stale']);
    }

    #[DataProvider('skippedRetries')]
    public function test_obsolete_delivery_never_pushes_or_clears_errors(string $reason): void
    {
        $this->service->saveSetting('last_error', self::OLD_ERROR);
        Http::fakeSequence()->pushStatus(503)->push(self::CURRENT);
        $this->runDaily();

        match ($reason) {
            'standby', 'active_unknown' => $this->ownership = $reason,
            'disabled' => $this->service->saveScheduledJobToggle(false),
            'removed' => $this->service->saveSetting('domain', 'pbx.example.com'),
            'replaced' => $this->service->placeCertificate(89),
            'stale' => $this->travel(1)->day(),
        };

        $this->runRetry(Queue::pushed(RetryTlsCertificateSync::class)->first());
        Http::assertSentCount(1);
        $this->assertSame(self::OLD_ERROR, $this->error());
        $this->assertSame([], $this->mail());
        $this->assertSame(0, $this->service->issuances);
    }

    public function test_daily_and_late_recovery_preserve_unrelated_and_newer_errors(): void
    {
        Http::fakeSequence()->push(self::CURRENT)->pushStatus(503)->push(self::CURRENT);
        $this->service->saveSetting('last_error', 'Revocation failed');
        $this->runDaily();
        $this->assertSame('Revocation failed', $this->error());

        $this->service->saveSetting('last_error', self::OLD_ERROR);
        $this->runDaily();
        $newer = self::OLD_ERROR.' newer';
        $this->service->saveSetting('last_error', $newer);
        $this->retryAt(5);
        $this->assertSame($newer, $this->error());
        $this->assertSame([], $this->mail());
    }

    public function test_sync_error_can_coexist_with_an_unrelated_error_until_recovery(): void
    {
        Http::fakeSequence()->pushStatus(401)->push(self::CURRENT);
        $this->service->saveSetting('last_error', 'ACME validation failed');
        $this->runDaily();
        $this->assertStringContainsString('ACME validation failed', $this->error());
        $this->assertStringContainsString('HTTP 401', $this->error());
        $this->assertCount(1, $this->mail());
        Queue::assertNothingPushed();

        $this->runDaily();
        $this->assertSame('ACME validation failed', $this->error());
        $this->assertCount(1, $this->mail());
    }

    public function test_manual_issue_reports_peer_failure_synchronously_without_scheduling_retries(): void
    {
        $this->prepareRenewal();
        Http::fakeSequence()->pushStatus(503);
        try {
            $this->service->issue('pbx.example.com pbx1.example.com');
            $this->fail('Manual issue should surface the peer failure');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('failed to replicate', $e->getMessage());
        }

        Queue::assertNothingPushed();
        $this->assertSame([], $this->mail());
        $this->assertSame(1, $this->service->issuances);
    }

    public function test_daily_sync_must_cover_the_failed_peer_to_clear_its_error(): void
    {
        Http::fake(['*' => Http::response(self::CURRENT)]);
        $this->service->saveSetting('last_error', self::OLD_ERROR);
        $this->service->saveSetting('domain', 'pbx.example.com');
        $this->runDaily();
        Http::assertNothingSent();
        $this->service->saveSetting('domain', 'pbx.example.com pbx3.example.com');
        $this->runDaily();
        Http::assertSentCount(1);
        $this->assertSame(self::OLD_ERROR, $this->error());
    }

    public function test_disabled_and_non_owner_runs_do_nothing_even_when_renewal_is_due(): void
    {
        $this->service->placeCertificate(30);
        $this->ownership = 'standby';
        $this->runDaily();
        $this->ownership = 'active_unknown';
        $this->runDaily();
        $this->ownership = 'active';
        $this->service->saveScheduledJobToggle(false);
        $this->runDaily();
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame(0, $this->service->issuances);
    }

    public function test_standalone_renews_at_thirty_days_without_dns_or_delivery(): void
    {
        $this->service->saveSetting('domain', 'pbx.example.com');
        $this->service->recordError(new RuntimeException('Previous issuance failed'), scheduledRenewal: true);
        $this->guard->shouldNotReceive('canExecute');
        $this->prepareRenewal();
        $this->runDaily();
        $this->assertSame(1, $this->service->issuances);
        $this->assertCount(1, $this->mail());
        $this->assertStringContainsString('renewed', $this->mail()[0][0]);
        $this->assertSame('', $this->error());
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_sensitive_acme_failure_is_redacted_before_recording_logging_or_email(): void
    {
        $this->service->placeCertificate(30);
        $this->service->failure = 'sensitive';
        try {
            $this->runDaily();
            $this->fail('Expected an ACME failure');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('withheld', $e->getMessage());
        }

        $this->assertStringNotContainsString('-----BEGIN', $this->error().$this->mail()[0][1]);
        Log::shouldNotHaveReceived('debug', [Mockery::on(fn ($message) => str_contains($message, '-----BEGIN')), Mockery::any()]);
        Queue::assertNothingPushed();
    }

    public static function localFailures(): array
    {
        return [['challenge'], ['installation'], ['issuance']];
    }

    #[DataProvider('localFailures')]
    public function test_local_renewal_failure_remains_immediate(string $stage): void
    {
        $this->service->placeCertificate(30);
        $this->service->failure = $stage;
        Http::fake(['*' => Http::response([], 503)]);
        try {
            $this->runDaily();
            $this->fail('Expected immediate renewal failure');
        } catch (RuntimeException $e) {
            $this->assertStringEndsWith($e->getMessage(), $this->error());
            $this->assertStringContainsString($stage, $e->getMessage());
        }

        Queue::assertNothingPushed();
        Http::assertSentCount($stage === 'challenge' ? 2 : 0);
        $this->assertCount(1, $this->mail());
        $this->assertStringContainsString('renewal FAILED', $this->mail()[0][0]);
    }

    private function prepareRenewal(): void
    {
        $this->service->placeCertificate(30);
        $this->esl->shouldReceive('isConnected')->once()->andReturn(true);
        $this->esl->shouldReceive('executeCommand')->once()->with('reloadcert')->andReturn('+OK cert reload event sent');
        $this->esl->shouldReceive('disconnect')->once();
    }

    private function runDaily(): void
    {
        (new RenewTlsCertificate())->handle($this->service, $this->guard);
    }

    private function retryAt(int $minutes): RetryTlsCertificateSync
    {
        $job = Queue::pushed(RetryTlsCertificateSync::class)->last();
        $this->assertInstanceOf(RetryTlsCertificateSync::class, $job);
        $this->assertSame('scheduled-jobs', $job->connection);
        $this->assertSame('scheduled-jobs', $job->queue);
        $this->assertSame(now()->setTime(3, 30)->addMinutes($minutes)->timestamp, $job->delay->timestamp);
        $this->assertStringNotContainsString(self::SECRET, serialize($job));
        $this->assertStringNotContainsString('-----BEGIN', serialize($job));
        $this->travelTo($job->delay);
        $this->runRetry($job);

        return $job;
    }

    private function runRetry(RetryTlsCertificateSync $job): void
    {
        $job->handle($this->service, $this->guard, app(TlsCertificateNotifications::class));
    }

    private function error(): string
    {
        return $this->service->config()['last_error'];
    }

    private function mail(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map(function ($message) {
            $email = $message->getOriginalMessage();

            return [$email->getSubject(), $email->getTextBody()];
        })->all();
    }
}

class ScheduledTlsService extends LetsEncryptService
{
    public int $issuances = 0;
    public ?string $failure = null;
    public string $issuedPem = '';
    private int $remaining;

    public function __construct(FreeswitchEslService $esl, string $dir)
    {
        parent::__construct($esl);
        $this->tlsDir = $dir;
    }

    public function placeCertificate(int $days): void
    {
        $this->remaining = $days;
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $csr = openssl_csr_new(['commonName' => 'pbx.example.com', 'organizationName' => "Let's Encrypt Test"], $key);
        openssl_pkey_export($key, $private);
        file_put_contents($this->tlsDir.'/domain.key', $private);
        openssl_x509_export(openssl_csr_sign($csr, null, $key, $days), $pem);
        file_put_contents($this->tlsDir.'/all.pem', $pem.$private);
        openssl_x509_export(openssl_csr_sign($csr, null, $key, 90), $this->issuedPem);
    }

    public function status(): array
    {
        $status = parent::status();
        $status['certificate']['days_remaining'] = $this->remaining;

        return $status;
    }

    public function localIps(): array
    {
        return ['192.0.2.2'];
    }

    protected function resolveHostIps(string $hostname): array
    {
        return ['192.0.2.1'];
    }

    protected function storageDir(): string
    {
        return $this->tlsDir;
    }

    protected function issuanceClient(bool $staging): ACMECert
    {
        $client = Mockery::mock(ACMECert::class);
        $client->shouldReceive('setLogger', 'loadAccountKey', 'register');
        $client->shouldReceive('getCertificateChain')->once()->andReturnUsing(function ($key, $domains, $handler) {
            ++$this->issuances;
            if ($this->failure === 'issuance') {
                throw new RuntimeException('ACME issuance failed');
            }
            if ($this->failure === 'sensitive') {
                throw new RuntimeException('Could not load Private Key or CSR: '.$key);
            }
            if ($this->failure === 'challenge') {
                $handler(['domain' => 'pbx.example.com', 'key' => '/.well-known/acme-challenge/token', 'value' => 'proof']);
            }

            return $this->issuedPem;
        });

        return $client;
    }

    protected function install(string $fullchainPem, string $domainKeyPem): void
    {
        if ($this->failure === 'installation') {
            throw new RuntimeException('Local installation failed');
        }
        parent::install($fullchainPem, $domainKeyPem);
    }
}
