<?php

namespace Tests\Unit;

use App\Http\Controllers\LetsEncryptController;
use App\Http\Requests\SaveLetsEncryptSettingsRequest;
use App\Services\FreeswitchEslService;
use App\Services\LetsEncryptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class LetsEncryptControllerTest extends TestCase
{
    public function test_receiver_confirms_the_certificate_only_after_reload_and_skips_completed_redelivery(): void
    {
        Log::spy();
        $dir = sys_get_temp_dir().'/fspbx-tls-peer-'.bin2hex(random_bytes(8));
        $esl = Mockery::mock(FreeswitchEslService::class);
        $esl->shouldReceive('isConnected')->times(3)->andReturnTrue();
        $esl->shouldReceive('executeCommand')->with('reloadcert')->times(3)
            ->andReturn('-ERR failed to create event', null, '+OK cert reload event sent');
        $esl->shouldReceive('disconnect')->times(3);

        $service = new class($esl) extends LetsEncryptService {
            public function bundle(string $dir): string
            {
                $this->tlsDir = $dir;

                return implode("\n", $this->selfSignedPem('pbx.example.com'));
            }

            public function config(): array
            {
                return ['push_secret' => 'test-secret'];
            }
        };

        try {
            $bundle = $service->bundle($dir);
            $controller = new LetsEncryptController($service);
            $request = Request::create('/api/letsencrypt/receive-certificate', 'POST', ['certificate' => $bundle]);
            $this->assertSame(403, $controller->receiveCertificate($request)->getStatusCode());
            $request->headers->set('X-FsPbx-Cert-Secret', 'test-secret');
            $this->assertSame(500, $controller->receiveCertificate($request)->getStatusCode());
            $this->assertSame(500, $controller->receiveCertificate($request)->getStatusCode());
            $installed = $controller->receiveCertificate($request)->getData(true);
            $this->assertSame('+OK cert reload event sent', $installed['reload']);
            $this->assertSame(openssl_x509_fingerprint($bundle, 'sha256'), $installed['fingerprint']);
            $current = $controller->receiveCertificate($request)->getData(true);
            $this->assertSame('unchanged', $current['reload']);
            $this->assertSame($installed['fingerprint'], $current['fingerprint']);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_issue_persists_the_complete_form_before_certificate_generation(): void
    {
        Log::spy();

        $settings = [
            'domain' => 'app.example.com, fs1.example.com, fs2.example.com',
            'account_email' => 'admin@example.com',
            'webroot' => '/var/www/fspbx/public',
            'staging' => true,
            'auto_renew' => true,
            'push_secret' => 'shared-secret-value',
        ];

        $request = Mockery::mock(SaveLetsEncryptSettingsRequest::class);
        $request->shouldReceive('validated')->once()->andReturn($settings);

        $service = Mockery::mock(LetsEncryptService::class);
        $service->shouldReceive('parseDomains')->once()->with($settings['domain'])->andReturn([
            'app.example.com',
            'fs1.example.com',
            'fs2.example.com',
        ])->ordered();
        $service->shouldReceive('saveSetting')->once()->with(
            'domain',
            'app.example.com fs1.example.com fs2.example.com'
        )->ordered();
        $service->shouldReceive('saveSetting')->once()->with('account_email', 'admin@example.com')->ordered();
        $service->shouldReceive('saveSetting')->once()->with('webroot', '/var/www/fspbx/public')->ordered();
        $service->shouldReceive('saveSetting')->once()->with('staging', 'true')->ordered();
        $service->shouldReceive('saveSetting')->once()->with('auto_renew', 'true')->ordered();
        $service->shouldReceive('saveSetting')->once()->with('push_secret', 'shared-secret-value')->ordered();
        $service->shouldReceive('saveScheduledJobToggle')->once()->with(true)->ordered();
        $service->shouldReceive('issue')
            ->once()
            ->with($settings['domain'], 'admin@example.com', true)
            ->andThrow(new RuntimeException('ACME validation failed.'))
            ->ordered();
        $service->shouldReceive('recordError')->once()->with(Mockery::type(RuntimeException::class));

        $response = (new LetsEncryptController($service))->issue($request);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(
            'ACME validation failed.',
            $response->getData(true)['errors']['certificate'][0]
        );
    }

    public function test_rotate_generates_and_immediately_saves_the_peer_secret(): void
    {
        $savedSecret = null;
        $service = Mockery::mock(LetsEncryptService::class);
        $service->shouldReceive('saveSetting')
            ->once()
            ->with('push_secret', Mockery::on(function ($secret) use (&$savedSecret) {
                $savedSecret = $secret;

                return is_string($secret) && strlen($secret) === 40;
            }));

        $response = (new TestableLetsEncryptController($service))->generateSecret();
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($savedSecret, $payload['secret']);
        $this->assertSame('Peer push secret rotated and saved.', $payload['messages']['success'][0]);
    }
}

class TestableLetsEncryptController extends LetsEncryptController
{
    protected function canManage(): bool
    {
        return true;
    }
}
