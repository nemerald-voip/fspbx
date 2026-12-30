<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class AudioPlaybackTest extends TestCase
{
    private const DOMAIN = '11111111-1111-4111-8111-111111111111';
    private const FOREIGN = '22222222-2222-4222-8222-222222222222';
    private const ACTOR = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const ROLE = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const VOICEMAIL = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    private const FOREIGN_VOICEMAIL = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
    private const GREETING = '10000000-0000-4000-8000-000000000001';
    private const FOREIGN_GREETING = '10000000-0000-4000-8000-000000000002';
    private const RECORDING = '20000000-0000-4000-8000-000000000001';
    private const FOREIGN_RECORDING = '20000000-0000-4000-8000-000000000002';

    private array $uploads = [];

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.connections.audio_playback_test', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        config()->set('database.default', 'audio_playback_test');
        config()->set('cache.default', 'array');
        DB::purge('audio_playback_test');
        Log::spy()->shouldReceive('channel')->andReturnSelf();
        $limiter = new RateLimiter(Cache::store('array'));
        $limiter->for('api', app(RateLimiter::class)->limiter('api'));
        $this->app->instance(RateLimiter::class, $limiter);
        Storage::fake('voicemail');
        Storage::fake('recordings');

        foreach ([
            'v_domains' => ['domain_uuid', 'domain_name'],
            'v_user_groups' => ['user_group_uuid', 'user_uuid', 'domain_uuid', 'group_uuid', 'group_name'],
            'v_groups' => ['group_uuid', 'domain_uuid', 'group_name', 'group_level'],
            'v_group_permissions' => ['group_uuid', 'permission_name', 'permission_assigned'],
            'user_domain_permission' => ['id', 'user_uuid', 'domain_uuid'],
            'user_domain_group_permissions' => ['id', 'user_uuid', 'domain_group_uuid'],
            'domain_group_relations' => ['domain_group_uuid', 'domain_uuid'],
            'v_domain_settings' => ['domain_uuid', 'domain_setting_category', 'domain_setting_subcategory', 'domain_setting_enabled', 'domain_setting_value'],
            'v_default_settings' => ['default_setting_category', 'default_setting_subcategory', 'default_setting_enabled', 'default_setting_value'],
            'v_voicemails' => ['voicemail_uuid', 'domain_uuid', 'voicemail_id', 'greeting_id'],
            'v_voicemail_messages' => ['voicemail_message_uuid', 'voicemail_uuid'],
            'v_voicemail_destinations' => ['voicemail_destination_uuid', 'domain_uuid', 'voicemail_uuid', 'voicemail_uuid_copy'],
            'v_voicemail_greetings' => ['voicemail_greeting_uuid', 'domain_uuid', 'voicemail_id', 'greeting_id', 'greeting_name', 'greeting_description', 'greeting_filename', 'insert_date', 'insert_user', 'update_date', 'update_user'],
            'v_recordings' => ['recording_uuid', 'domain_uuid', 'recording_name', 'recording_description', 'recording_filename'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }

        DB::table('v_domains')->insert([
            ['domain_uuid' => self::DOMAIN, 'domain_name' => 'local.example.com'],
            ['domain_uuid' => self::FOREIGN, 'domain_name' => 'foreign.example.com'],
        ]);
        DB::table('v_groups')->insert(['group_uuid' => self::ROLE, 'group_name' => 'admin', 'group_level' => 50]);
        DB::table('v_user_groups')->insert(['user_uuid' => self::ACTOR, 'domain_uuid' => self::DOMAIN, 'group_uuid' => self::ROLE]);

        // Both domains use mailbox 1001 on purpose: voicemail IDs are only unique inside a domain.
        foreach ([[self::DOMAIN, 'local.example.com', self::VOICEMAIL, self::GREETING, self::RECORDING],
            [self::FOREIGN, 'foreign.example.com', self::FOREIGN_VOICEMAIL, self::FOREIGN_GREETING, self::FOREIGN_RECORDING]] as [$domain, $name, $voicemail, $greeting, $recording]) {
            DB::table('v_voicemails')->insert(['voicemail_uuid' => $voicemail, 'domain_uuid' => $domain, 'voicemail_id' => '1001', 'greeting_id' => '1']);
            DB::table('v_voicemail_greetings')->insert(['voicemail_greeting_uuid' => $greeting, 'domain_uuid' => $domain, 'voicemail_id' => '1001', 'greeting_id' => '1', 'greeting_name' => $name, 'greeting_filename' => 'greeting_1.wav']);
            DB::table('v_recordings')->insert(['recording_uuid' => $recording, 'domain_uuid' => $domain, 'recording_name' => $name, 'recording_filename' => 'menu one.wav']);
            Storage::disk('voicemail')->put("{$name}/1001/greeting_1.wav", "greeting of {$name}");
            Storage::disk('recordings')->put("{$name}/menu one.wav", "recording of {$name}");
        }

        $this->grant('voicemail_view', 'voicemail_edit', 'voicemail_delete', 'recording_play', 'recording_download');
        Sanctum::actingAs((new User())->forceFill(['user_uuid' => self::ACTOR, 'domain_uuid' => self::DOMAIN]));
        $this->withToken('test-token');
        // A different domain in the web session must never affect an API request.
        session(['domain_uuid' => self::FOREIGN, 'domain_name' => 'foreign.example.com']);

        $router = app('router');
        $router->setRoutes(new RouteCollection());
        $router->middleware('web')->group(base_path('routes/web.php'));
        $router->prefix('api/v1')->middleware('api')->group(base_path('routes/api_v1.php'));
        $router->getRoutes()->refreshNameLookups();
        app('url')->setRoutes($router->getRoutes());
    }

    protected function tearDown(): void
    {
        DB::disconnect('audio_playback_test');
        array_map('unlink', array_filter($this->uploads, 'is_file'));
        parent::tearDown();
    }

    public static function routes(): array
    {
        $greeting = '/voicemails/'.self::VOICEMAIL.'/greetings';

        return [
            ['GET', $greeting, 'voicemail_view'],
            ['POST', $greeting, 'voicemail_edit'],
            ['GET', $greeting.'/'.self::GREETING, 'voicemail_view'],
            ['PATCH', $greeting.'/'.self::GREETING, 'voicemail_edit'],
            ['DELETE', $greeting.'/'.self::GREETING, 'voicemail_edit'],
            ['GET', $greeting.'/'.self::GREETING.'/audio-url', 'voicemail_view'],
            ['GET', '/recordings/'.self::RECORDING.'/audio-url', 'recording_play'],
        ];
    }

    /** @dataProvider routes */
    public function test_every_route_needs_its_permission_and_domain_access(string $method, string $path, string $permission): void
    {
        $this->json($method, '/api/v1/domains/'.self::FOREIGN.$path)->assertForbidden();

        DB::table('v_group_permissions')->where('permission_name', $permission)->delete();
        $this->json($method, $this->base().$path)->assertForbidden()->assertJsonPath('error.permission', $permission);
        $this->assertSame(2, DB::table('v_voicemail_greetings')->count());
    }

    /** @dataProvider routes */
    public function test_records_from_another_domain_are_not_found(string $method, string $path): void
    {
        $path = strtr($path, [self::VOICEMAIL => self::FOREIGN_VOICEMAIL, self::RECORDING => self::FOREIGN_RECORDING]);
        $body = ['greeting_name' => 'x', 'file' => UploadedFile::fake()->create('a.wav', 1, 'audio/wav')];
        $this->json($method, $this->base().$path, $body)->assertNotFound()->assertJsonPath('error.code', 'resource_missing');

        if (str_contains($path, self::GREETING)) {
            // Own mailbox, but a greeting that belongs to the same mailbox number elsewhere.
            $path = strtr($path, [self::FOREIGN_VOICEMAIL => self::VOICEMAIL, self::GREETING => self::FOREIGN_GREETING]);
            $this->json($method, $this->base().$path, $body)->assertNotFound()->assertJsonPath('error.param', 'voicemail_greeting_uuid');
        }
        $this->assertSame(2, DB::table('v_voicemail_greetings')->count());
    }

    public function test_malformed_uuids_are_rejected(): void
    {
        $this->getJson($this->greetings('not-a-uuid'))->assertStatus(400)->assertJsonPath('error.param', 'voicemail_greeting_uuid');
        $this->getJson($this->greetings(str_repeat('-', 36)))->assertStatus(400)->assertJsonPath('error.param', 'voicemail_greeting_uuid');
        $this->getJson($this->base().'/voicemails/nope/greetings')->assertStatus(400)->assertJsonPath('error.param', 'voicemail_uuid');
        $this->getJson($this->greetings().'?starting_after=nope')->assertStatus(400)->assertJsonPath('error.param', 'starting_after');
    }

    public function test_list_is_scoped_and_uses_the_cursor(): void
    {
        $second = '10000000-0000-4000-8000-000000000009';
        DB::table('v_voicemail_greetings')->insert(['voicemail_greeting_uuid' => $second, 'domain_uuid' => self::DOMAIN, 'voicemail_id' => '1001', 'greeting_id' => '2', 'greeting_name' => 'Second', 'greeting_filename' => 'greeting_2.wav']);

        $this->getJson($this->greetings().'?limit=1')->assertOk()->assertJsonPath('object', 'list')->assertJsonPath('has_more', true)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.voicemail_greeting_uuid', self::GREETING)
            ->assertJsonPath('data.0.active', true)->assertJsonPath('data.0.audio_available', true)->assertJsonPath('data.0.greeting_id', 1);
        $this->getJson($this->greetings().'?starting_after='.self::GREETING)->assertOk()->assertJsonPath('has_more', false)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.voicemail_greeting_uuid', $second)
            ->assertJsonPath('data.0.active', false)->assertJsonPath('data.0.audio_available', false);
    }

    public function test_upload_converts_audio_and_takes_the_next_free_number_without_selecting_it(): void
    {
        $this->fakeConversion();
        // Audio on disk without a row must not be overwritten.
        Storage::disk('voicemail')->put('local.example.com/1001/greeting_2.wav', 'unowned');

        $response = $this->post($this->greetings(), [
            'greeting_name' => 'Holiday', 'greeting_description' => 'Closed',
            'domain_uuid' => self::FOREIGN, 'voicemail_id' => '2002', 'greeting_filename' => '../../evil.wav', 'greeting_id' => 99,
            'file' => $this->wav(),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('greeting_id', 3)->assertJsonPath('greeting_filename', 'greeting_3.wav')
            ->assertJsonPath('domain_uuid', self::DOMAIN)->assertJsonPath('voicemail_id', '1001')
            ->assertJsonPath('active', false)->assertJsonPath('audio_available', true);
        $response->assertHeader('Location', $this->greetings($response->json('voicemail_greeting_uuid')));

        $this->assertSame('converted', Storage::disk('voicemail')->get('local.example.com/1001/greeting_3.wav'));
        $this->assertSame('unowned', Storage::disk('voicemail')->get('local.example.com/1001/greeting_2.wav'));
        $this->assertDatabaseHas('v_voicemails', ['voicemail_uuid' => self::VOICEMAIL, 'greeting_id' => '1']);
        $this->assertCount(3, Storage::disk('voicemail')->allFiles('local.example.com/1001'));
        $this->assertCount(1, Storage::disk('voicemail')->allFiles('foreign.example.com'));
    }

    public function test_real_audio_is_converted_to_the_freeswitch_format(): void
    {
        if (! (new ExecutableFinder())->find('ffmpeg')) {
            $this->markTestSkipped('ffmpeg is not installed.');
        }

        $this->post($this->greetings(), ['greeting_name' => 'Real', 'file' => $this->wav()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('greeting_filename', 'greeting_2.wav');
        $header = substr(Storage::disk('voicemail')->get('local.example.com/1001/greeting_2.wav'), 0, 36);
        $this->assertSame(['format' => 1, 'channels' => 1, 'rate' => 16000], unpack('vformat/vchannels/Vrate', $header, 20));
    }

    public function test_failed_conversion_leaves_nothing_behind(): void
    {
        Process::fake(['*' => Process::result(exitCode: 1)]);
        $this->post($this->greetings(), ['greeting_name' => 'Bad', 'file' => $this->wav()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error.code', 'audio_processing_failed');
        $this->assertCount(1, Storage::disk('voicemail')->allFiles('local.example.com'));
        $this->assertSame(2, DB::table('v_voicemail_greetings')->count());
    }

    public function test_failed_save_removes_the_uploaded_audio_and_hides_the_reason(): void
    {
        $this->fakeConversion();
        Schema::table('v_voicemail_greetings', fn (Blueprint $table) => $table->dropColumn('insert_user'));
        $response = $this->post($this->greetings(), ['greeting_name' => 'Bad', 'file' => $this->wav()], ['Accept' => 'application/json'])
            ->assertStatus(500)->assertJsonPath('error.code', 'internal_error');
        $this->assertStringNotContainsString('insert_user', $response->getContent());
        $this->assertCount(1, Storage::disk('voicemail')->allFiles('local.example.com'));
    }

    public function test_upload_rejects_missing_and_wrong_files(): void
    {
        Process::fake();
        foreach ([
            ['greeting_name' => 'No file'],
            ['greeting_name' => 'Script', 'file' => $this->upload('<?php echo 1;')],
            ['greeting_name' => 'Too big', 'file' => UploadedFile::fake()->create('a.wav', 51201, 'audio/wav')],
        ] as $body) {
            $this->post($this->greetings(), $body, ['Accept' => 'application/json'])->assertStatus(400)
                ->assertJsonPath('error.code', 'invalid_parameter')->assertJsonPath('error.param', 'file');
        }
        $this->post($this->greetings(), ['file' => $this->wav()], ['Accept' => 'application/json'])
            ->assertStatus(400)->assertJsonPath('error.param', 'greeting_name');
        Process::assertNothingRan();
    }

    public function test_update_changes_only_what_is_sent(): void
    {
        DB::table('v_voicemail_greetings')->where('voicemail_greeting_uuid', self::GREETING)->update(['greeting_description' => 'Keep me']);
        $this->patchJson($this->greetings(self::GREETING), ['greeting_name' => 'Renamed', 'greeting_filename' => '../x.wav', 'greeting_id' => 7])
            ->assertOk()->assertJsonPath('greeting_name', 'Renamed')->assertJsonPath('greeting_description', 'Keep me')
            ->assertJsonPath('greeting_filename', 'greeting_1.wav')->assertJsonPath('greeting_id', 1);
        $this->patchJson($this->greetings(self::GREETING), ['greeting_description' => null])->assertOk()
            ->assertJsonPath('greeting_name', 'Renamed')->assertJsonPath('greeting_description', null);
        $this->patchJson($this->greetings(self::GREETING), [])->assertStatus(422)->assertJsonPath('error.code', 'validation_error');
    }

    public function test_deleting_the_active_greeting_returns_to_the_system_default(): void
    {
        $this->deleteJson($this->greetings(self::GREETING))->assertOk()
            ->assertExactJson(['uuid' => self::GREETING, 'object' => 'voicemail_greeting', 'deleted' => true]);
        $this->assertDatabaseHas('v_voicemails', ['voicemail_uuid' => self::VOICEMAIL, 'greeting_id' => null]);
        $this->assertDatabaseHas('v_voicemails', ['voicemail_uuid' => self::FOREIGN_VOICEMAIL, 'greeting_id' => '1']);
        $this->assertDatabaseHas('v_voicemail_greetings', ['voicemail_greeting_uuid' => self::FOREIGN_GREETING]);
        Storage::disk('voicemail')->assertMissing('local.example.com/1001/greeting_1.wav');
        Storage::disk('voicemail')->assertExists('foreign.example.com/1001/greeting_1.wav');
    }

    public function test_deleting_an_unused_greeting_keeps_the_selected_one(): void
    {
        DB::table('v_voicemails')->where('voicemail_uuid', self::VOICEMAIL)->update(['greeting_id' => '4']);
        $this->deleteJson($this->greetings(self::GREETING))->assertOk();
        $this->assertDatabaseHas('v_voicemails', ['voicemail_uuid' => self::VOICEMAIL, 'greeting_id' => '4']);
    }

    public function test_deleting_a_voicemail_removes_only_its_own_greetings(): void
    {
        $this->deleteJson($this->base().'/voicemails/'.self::VOICEMAIL)->assertOk();
        $this->assertDatabaseMissing('v_voicemail_greetings', ['voicemail_greeting_uuid' => self::GREETING]);
        $this->assertDatabaseHas('v_voicemail_greetings', ['voicemail_greeting_uuid' => self::FOREIGN_GREETING]);
    }

    public static function audio(): array
    {
        return [
            'greeting' => ['/voicemails/'.self::VOICEMAIL.'/greetings/'.self::GREETING, 'voicemail_greeting_audio_url', 'greeting of local.example.com', 'greeting_1.wav'],
            'recording' => ['/recordings/'.self::RECORDING, 'recording_audio_url', 'recording of local.example.com', 'menu one.wav'],
        ];
    }

    /** @dataProvider audio */
    public function test_signed_links_play_without_a_session_and_cannot_be_changed(string $path, string $object, string $content, string $filename): void
    {
        $this->freezeTime();
        $links = $this->getJson($this->base().$path.'/audio-url')->assertOk()->assertJsonPath('object', $object)
            ->assertJsonPath('filename', $filename)->assertJsonPath('expires_at', now()->addMinutes(10)->timestamp)->json();

        auth()->forgetGuards();
        $this->flushHeaders()->flushSession();
        $play = $this->get($links['audio_url'])->assertOk()->assertHeader('Content-Type', 'audio/wav')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($content, $play->baseResponse->getFile()->getContent());
        $this->assertSame('no-store, private', $play->headers->get('Cache-Control'));
        $this->assertStringContainsString('attachment', $this->get($links['download_url'])->assertOk()->headers->get('Content-Disposition'));
        $this->get($links['audio_url'], ['Range' => 'bytes=0-3'])->assertStatus(206)->assertHeader('Content-Length', '4');

        $foreign = strtr($links['audio_url'], [self::GREETING => self::FOREIGN_GREETING, self::RECORDING => self::FOREIGN_RECORDING]);
        $this->assertNotSame($foreign, $links['audio_url']);
        $this->get($foreign)->assertForbidden();
        $this->get(str_replace('/stream', '/download', $links['audio_url']))->assertForbidden();
        $this->get(strtok($links['audio_url'], '?'))->assertForbidden();
        $this->get(preg_replace('/expires=\d+/', 'expires=9999999999', $links['audio_url']))->assertForbidden();

        $this->travel(601)->seconds();
        $this->get($links['audio_url'])->assertForbidden();
    }

    public function test_download_link_needs_the_download_permission(): void
    {
        DB::table('v_group_permissions')->where('permission_name', 'recording_download')->delete();
        $response = $this->getJson($this->base().'/recordings/'.self::RECORDING.'/audio-url')->assertOk()->assertJsonPath('download_url', null);
        $this->assertNotNull($response->json('audio_url'));
    }

    public function test_unsafe_or_missing_files_are_never_served(): void
    {
        Storage::disk('recordings')->put('secret.wav', 'secret');
        Storage::disk('recordings')->put('local.example.com/config.php', 'secret');
        foreach (['../secret.wav', '../foreign.example.com/menu one.wav', '..', '', 'config.php', 'missing.wav', "menu one.wav\0", '..\\secret.wav'] as $filename) {
            DB::table('v_recordings')->where('recording_uuid', self::RECORDING)->update(['recording_filename' => $filename]);
            $this->getJson($this->base().'/recordings/'.self::RECORDING.'/audio-url')->assertNotFound()->assertJsonPath('error.param', 'recording_uuid');
            // Even a valid signature cannot reach the file.
            $this->get(URL::temporarySignedRoute('audio.recordings.stream', now()->addMinute(), ['uuid' => self::RECORDING]))->assertNotFound();
        }
    }

    private function grant(string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            DB::table('v_group_permissions')->insert(['group_uuid' => self::ROLE, 'permission_name' => $permission, 'permission_assigned' => 'true']);
        }
    }

    private function fakeConversion(): void
    {
        Process::fake(function ($process) {
            file_put_contents(end($process->command), 'converted');

            return Process::result();
        });
    }

    private function wav(): UploadedFile
    {
        // One second of 8 kHz silence.
        return $this->upload('RIFF'.pack('V', 16036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', 16000).str_repeat("\0", 16000));
    }

    /** A real file, so the type check reads its content instead of trusting its name. */
    private function upload(string $content): UploadedFile
    {
        $this->uploads[] = $path = tempnam(sys_get_temp_dir(), 'fspbx-audio-');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'greeting.wav', 'audio/wav', null, true);
    }

    private function base(): string
    {
        return '/api/v1/domains/'.self::DOMAIN;
    }

    private function greetings(string $uuid = ''): string
    {
        return rtrim($this->base().'/voicemails/'.self::VOICEMAIL.'/greetings/'.$uuid, '/');
    }
}
