<?php

namespace App\Observers;

use App\Jobs\ReloadGatewayAcl;
use App\Jobs\RemoveDeletedRetellRoute;
use App\Models\AiAgent;
use App\Models\BusinessHour;
use App\Models\DefaultSettings;
use App\Models\DeviceKeyTemplate;
use App\Models\Devices;
use App\Models\Domain;
use App\Models\DynamicRoute;
use App\Models\FusionCache;
use App\Models\LdapDirectory;
use App\Models\Organization;
use App\Services\AccessControlService;
use App\Services\BasicQueueService;
use App\Services\DeletedDomainCallbacks;
use App\Services\DeviceKeyTemplateService;
use App\Services\DialplanProvisioningService;
use App\Services\DialplanTemplateCatalog;
use App\Services\FreeswitchEslService;
use App\Services\LdapDirectoryDeletionService;
use App\Services\MusicOnHoldService;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;

class DomainObserver
{
    public function updated(Domain $domain): void
    {
        if ($domain->wasChanged('domain_name')) {
            app(\App\Services\AgentDirectoryCacheService::class)->domainChanged($domain->domain_uuid, [
                $domain->getRawOriginal('domain_name'), $domain->domain_name,
            ]);
        }
    }

    protected array $switchDirs = [];

    public function __construct(
        protected DialplanProvisioningService $dialplanProvisioningService,
        protected FreeswitchEslService $eslService,
    ) {}

    public function creating(Domain $domain): void
    {
        // The installer creates its first account before migrations and provisions it afterward.
        if (app()->runningInConsole() && ! Schema::hasTable('dialplan_templates')) {
            return;
        }
        app(DialplanTemplateCatalog::class)->ensureSeeded();
    }

