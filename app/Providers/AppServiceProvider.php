<?php

namespace App\Providers;

use App\Database\LocalMigrationRepository;
use App\Models\BusinessHourHoliday;
use App\Models\CallFlows;
use App\Models\CallTranscriptionPolicy;
use App\Models\CallTranscriptionProviderConfig;
use App\Models\Devices;
use App\Models\Domain;
use App\Models\DomainGroupRelations;
use App\Models\EmergencyCall;
use App\Models\EmergencyCallEmail;
use App\Models\EmergencyCallMember;
use App\Models\Extensions;
use App\Models\HotelRoomStatus;
use App\Models\Messages;
use App\Models\RingGroups;
use App\Models\Sanctum\PersonalAccessToken;
use App\Models\User;
use App\Models\UserDomainGroupPermissions;
use App\Models\Voicemails;
use App\Observers\BusinessHourHolidayObserver;
use App\Observers\CallFlowObserver;
use App\Observers\CallTranscriptionPolicyObserver;
use App\Observers\CallTranscriptionProviderConfigObserver;
use App\Observers\DeviceObserver;
use App\Observers\DomainGroupRelationsObserver;
use App\Observers\DomainObserver;
use App\Observers\EmergencyCallEmailObserver;
use App\Observers\EmergencyCallMemberObserver;
use App\Observers\EmergencyCallObserver;
use App\Observers\ExtensionObserver;
use App\Observers\HotelRoomStatusObserver;
use App\Observers\MessageObserver;
use App\Observers\RingGroupObserver;
use App\Observers\UserDomainGroupPermissionsObserver;
use App\Observers\UserObserver;
use App\Observers\VoicemailObserver;
use App\Services\EmailDeliveryFailureReporter;
use App\Services\PmsOutboundSyncContext;
use App\Services\PhoneNumberService;
use App\Services\PolycomCloudProvider;
use App\Services\RingotelApiService;
use App\Support\Localization\LocaleFileLoader;
use App\Support\Localization\LocaleRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Horizon\Horizon;
use Laravel\Sanctum\Sanctum;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->extend('migration.repository', static function ($repository, $app) {
            $migrations = $app['config']['database.migrations'];

            return new LocalMigrationRepository($app['db'], is_array($migrations) ? $migrations['table'] : $migrations);
        });

        $this->app->singleton(EmailDeliveryFailureReporter::class);

        $this->app->singleton(PmsOutboundSyncContext::class);

        $this->app->singleton(LocaleRegistry::class);

        // Menu entries optional modules register while they're enabled.
        $this->app->singleton(\App\Support\ModuleMenuItems::class);

        $this->app->scoped(PhoneNumberService::class);

        // Merge a locale's JSON strings over its LocaleRegistry::chain() so
        // regional dialects (e.g. es-mx) only need to override what differs
        // from their parent locale instead of shipping a full retranslation.
        $this->app->extend('translation.loader', function ($loader, $app) {
            return new LocaleFileLoader(
                $app['files'],
                [$app->basePath('vendor/laravel/framework/src/Illuminate/Translation/lang'), $app['path.lang']],
                $app->make(LocaleRegistry::class)
            );
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Covers migrate, rollback and reset. A dry run must not change anything.
        Event::listen(MigrationsStarted::class, static function (MigrationsStarted $event) {
            if (! ($event->options['pretend'] ?? false)) {
                app('migration.repository')->ensureWritable();
            }
        });

        Paginator::useBootstrap();

        Vite::useHotFile(storage_path('vite.hot')) // Customize the "hot" file...
            ->useBuildDirectory('storage/vite') // Customize the build directory...
            ->withEntryPoints([
                'resources/js/vue.js',
                'resources/scss/tailwind.css',
            ]);


        // Ringotel
        Http::macro('ringotel', function () {
            $service = app(RingotelApiService::class);
            return Http::withHeaders([
                'Authorization' => 'Bearer ' . $service->getRingotelApiToken(),
            ])->baseUrl(config('ringotel.url', 'https://shell.ringotel.co'));
        });

        // Ringotel API
        Http::macro('ringotel_api', function () {
            $service = app(RingotelApiService::class);
            return Http::withHeaders([
                'Authorization' => 'Bearer ' . $service->getRingotelApiToken(),
            ])->baseUrl(config('ringotel.api_url', 'https://shell.ringotel.co/api'));
        });

        Http::macro('polycom', function () {
            $service = app(PolycomCloudProvider::class);
            return Http::withHeaders([
                'API-KEY' => $service->getApiToken(),
            ])->baseUrl(config('ztp.polycom.api_url', 'https://api.ztp.poly.com/v1'));
        });

        Horizon::auth(function ($request) {
            // Always show admin if local development
            if (env('APP_ENV') == 'local') {
                return true;
            }
        });

        User::observe(UserObserver::class);
        UserDomainGroupPermissions::observe(UserDomainGroupPermissionsObserver::class);
        Extensions::observe(ExtensionObserver::class);
        Voicemails::observe(VoicemailObserver::class);
        \App\Models\CallCenterAgents::observe(\App\Observers\CallCenterAgentObserver::class);
        EmergencyCall::observe(EmergencyCallObserver::class);
        EmergencyCallMember::observe(EmergencyCallMemberObserver::class);
        EmergencyCallEmail::observe(EmergencyCallEmailObserver::class);
        BusinessHourHoliday::observe(BusinessHourHolidayObserver::class);
        Devices::observe(DeviceObserver::class);
        CallTranscriptionPolicy::observe(CallTranscriptionPolicyObserver::class);
        CallTranscriptionProviderConfig::observe(CallTranscriptionProviderConfigObserver::class);
        Domain::observe(DomainObserver::class);    
        DomainGroupRelations::observe(DomainGroupRelationsObserver::class);
        CallFlows::observe(CallFlowObserver::class);
        RingGroups::observe(RingGroupObserver::class);
        Messages::observe(MessageObserver::class);
        HotelRoomStatus::observe(HotelRoomStatusObserver::class);


        Builder::macro('orWhereLike', function (string $column, string $search) {
            return $this->orWhere($column, 'ILIKE', '%' . trim($search) . '%');
        });

        Builder::macro('andWhereLike', function (string $column, string $search) {
            return $this->where($column, 'ILIKE', '%' . trim($search) . '%');
        });


        Password::defaults(function () {
            $rule = Password::min(10)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols()
                ->uncompromised();

            return $rule;
        });
    }
}
