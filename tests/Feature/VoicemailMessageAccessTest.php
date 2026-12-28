<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckFusionPBXLogin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\FreeswitchEslService;
use App\Services\Install\InstallSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class VoicemailMessageAccessTest extends TestCase
{
    private string $account;
    private string $other;
    private string $extension;
    private array $boxes = [];
    private array $messages = [];
    private array $commands = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'vm_access',
            'database.connections.vm_access' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array', 'session.driver' => 'array',
        ]);
        Storage::fake('voicemail');
        $esl = $this->createStub(FreeswitchEslService::class);
        $esl->method('executeCommand')->willReturnCallback(function ($command) {
            $this->commands[] = $command;
            return '+OK';
        });
        $this->app->instance(FreeswitchEslService::class, $esl);
        $schema = app(InstallSchema::class);
        $schema->ensureDomainsSchema();
        $schema->ensureVoicemailsSchema();
        DB::statement('CREATE TABLE v_extensions (extension_uuid TEXT PRIMARY KEY, domain_uuid TEXT, extension TEXT, effective_caller_id_name TEXT)');
        $this->account = (string) Str::uuid();
        $this->other = (string) Str::uuid();
        $this->extension = (string) Str::uuid();
        DB::table('v_extensions')->insert(['extension_uuid' => $this->extension, 'domain_uuid' => $this->account, 'extension' => '101']);
        foreach ([$this->account => 'home.invalid', $this->other => 'other.invalid'] as $domain => $name) {
            DB::table('v_domains')->insert(['domain_uuid' => $domain, 'domain_name' => $name]);
            Cache::put($domain.'_timeZone', 'UTC');
            Cache::put($domain.'_dateTimeFormats', ['date_format' => 'iso', 'time_format' => '24h']);
        }
        foreach (['mine' => '101', 'team' => '7001', 'foreign' => '101'] as $key => $number) {
            $domain = $key === 'foreign' ? $this->other : $this->account;
            $this->boxes[$key] = (string) Str::uuid();
            $this->messages[$key] = (string) Str::uuid();
            DB::table('v_voicemails')->insert([
                'domain_uuid' => $domain, 'voicemail_uuid' => $this->boxes[$key], 'voicemail_id' => $number,
            ]);
            DB::table('v_voicemail_messages')->insert([
                'domain_uuid' => $domain, 'voicemail_uuid' => $this->boxes[$key],
                'voicemail_message_uuid' => $this->messages[$key], 'message_transcription' => $key,
                'created_epoch' => 1700000000, 'message_base64' => base64_encode('RIFF-'.$key),
            ]);
        }
        $this->actingAs((new User)->forceFill([
            'user_uuid' => (string) Str::uuid(), 'domain_uuid' => $this->account, 'extension_uuid' => $this->extension,
        ]));
        $this->withSession(['domain_uuid' => $this->account, 'domain_name' => 'home.invalid', 'domain.language.code' => 'en-us']);
    }

    private function permissions(string ...$names): void
    {
        $this->withSession(['permissions' => array_map(fn ($name) => (object) ['permission_name' => $name], $names)]);
    }

    private function assertSelection(array $keys, array $filter = []): void
    {
        $expected = array_map(fn ($key) => $this->messages[$key], $keys);
        $rows = $this->getJson(route('voicemails.messages.data', ['filter' => $filter]))->assertOk()
            ->assertJsonPath('total', count($keys))->json('data');
        $this->assertEqualsCanonicalizing($expected, array_column($rows, 'voicemail_message_uuid'));
        $this->assertEqualsCanonicalizing($keys, array_column($rows, 'message_transcription'));
        $ids = $this->postJson(route('voicemails.messages.select.all'), compact('filter'))->assertOk()->json('items');
        $this->assertEqualsCanonicalizing($expected, $ids);
    }

    public function test_message_reads_require_permission_and_an_active_account(): void
    {
        foreach ([[$this->account, ['voicemail_view']], [null, ['voicemail_view', 'voicemail_message_view']]] as [$domain, $permissions]) {
            $this->withSession(['domain_uuid' => $domain]);
            $this->permissions(...$permissions);
            $this->getJson(route('voicemails.messages.data'))->assertForbidden();
            $this->postJson(route('voicemails.messages.select.all'))->assertForbidden();
            $this->getJson(route('voicemails.messages.file', $this->messages['mine']))->assertForbidden();
        }
    }

    public function test_mailbox_page_respects_my_vms_and_account_permissions(): void
    {
        $this->withoutMiddleware([CheckFusionPBXLogin::class, HandleInertiaRequests::class]);
        $this->withHeader('X-Inertia', 'true');
        $this->permissions('voicemail_message_view');
        $this->get(route('voicemails.messages.index', $this->boxes['mine']))->assertOk()
            ->assertJsonPath('props.voicemail_uuid', $this->boxes['mine']);
        $this->get(route('voicemails.messages.index', $this->boxes['team']))->assertNotFound();
        $this->permissions('voicemail_message_view', 'voicemail_view');
        $this->get(route('voicemails.messages.index', $this->boxes['team']))->assertOk();
        $this->get(route('voicemails.messages.index', $this->boxes['foreign']))->assertNotFound();
    }

    public function test_my_vms_requires_a_linked_extension_in_the_active_account(): void
    {
        $this->permissions('voicemail_message_view');
        $this->assertSelection(['mine']);
        $this->assertSelection([], ['search' => 'team']);
        $this->assertSelection([], ['voicemail_uuid' => $this->boxes['team']]);
        $this->assertSelection([], ['voicemail_uuid' => $this->boxes['foreign']]);
        auth()->user()->extension_uuid = null;
        $this->getJson(route('voicemails.messages.data'))->assertForbidden();
        auth()->user()->extension_uuid = $this->extension;
        $this->withSession(['domain_uuid' => $this->other, 'domain_name' => 'other.invalid']);
        $this->getJson(route('voicemails.messages.data'))->assertForbidden();
        $this->postJson(route('voicemails.messages.select.all'))->assertForbidden();
    }

    public function test_account_access_requires_both_the_message_and_mailbox_in_the_active_account(): void
    {
        $this->permissions('voicemail_message_view', 'voicemail_view');
        $this->assertSelection(['mine', 'team']);
        $this->assertSelection(['team'], ['search' => 'TEAM']);
        $this->assertSelection([], ['search' => 'foreign']);
        $this->assertSelection(['team'], ['voicemail_uuid' => $this->boxes['team']]);
        $this->assertSelection([], ['voicemail_uuid' => $this->boxes['foreign']]);
        $this->assertSelection([], ['dateRange' => ['2026-01-01', '2026-02-01']]);
        DB::table('v_voicemail_messages')->where('voicemail_message_uuid', $this->messages['foreign'])
            ->update(['domain_uuid' => $this->account]);
        $this->assertSelection(['mine', 'team']);
        $this->getJson(route('voicemails.messages.file', $this->messages['foreign']))->assertNotFound();
    }

    public function test_audio_and_download_paths_apply_the_same_mailbox_scope(): void
    {
        $this->permissions('voicemail_message_view');
        foreach (['foreign', 'team'] as $key) {
            $id = $this->messages[$key];
            $this->getJson(route('voicemails.messages.recording', ['item_uuid' => $id]))->assertNotFound();
            $this->postJson(route('voicemail.message.url'), ['voicemail_message_uuid' => $id])->assertNotFound();
            foreach (['voicemails.messages.file', 'voicemail.message', 'downloadVoicemailMessage'] as $route) {
                $this->getJson(route($route, $id))->assertNotFound();
            }
        }
        $id = $this->messages['mine'];
        $this->getJson(route('voicemails.messages.recording', ['item_uuid' => $id]))->assertOk()->assertJsonPath('item.transcription', 'mine');
        $url = $this->postJson(route('voicemail.message.url'), ['voicemail_message_uuid' => $id])->assertOk()->json('file_url');
        $this->get($url.'?download=true')->assertOk()->assertContent('RIFF-mine');
        $this->get(route('voicemail.message', $id))->assertOk()->assertContent('RIFF-mine');
        $this->get(route('downloadVoicemailMessage', $id))->assertOk()->assertContent('RIFF-mine');

        $file = 'msg_'.$this->messages['team'].'.wav';
        Storage::disk('voicemail')->put('home.invalid/7001/'.$file, 'RIFF-team');
        $legacy = route('voicemail.file.serve', ['home.invalid', '7001', $file]);
        $this->getJson($legacy)->assertNotFound();
        $this->permissions('voicemail_message_view', 'voicemail_view');
        $this->get($legacy)->assertOk();
        $this->get(route('voicemails.messages.file', $this->messages['foreign']))->assertNotFound();
    }

    public function test_writes_require_action_permission_and_reject_mixed_selections_before_side_effects(): void
    {
        $this->permissions('voicemail_message_view');
        $id = $this->messages['mine'];
        $path = 'home.invalid/101/msg_'.$id.'.wav';
        Storage::disk('voicemail')->put($path, 'RIFF-mine');
        $status = route('voicemails.messages.update-status');
        $delete = route('voicemails.messages.bulk.delete');
        $this->postJson($status, ['items' => [$id], 'status' => 'saved'])->assertForbidden();
        $this->postJson($delete, ['items' => [$id]])->assertForbidden();

        $this->permissions('voicemail_message_view', 'voicemail_message_update', 'voicemail_message_delete');
        foreach (['team', 'foreign'] as $key) {
            $items = [$id, $this->messages[$key]];
            $this->postJson($status, ['items' => $items, 'status' => 'saved'])->assertNotFound();
            $this->postJson($delete, compact('items'))->assertNotFound();
        }
        $this->assertDatabaseCount('v_voicemail_messages', 3);
        $this->assertSame(0, DB::table('v_voicemail_messages')->whereNotNull('message_status')->count());
        Storage::disk('voicemail')->assertExists($path);
        $this->assertSame([], $this->commands);

        foreach (['saved', null] as $value) {
            $this->postJson($status, ['items' => [$id], 'status' => $value])->assertOk();
            $this->assertDatabaseHas('v_voicemail_messages', ['voicemail_message_uuid' => $id, 'message_status' => $value]);
        }
        $this->postJson($delete, ['items' => [$id]])->assertOk();
        Storage::disk('voicemail')->assertMissing($path);
        $this->assertDatabaseMissing('v_voicemail_messages', ['voicemail_message_uuid' => $id]);
        $this->assertDatabaseCount('v_voicemail_messages', 2);
        $this->assertSame(array_fill(0, 3, "bgapi luarun app.lua voicemail mwi '101'@'home.invalid'"), $this->commands);
    }
}