    public function created(Domain $domain): void
    {
        try {
            // The fresh installer finishes provisioning its first account after migrations.
            if (Schema::hasTable('dialplan_templates')) {
                $this->dialplanProvisioningService->bootstrapForDomain($domain);
            }
        } catch (\Throwable $e) {
            logger('DomainObserver: failed to bootstrap dialplans for domain '
                . $domain->domain_name . ' - '
                . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
        }

        // directories should exist regardless of dialplan success
        $this->dialplanProvisioningService->ensureSwitchDirectories($domain->domain_name);

        try {
            FusionCache::flushAll();
        } catch (\Throwable $e) {
            logger('DomainObserver: failed to flush cache after domain create - '
                . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
        }

        $this->clearFusionSession();
    }


    protected function clearFusionSession(): void
    {
        // Laravel session
        Session::forget('domains');
        Session::forget('domain');
        Session::forget('switch');

        // FusionPBX legacy session variables
        if (isset($_SESSION)) {
            unset($_SESSION['domains']);
            unset($_SESSION['domain']);
            unset($_SESSION['switch']);
        }
    }

    /**
     * When a domain is deleted:
     */
    public function deleting(Domain $domain): void
    {
        // User creation and webhook-secret creation acquire this same account lock.
        $domain = Domain::whereKey($domain->getKey())->lockForUpdate()->firstOrFail();
        $domainUuid = $domain->getKey();
        $domainName = $domain->domain_name;
        if (blank($domainName) || in_array($domainName, ['.', '..'], true) || basename($domainName) !== $domainName) {
            throw new \RuntimeException('The stored domain name cannot identify an account directory.');
        }
        $queueCleanup = app(BasicQueueService::class)->deleteDomainConfiguration($domain);
        $pendingCallbacks = app(DeletedDomainCallbacks::class)->remove($domain);
        if (Schema::hasTable('v_music_on_hold')) {
            app(MusicOnHoldService::class)->deleteForDomain($domain);
        }
        app(UserService::class)->deleteDomainUsers($domain);
        $aclChanged = $this->removeGatewayAcls($domain);
        if (Schema::hasTable('organizations')) {
            Organization::releaseDomain($domainUuid);
        }
        $this->cleanupDomainDatabase($domain);
        $this->loadSwitchDirs();

        DB::afterCommit(function () use ($domainName, $queueCleanup, $aclChanged, $pendingCallbacks) {
            $this->cleanupSwitchFilesForDomain($domainName, $pendingCallbacks);
            try {
                FusionCache::flushAll();
            } catch (\Throwable $e) {
                report($e);
            }

            if ($aclChanged) {
                ReloadGatewayAcl::runAfterDeletion();
            }
            if ($queueCleanup) {
                try {
                    Bus::dispatchNow($queueCleanup);
                } catch (\Throwable $e) {
                    report($e);
                    if (config('queue.connections.'.config('queue.default').'.driver') !== 'sync') {
                        try {
                            Bus::dispatch($queueCleanup->delay(15));
                        } catch (\Throwable $dispatchError) {
                            report($dispatchError);
                        }
                    }
                }
            } elseif ($this->eslService->isConnected()) {
                $this->eslService->executeCommand('reloadxml');
            }
            $this->clearFusionSession();
        });
    }

    /**
     * Load the entire category 'switch' (only name=dir) into
     * a simple array: subcategory => value.
     */
    protected function loadSwitchDirs(): void
    {
        if (!empty($this->switchDirs)) {
            return;
        }

        $rows = DefaultSettings::query()
            ->where('default_setting_category', 'switch')
            ->where('default_setting_name', 'dir')
            ->get();

        $dirs = [];

        foreach ($rows as $row) {
            if (!$row->default_setting_subcategory || !$row->default_setting_value) {
                continue;
            }

            // Simple mapping: subcategory -> path (trim trailing slash)
            $dirs[$row->default_setting_subcategory] = rtrim($row->default_setting_value, '/');
        }

        $this->switchDirs = $dirs;
    }

    /**
     * Helper to get a dir from the preloaded switch map.
     */
    protected function switchDir(string $subcategory): ?string
    {
        return $this->switchDirs[$subcategory] ?? null;
    }

    /**
     * Remove FreeSWITCH artifacts for the given domain name.
     */
    protected function cleanupSwitchFilesForDomain(string $domainName, ?array $pendingCallbacks): void
    {
        $dialplanDir    = $this->switchDir('dialplan');
        $extensionsDir  = $this->switchDir('extensions');
        $storageDir     = $this->switchDir('storage');
        $recordingsDir  = $this->switchDir('recordings');
        $voicemailDir   = $this->switchDir('voicemail');
        $sipProfilesDir = $this->switchDir('sip_profiles');

        // --- Dialplan files & dirs ---
        if ($dialplanDir) {
            $base = $dialplanDir;

            $paths = [
                "$base/$domainName",
                "$base/$domainName.xml",
                "$base/public/$domainName",
                "$base/public/$domainName.xml",
            ];

            foreach ($paths as $path) {
                $this->deleteFileOrDirectory($path);
            }
        }

        // --- Directory / extensions ---
        if ($extensionsDir) {
            $base = $extensionsDir;

            $paths = [
                "$base/$domainName",
                "$base/$domainName.xml",
            ];

            foreach ($paths as $path) {
                $this->deleteFileOrDirectory($path);
            }
        }

        // --- Fax: storage/fax/<domain> ---
        if ($storageDir) {
            $faxPath = $storageDir . '/fax/' . $domainName;
            $this->deleteFileOrDirectory($faxPath);
        }

        // --- Gateways in sip_profiles: v_<domain>_*.xml ---
        if ($sipProfilesDir && File::isDirectory($sipProfilesDir)) {
            $needlePrefix = 'v_' . $domainName . '_';

            foreach (scandir($sipProfilesDir) as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }

                if (str_starts_with($file, $needlePrefix) && str_ends_with($file, '.xml')) {
                    $filePath = $sipProfilesDir . '/' . $file;
                    if (File::exists($filePath)) {
                        try {
                            File::delete($filePath);
                        } catch (\Throwable $e) {
                            logger('DomainObserver.cleanup: failed to delete sip_profile file ' . $filePath . ': ' .
                                $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
                        }
                    }
                }
            }
        }

        // --- Recordings: /var/lib/freeswitch/recordings/<domain> ---
        if ($recordingsDir) {
            $recPath = $recordingsDir . '/' . $domainName;
            $this->deleteAccountRecordings($recPath, $pendingCallbacks);
        }

        // --- Voicemail: /var/lib/freeswitch/storage/voicemail/default/<domain> ---
        if ($voicemailDir) {
            $vmPath = $voicemailDir . '/default/' . $domainName;
            $this->deleteFileOrDirectory($vmPath);
        }
    }

    private function deleteAccountRecordings(string $path, ?array $pendingCallbacks): void
    {
        $callbacks = $path.'/contact-center-callbacks';
        if ($pendingCallbacks === [] || ! is_dir($callbacks) || is_link($callbacks) || is_link($path)) {
            $this->deleteFileOrDirectory($path);
            return;
        }
        foreach (new \FilesystemIterator($path) as $entry) {
            if ($entry->getPathname() !== $callbacks) {
                $this->deleteFileOrDirectory($entry->getPathname());
            }
        }
        if ($pendingCallbacks === null) {
            return;
        }
        foreach (new \FilesystemIterator($callbacks) as $entry) {
            if (! in_array($entry->getFilename(), $pendingCallbacks, true)) {
                $this->deleteFileOrDirectory($entry->getPathname());
            }
        }
    }

    /**
     * Delete either a file or directory (recursive), if it exists.
     */
    protected function deleteFileOrDirectory(string $path): void
    {
        if (!$path) {
            return;
        }

        try {
            if (is_link($path)) {
                File::delete($path);
            } elseif (File::isDirectory($path)) {
                File::deleteDirectory($path);
            } elseif (File::exists($path)) {
                File::delete($path);
            }
        } catch (\Throwable $e) {
            logger('DomainObserver.deleteFileOrDirectory: failed for ' . $path . ': ' .
                $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    private function removeGatewayAcls(Domain $domain): bool
    {
        if (! Schema::hasTable('v_gateways') || ! Schema::hasTable('v_access_controls') || ! Schema::hasTable('v_access_control_nodes')) {
            return false;
        }
        $acl = app(AccessControlService::class);
        $changed = false;
        foreach ($domain->gateways()->lockForUpdate()->lazyById(100) as $gateway) {
            $changed = $acl->removeGatewayProviderIps($gateway) || $changed;
        }
        return $changed;
    }

    protected function cleanupDomainDatabase(Domain $domain): void
    {
        $id = $domain->getKey();
        if (Schema::hasTable('v_extensions')) {
            $extensions = $domain->extensions()->select('extension_uuid')->getQuery();
            foreach (['mobile_app_password_reset_links', 'extension_advanced_settings'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->whereIn('extension_uuid', $extensions)->delete();
                }
            }
        }
        // These legacy and pivot tables have a domain_uuid but no Eloquent model.
        foreach (['sms_destination_members', 'message_opt_outs', 'message_auto_replies', 'message_user_reads',
            'message_user_hides', 'bridge_headers', 'v_device_logs', 'v_contact_phones', 'v_contact_users'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('domain_uuid', $id)->delete();
            }
        }
        if (Schema::hasTable('device_key_templates')) {
            app(DeviceKeyTemplateService::class)->delete(DeviceKeyTemplate::where('domain_uuid', $id)->lockForUpdate()->lazyById(100));
        }
        if (Schema::hasTable('ldap_directories')) {
            foreach (LdapDirectory::where('domain_uuid', $id)->lockForUpdate()->lazyById(100) as $directory) {
                app(LdapDirectoryDeletionService::class)->delete($directory);
            }
        }

        foreach ($domain->ownedFeatureModels() as $class) {
            $this->deleteRelation($domain->hasMany($class, 'domain_uuid', 'domain_uuid'));
        }
        foreach ($domain->cascadeRelations() as $name) {
            $this->deleteRelation($domain->{$name}());
        }
        // Child model observers can create account activity during deletion.
        if (Schema::hasTable($domain->activities()->getRelated()->getTable())) {
            $domain->activities()->delete();
        }
    }

    private function deleteRelation(HasMany $relation): void
    {
        $related = $relation->getRelated();
        if (! Schema::connection($related->getConnectionName())->hasTable($related->getTable())) {
            return;
        }
        foreach ($relation->withoutEagerLoads()->lockForUpdate()->lazyById(200, $related->getKeyName()) as $model) {
            if ($model instanceof BusinessHour) {
                $model->periods()->delete();
                $model->holidays()->delete();
            } elseif ($model instanceof DynamicRoute) {
                $model->rules()->delete();
            } elseif ($model instanceof Devices && Schema::hasTable('device_keys')) {
                $model->keys()->delete();
            }
            // A failed child deletion must roll back the account and its credentials together.
            if (! $model->delete()) {
                throw new \RuntimeException('Could not delete domain record from '.$related->getTable());
            }
            if ($model instanceof AiAgent && $model->provider === 'retell') {
                $route = new RemoveDeletedRetellRoute($model->getKey());
                DB::afterCommit(function () use ($route) {
                    try {
                        Bus::dispatch($route);
                    } catch (\Throwable $e) {
                        logger()->error('Unable to dispatch removal of deleted Retell route.', ['agent_uuid' => $route->agentUuid, 'exception' => $e]);
                    }
                });
            }
        }
    }
}
