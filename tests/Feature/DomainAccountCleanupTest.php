<?php

namespace Tests\Feature;

use App\Events\ExtensionDeleted;
use App\Listeners\SuspendUserWhenExtensionIsDeleted;
use App\Jobs\RemoveDeletedRetellRoute;
use App\Jobs\CallWebhooks\SafeCallWebhookJob;
use App\Jobs\SendAppCredentials;
use App\Models\AiAgent;
use App\Models\Domain;
use App\Models\Organization;
use App\Models\User;
use App\Services\FreeswitchEslService;
use App\Services\CallWebhooks\PublicWebhookUrlValidator;
use App\Services\RetellApiClient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class DomainAccountCleanupTest extends TestCase
{
    private const A = '11111111-1111-4111-8111-111111111111';
    private const B = '22222222-2222-4222-8222-222222222222';
    private array $commands = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'isolated', 'database.connections.isolated' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'session.driver' => 'array', 'queue.default' => 'sync', 'cache.default' => 'array']);
        $esl = $this->createStub(FreeswitchEslService::class);
        $esl->method('isConnected')->willReturn(true);
        $esl->method('executeCommand')->willReturnCallback(function ($command) {
            $this->commands[] = [$command, DB::transactionLevel()];
            return '+OK';
        });
        $this->app->instance(FreeswitchEslService::class, $esl);
        Log::spy();
        foreach ([
            'v_domains' => 'domain_uuid PRIMARY KEY, domain_name', 'v_users' => 'user_uuid PRIMARY KEY, domain_uuid, user_email',
            'users_adv_fields' => 'id PRIMARY KEY, user_uuid', 'v_user_settings' => 'user_setting_uuid PRIMARY KEY, domain_uuid, user_uuid',
            'v_user_groups' => 'user_group_uuid PRIMARY KEY, domain_uuid, user_uuid',
            'locationables' => 'uuid PRIMARY KEY, locationable_id, locationable_type, location_uuid',
            'user_domain_group_permissions' => 'id PRIMARY KEY, user_uuid', 'user_domain_permission' => 'id PRIMARY KEY, domain_uuid, user_uuid',
            'sessions' => 'id PRIMARY KEY, user_id', 'personal_access_tokens' => 'id PRIMARY KEY, tokenable_id, tokenable_type',
            'password_resets' => 'id PRIMARY KEY, email',
            'message_webhook_settings' => 'message_webhook_setting_uuid PRIMARY KEY, domain_uuid, signing_secret',
            'outbound_message_webhook_events' => 'outbound_message_webhook_event_uuid PRIMARY KEY, domain_uuid, status',
            'call_webhook_subscriptions' => 'call_webhook_uuid PRIMARY KEY, domain_uuid, signing_secret',
            'organizations' => 'organization_uuid PRIMARY KEY, domain_uuid, billing_domain_uuid, billing_provider_customer_id, billing_enabled BOOLEAN DEFAULT 0, updated_at',
            'contacts' => 'contact_uuid PRIMARY KEY, domain_uuid, organization_uuid, updated_at',
            'contact_addresses' => 'address_uuid PRIMARY KEY, addressable_id, addressable_type, domain_uuid',
            'contact_emails' => 'email_uuid PRIMARY KEY, emailable_id, emailable_type',
            'contact_phones' => 'phone_uuid PRIMARY KEY, phoneable_id, phoneable_type',
            'billing_invoices' => 'invoice_uuid PRIMARY KEY, organization_uuid, amount_cents',
            'v_gateways' => 'gateway_uuid PRIMARY KEY, gateway, domain_uuid, profile',
            'v_access_controls' => 'access_control_uuid PRIMARY KEY, access_control_name',
            'v_access_control_nodes' => 'access_control_node_uuid PRIMARY KEY, access_control_uuid, node_description, node_cidr',
            'v_default_settings' => 'default_setting_category, default_setting_name, default_setting_subcategory, default_setting_enabled, default_setting_value',
        ] as $table => $columns) {
            DB::statement("CREATE TABLE {$table} ({$columns})");
        }
        DB::table('v_access_controls')->insert(['access_control_uuid' => 'shared', 'access_control_name' => 'providers']);
        foreach ([self::A, self::B] as $id) {
            DB::table('v_domains')->insert(['domain_uuid' => $id, 'domain_name' => $id.'.invalid']);
            DB::table('v_users')->insert(['user_uuid' => $id, 'domain_uuid' => $id, 'user_email' => $id.'@example.invalid']);
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $id]);
            DB::table('password_resets')->insert(['id' => $id, 'email' => $id.'@example.invalid']);
            DB::table('message_webhook_settings')->insert(['domain_uuid' => $id, 'message_webhook_setting_uuid' => $id, 'signing_secret' => 'test']);
            DB::table('outbound_message_webhook_events')->insert(['domain_uuid' => $id, 'outbound_message_webhook_event_uuid' => $id, 'status' => 'pending']);
            DB::table('call_webhook_subscriptions')->insert(['domain_uuid' => $id, 'call_webhook_uuid' => $id, 'signing_secret' => 'test']);
            DB::table('user_domain_group_permissions')->insert(['id' => $id, 'user_uuid' => $id]);
            DB::table('users_adv_fields')->insert(['id' => $id, 'user_uuid' => $id]);
            DB::table('personal_access_tokens')->insert(['id' => $id, 'tokenable_type' => User::class, 'tokenable_id' => $id]);
            DB::table('organizations')->insert(['organization_uuid' => $id, 'domain_uuid' => $id]);
            DB::table('organizations')->insert(['organization_uuid' => 'customer-'.$id, 'billing_domain_uuid' => $id]);
            DB::table('billing_invoices')->insert(['invoice_uuid' => $id, 'organization_uuid' => 'customer-'.$id, 'amount_cents' => 1500]);
            DB::table('contact_phones')->insert(['phone_uuid' => $id, 'phoneable_type' => Organization::class, 'phoneable_id' => $id]);
            DB::table('v_gateways')->insert(['gateway_uuid' => $id, 'domain_uuid' => $id, 'gateway' => 'Same carrier']);
            DB::table('v_access_control_nodes')->insert(['access_control_node_uuid' => $id, 'access_control_uuid' => 'shared',
                'node_description' => 'Managed gateway: Same carrier ('.$id.')', 'node_cidr' => '192.0.2.1/32']);
        }
    }

    public function test_domain_delete_revokes_owned_access_and_releases_customer_link(): void
    {
        DB::table('personal_access_tokens')->insert(['id' => 'other-type', 'tokenable_type' => 'Other', 'tokenable_id' => self::A]);
        DB::table('v_access_control_nodes')->insert(['access_control_node_uuid' => 'manual', 'access_control_uuid' => 'shared', 'node_description' => 'Manual', 'node_cidr' => '192.0.2.1/32']);
        DB::table('v_access_controls')->insert(['access_control_uuid' => 'custom', 'access_control_name' => 'Operator policy']);
        DB::table('v_access_control_nodes')->insert(['access_control_node_uuid' => 'custom-node', 'access_control_uuid' => 'custom',
            'node_description' => 'Managed gateway:'.self::A, 'node_cidr' => '192.0.2.1/32']);
        DB::beginTransaction();
        Domain::findOrFail(self::A)->delete();
        DB::rollBack();
        $this->assertSame([], $this->commands);
        $this->assertDatabaseHas('sessions', ['id' => self::A]);
        $this->assertDatabaseHas('organizations', ['billing_domain_uuid' => self::A]);
        $this->assertDatabaseHas('v_access_control_nodes', ['access_control_node_uuid' => self::A]);

        $this->withoutMiddleware()->actingAs((new User)->forceFill(['user_uuid' => self::B, 'domain_uuid' => self::B]))
            ->deleteJson('/api/v1/domains/'.self::A)->assertOk();
        foreach (['v_users' => 'user_uuid', 'sessions' => 'id', 'personal_access_tokens' => 'id', 'users_adv_fields' => 'id',
            'password_resets' => 'id', 'message_webhook_settings' => 'domain_uuid', 'outbound_message_webhook_events' => 'domain_uuid',
            'call_webhook_subscriptions' => 'domain_uuid', 'user_domain_group_permissions' => 'id',
            'organizations' => 'organization_uuid', 'contact_phones' => 'phone_uuid',
            'v_gateways' => 'gateway_uuid', 'v_access_control_nodes' => 'access_control_node_uuid'] as $table => $key) {
            $this->assertDatabaseMissing($table, [$key => self::A]);
            $this->assertDatabaseHas($table, [$key => self::B]);
        }
        $this->assertDatabaseHas('personal_access_tokens', ['id' => 'other-type']);
        $this->assertDatabaseHas('v_access_control_nodes', ['access_control_node_uuid' => 'manual']);
        $this->assertDatabaseHas('v_access_controls', ['access_control_uuid' => 'custom']);
        $this->assertDatabaseMissing('v_access_control_nodes', ['access_control_node_uuid' => 'custom-node']);
        $this->assertContains(['reloadacl', 0], $this->commands);
        $this->assertDatabaseHas('organizations', ['organization_uuid' => 'customer-'.self::A, 'billing_domain_uuid' => null]);
        $this->assertDatabaseHas('organizations', ['organization_uuid' => 'customer-'.self::B, 'billing_domain_uuid' => self::B]);
        $this->assertDatabaseHas('billing_invoices', ['organization_uuid' => 'customer-'.self::A, 'amount_cents' => 1500]);
        $this->assertDatabaseCount('billing_invoices', 2);
    }

    public function test_delayed_webhook_cannot_deliver_for_a_deleted_account(): void
    {
        DB::transaction(fn () => Domain::findOrFail(self::A)->delete());
        app(\App\Services\Messaging\Outbound\OutboundMessageWebhookDelivery::class)->dispatch(self::A);
        $this->mock(PublicWebhookUrlValidator::class)->shouldNotReceive('validateAndResolve');
        $job = new SafeCallWebhookJob();
        $job->tries = 1;
        $job->httpVerb = 'POST';
        $job->webhookUrl = 'https://receiver.invalid/events';
        $job->meta = ['domain_uuid' => self::A];
        // An already queued job has its own payload and headers. It must exit before building an HTTP request.
        $job->handle();
        Mail::fake();
        (new SendAppCredentials(['domain_uuid' => self::A, 'email' => 'removed@example.invalid']))->handle();
        Mail::assertNothingSent();
        $this->assertDatabaseMissing('v_domains', ['domain_uuid' => self::A]);
    }

    public function test_historical_customer_with_address_book_ownership_is_preserved(): void
    {
        DB::table('billing_invoices')->insert(['invoice_uuid' => 'historical', 'organization_uuid' => self::A, 'amount_cents' => 9100]);
        DB::table('v_users')->where('user_uuid', self::B)->update(['user_email' => self::A.'@example.invalid']);
        DB::transaction(fn () => Domain::findOrFail(self::A)->delete());
        $this->assertDatabaseHas('organizations', ['organization_uuid' => self::A, 'domain_uuid' => null]);
        $this->assertDatabaseHas('billing_invoices', ['invoice_uuid' => 'historical', 'organization_uuid' => self::A, 'amount_cents' => 9100]);
        $this->assertDatabaseHas('contact_phones', ['phoneable_id' => self::A]);
        $this->assertDatabaseHas('password_resets', ['email' => self::A.'@example.invalid']);
    }

    public function test_delayed_extension_deletion_preserves_a_user_with_the_same_email_in_another_domain(): void
    {
        DB::statement('CREATE TABLE v_voicemails (voicemail_uuid PRIMARY KEY, domain_uuid, voicemail_mail_to)');
        DB::statement("ALTER TABLE v_users ADD COLUMN user_enabled TEXT DEFAULT 'true'");
        $email = self::A.'@example.invalid';
        DB::table('v_users')->where('user_uuid', self::B)->update(['user_email' => $email]);
        Domain::findOrFail(self::A)->delete();

        $throttle = \Mockery::mock();
        Redis::shouldReceive('throttle')->once()->with('system')->andReturn($throttle);
        $throttle->shouldReceive('allow')->with(2)->andReturnSelf();
        $throttle->shouldReceive('every')->with(1)->andReturnSelf();
        $throttle->shouldReceive('then')->andReturnUsing(fn ($callback) => $callback());
        (new SuspendUserWhenExtensionIsDeleted)->handle(new ExtensionDeleted(
            ['domain_uuid' => self::A], [], ['voicemail_mail_to' => $email]
        ));
        $this->assertDatabaseHas('v_users', ['user_uuid' => self::B, 'user_enabled' => 'true']);
    }

    public function test_cleanup_failure_rolls_back_credentials_billing_and_runtime_actions(): void
    {
        DB::statement("CREATE TRIGGER deny_gateway_delete BEFORE DELETE ON v_gateways BEGIN SELECT RAISE(ABORT, 'test rollback'); END");
        try {
            Domain::findOrFail(self::A)->delete();
            $this->fail('The domain deletion should have rolled back.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('test rollback', $e->getMessage());
        }
        $this->assertDatabaseHas('v_domains', ['domain_uuid' => self::A]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => self::A]);
        $this->assertDatabaseHas('organizations', ['billing_domain_uuid' => self::A]);
        $this->assertDatabaseHas('outbound_message_webhook_events', ['domain_uuid' => self::A]);
        $this->assertDatabaseHas('v_access_control_nodes', ['access_control_node_uuid' => self::A]);
        $this->assertSame([], $this->commands);
    }

    public function test_only_the_deleted_retell_routing_record_is_removed_after_commit(): void
    {
        DB::statement('CREATE TABLE ai_agents (ai_agent_uuid PRIMARY KEY, domain_uuid, provider, provider_phone_number, inbound_agent_id)');
        foreach ([self::A, self::B] as $id) {
            DB::table('ai_agents')->insert(['ai_agent_uuid' => $id, 'domain_uuid' => $id, 'provider' => 'retell',
                'provider_phone_number' => $id, 'inbound_agent_id' => 'same-retell-agent']);
        }
        Queue::fake();
        DB::beginTransaction();
        Domain::findOrFail(self::A)->delete();
        DB::rollBack();
        Queue::assertNothingPushed();
        Domain::findOrFail(self::A)->delete();
        Queue::assertPushed(RemoveDeletedRetellRoute::class, 1);
        $job = Queue::pushed(RemoveDeletedRetellRoute::class)->first();
        $retell = $this->createMock(RetellApiClient::class);
        $retell->expects($this->once())->method('delete')->with($this->callback(
            fn (AiAgent $route) => $route->getKey() === self::A && $route->provider === 'retell'
        ));
        $job->handle($retell);
        $this->assertDatabaseHas('ai_agents', ['ai_agent_uuid' => self::B, 'inbound_agent_id' => 'same-retell-agent']);
        DB::table('ai_agents')->where('ai_agent_uuid', self::B)->update(['provider_phone_number' => self::A]);
        $job->handle($retell); // A later retry preserves a reassigned route.
    }
}
