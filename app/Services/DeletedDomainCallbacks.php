<?php

namespace App\Services;

use App\Models\Domain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DeletedDomainCallbacks
{
    public const STATUS = 'domain_deleted';

    /** Protect the listed recordings, or the entire callback directory on a replicated server. */
    public function remove(Domain $domain): ?array
    {
        if (! Schema::hasTable('contact_center_callbacks')) {
            return [];
        }

        $rows = DB::table('contact_center_callbacks')->where('domain_uuid', $domain->getKey());
        $module = app()->getProvider(\Modules\ContactCenter\Providers\ContactCenterServiceProvider::class);
        $registeredPeer = Schema::hasTable('scheduled_job_nodes') && DB::table('scheduled_job_nodes')->where('status', 'approved')->exists();
        if ($registeredPeer || ($module && app(\Modules\ContactCenter\Services\Ha\HaSettings::class)->enabled())) {
            // A standby's replicated snapshot can predate an active attempt. The owner observes
            // this deletion receipt even if the attempt arrives after the account was deleted.
            DB::table('contact_center_changes')->insert([
                'contact_center_change_uuid' => (string) Str::uuid(), 'domain_uuid' => $domain->getKey(),
                'kind' => 'callback_domain_deleted', 'entity_uuid' => $domain->getKey(),
                'source_node' => app(\App\Services\Ha\ActiveNodeResolver::class)->localNodeId() ?? 'unknown',
                'created_at' => now(),
            ]);
            if ($module) {
                DB::afterCommit(fn () => rescue(function () use ($rows) {
                    $work = app(\Modules\ContactCenter\Services\Callbacks\CallbackWork::class);
                    if ($work->generation() !== null) {
                        $rows->select('contact_center_callback_uuid')->chunkById(100, function ($batch) use ($work) {
                            $work->wake($batch->pluck('contact_center_callback_uuid')->all());
                        }, 'contact_center_callback_uuid');
                    }
                }));
            }
            return null;
        }

        $pending = [];
        $media = [];
        foreach ($rows->lockForUpdate()->lazyById(100, 'contact_center_callback_uuid') as $callback) {
            $id = $callback->contact_center_callback_uuid;
            $attempts = DB::table('contact_center_callback_attempts')->where('callback_uuid', $id);
            $live = $callback->current_attempt_uuid && (clone $attempts)
                ->where('contact_center_callback_attempt_uuid', $callback->current_attempt_uuid)->whereNull('finished_at')->exists();
            $row = DB::table('contact_center_callbacks')->where('contact_center_callback_uuid', $id);
            if ($live) {
                $row->update(['status' => self::STATUS, 'updated_at' => now(), 'cleanup_requested_at' => null]);
                $pending[] = $id;
            } else {
                // Captures can still live under the original directory after an account rename.
                $name = explode('/', $callback->name_path)[0];
                if (Str::isUuid($id) && preg_match('/^[a-zA-Z0-9_.-]+$/D', $name) && ! in_array($name, ['.', '..'], true)
                    && $callback->name_path === $name.'/contact-center-callbacks/'.$id.'/caller-name.wav') {
                    $media[$id] = dirname($callback->name_path);
                }
                $attempts->delete();
                $row->delete();
            }
        }

        if ($media) {
            DB::afterCommit(fn () => rescue(fn () => $this->removeIdleMedia($media)));
        }
        return $pending;
    }

    private function removeIdleMedia(array $directories): void
    {
        $root = realpath(Storage::disk('recordings')->path(''));
        if ($root === false) {
            return;
        }
        foreach ($directories as $id => $directory) {
            $path = $root.'/'.$directory;
            if (realpath($path) === $path && is_dir($path)
                && ! DB::table('contact_center_callbacks')->where('contact_center_callback_uuid', $id)->exists()) {
                File::deleteDirectory($path);
                if (is_dir($path)) {
                    throw new \RuntimeException('Could not remove callback recording directory '.$path);
                }
            }
        }
    }
}
