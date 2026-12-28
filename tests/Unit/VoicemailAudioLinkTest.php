<?php

namespace Tests\Unit;

use App\Http\Controllers\VoicemailMessagesController;
use App\Models\VoicemailMessages;
use App\Models\Voicemails;
use App\Services\Install\InstallSchema;
use App\Services\VoicemailMessageUrlService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class VoicemailAudioLinkTest extends TestCase
{
    private VoicemailMessages $message;
    private VoicemailMessageUrlService $urls;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'voicemail_test',
            'database.connections.voicemail_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        Storage::fake('voicemail');
        app(InstallSchema::class)->ensureVoicemailsSchema();
        DB::statement('CREATE TABLE v_domains (domain_uuid TEXT PRIMARY KEY, domain_name TEXT)');
        $domain = (string) Str::uuid();
        DB::table('v_domains')->insert(['domain_uuid' => $domain, 'domain_name' => 'mailbox.example.test']);
        $mailbox = Voicemails::create(['domain_uuid' => $domain, 'voicemail_id' => '101']);
        $this->message = new VoicemailMessages;
        $this->message->forceFill(['domain_uuid' => $domain, 'voicemail_uuid' => $mailbox->getKey()])->save();
        $this->urls = app(VoicemailMessageUrlService::class);
    }

    public function test_filesystem_audio_plays_inline_and_downloads_with_its_original_extension(): void
    {
        $name = 'msg_'.$this->message->getKey().'.mp3';
        Storage::disk('voicemail')->put('mailbox.example.test/101/'.$name, 'ID3-audio');
        $response = $this->urls->audioResponse($this->message, false);
        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame('ID3-audio', $response->getFile()->getContent());
        $this->assertSame('audio/mpeg', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
        $download = $this->urls->audioResponse($this->message, true);
        $this->assertStringContainsString('attachment; filename='.$name, $download->headers->get('Content-Disposition'));
    }

    public function test_signed_link_serves_database_audio_without_creating_a_disk_copy(): void
    {
        $this->message->forceFill(['message_base64' => base64_encode('RIFF-test-wave')])->save();
        $jobMessage = VoicemailMessages::select('voicemail_message_uuid', 'domain_uuid', 'voicemail_uuid')->findOrFail($this->message->getKey());
        $url = $this->urls->downloadUrlForMessage($jobMessage);
        $request = Request::create($url);
        $this->assertTrue($request->hasValidSignature());
        $response = app(VoicemailMessagesController::class)->downloadSignedVoicemailMessage($request, $this->message->getKey(), $this->urls);
        $this->assertSame('RIFF-test-wave', $response->getContent());
        $this->assertSame('audio/wav', $response->headers->get('Content-Type'));
        $this->assertSame([], Storage::disk('voicemail')->allFiles());

        $this->expectException(HttpException::class);
        app(VoicemailMessagesController::class)->downloadSignedVoicemailMessage(Request::create(strtok($url, '?')), $this->message->getKey(), $this->urls);
    }

    public function test_missing_audio_and_mismatched_mailbox_do_not_generate_links(): void
    {
        $this->assertNull($this->urls->downloadUrlForMessage($this->message));
        $this->message->forceFill(['message_base64' => base64_encode('RIFF-test-wave')])->save();
        Voicemails::whereKey($this->message->voicemail_uuid)->update(['domain_uuid' => (string) Str::uuid()]);
        $this->assertNull($this->urls->downloadUrlForMessage($this->message->fresh()));
    }

    public function test_listen_link_opens_only_the_requested_mailbox_message(): void
    {
        DB::statement('CREATE TABLE v_extensions (extension_uuid TEXT PRIMARY KEY, domain_uuid TEXT, extension TEXT, effective_caller_id_name TEXT)');
        $domain = $this->message->domain_uuid;
        Cache::put($domain.'_timeZone', 'UTC');
        session(['domain_uuid' => $domain, 'permissions' => [
            (object) ['permission_name' => 'voicemail_message_view'],
            (object) ['permission_name' => 'voicemail_view'],
        ]]);
        $mailbox = $this->message->voicemail_uuid;
        $uuid = $this->message->getKey();
        $open = function (string $play) use ($mailbox) {
            $request = Request::create('/voicemails/'.$mailbox.'/messages', 'GET', ['play' => $play]);
            $request->headers->set('X-Inertia', 'true');
            $route = app('router')->getRoutes()->match($request);
            $request->setRouteResolver(fn () => $route);
            app()->instance('request', $request);
            $props = app(VoicemailMessagesController::class)->index($request)->toResponse($request)->getData(true)['props'];
            return $props['linkedMessage']['voicemail_message_uuid'] ?? null;
        };
        $this->assertSame($uuid, $open($uuid));
        $this->assertNull($open('invalid'));
        $otherMailbox = Voicemails::create(['domain_uuid' => $domain, 'voicemail_id' => '102']);
        $this->message->forceFill(['voicemail_uuid' => $otherMailbox->getKey()])->save();
        $this->assertNull($open($uuid));
        $this->message->forceFill(['voicemail_uuid' => $mailbox, 'domain_uuid' => (string) Str::uuid()])->save();
        $this->assertNull($open($uuid));
    }
}
