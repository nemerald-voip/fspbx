<?php

namespace App\Services;

use App\Models\DialplanTemplate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class DialplanTemplateCatalog
{
    public const LEGACY_DIRECTORY = 'app/dialplans/resources/switch/conf/dialplan';

    private ?array $legacyStock = null;

    private function isLegacyStock(string $filename, string $content): bool
    {
        $this->legacyStock ??= json_decode(File::get(resource_path('dialplans/legacy-stock.json')), true, flags: JSON_THROW_ON_ERROR)['files'];

        return in_array(hash('sha256', $content), $this->legacyStock[$filename] ?? [], true);
    }

    /** Apply a historical release's XML changes and return the native paths for live route updates. */
    public function copyToLegacy(array $filenames, bool $onlyMissing = false): array
    {
        $directory = public_path(self::LEGACY_DIRECTORY);
        $hasLegacyCatalog = File::isDirectory($directory);
        $paths = [];
        foreach ($filenames as $filename) {
            $source = resource_path('dialplans/templates/'.$filename);
            $paths[] = $source;
            $target = $directory.'/'.$filename;
            if (! $hasLegacyCatalog || ($onlyMissing && File::isFile($target))) {
                continue;
            }
            $xml = File::get($source);
            $this->describe($xml);
            if (File::isFile($target)) {
                $local = File::get($target);
                if ($local === $xml || ! $this->isLegacyStock($filename, $local)) {
                    continue;
                }
            }
            File::replace($target, $xml, 0644);
        }
        return $paths;
    }

    public function removeFromLegacy(array $filenames): int
    {
        $removed = 0;
        foreach ($filenames as $filename) {
            $path = public_path(self::LEGACY_DIRECTORY.'/'.$filename);
            if (! File::isFile($path) || ! $this->isLegacyStock($filename, File::get($path))) {
                continue;
            }
            if (! File::delete($path)) {
                throw new RuntimeException("Unable to remove retired dialplan template {$path}.");
            }
            $removed++;
        }
        return $removed;
    }

    public function describe(string $content): array
    {
        if (str_contains($content, '<!DOCTYPE') || str_contains($content, "\0")) {
            throw new InvalidArgumentException('Dialplan XML must be plain XML without a document type declaration.');
        }
        $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false || $xml->getName() !== 'extension') {
            throw new InvalidArgumentException('Expected a dialplan XML extension.');
        }
        $key = strtolower((string) $xml['app_uuid']);
        if ($key !== '' && ! Str::isUuid($key)) {
            throw new InvalidArgumentException('The app_uuid must be a UUID.');
        }

        return [
            'template_key' => $key ?: null,
            'name' => trim((string) $xml['name']),
            'dialplan_order' => $this->parseOrder(trim((string) $xml['order'])),
            'content' => $content,
            'shared' => (string) $xml['global'] === 'true',
        ];
    }

    private function parseOrder(string $value): ?int
    {
        if ($value === '') {
            return null;
        }
        if (! preg_match('/^-?\d+$/D', $value) || $value < -2147483648 || $value > 2147483647) {
            throw new InvalidArgumentException('The dialplan order must be an integer within the PostgreSQL integer range.');
        }
        return (int) $value;
    }

    public function describeFile(string $filename, string $content): array
    {
        $template = $this->describe($content);
        $template['template_key'] ??= Uuid::uuid5(Uuid::NAMESPACE_URL, 'fspbx:dialplan:'.$filename)->toString();
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        preg_match('/^(\d+)[_-](?=.)/', $stem, $prefix);
        $template['dialplan_order'] ??= $this->parseOrder($prefix[1] ?? '0');
        if ($template['name'] === '') {
            $template['name'] = substr($stem, strlen($prefix[0] ?? ''));
        }
        return $template;
    }

    public function shipped(): Collection
    {
        $files = File::glob(resource_path('dialplans/templates/*.xml'));
        if (! $files) {
            throw new RuntimeException('The native dialplan XML catalog is missing.');
        }
        $templates = collect($files)->mapWithKeys(fn ($file) => [
            basename($file) => $this->describeFile(basename($file), File::get($file)),
        ]);
        if ($templates->duplicates('template_key')->isNotEmpty()) {
            throw new RuntimeException('Multiple shipped dialplans have the same template identity.');
        }
        return $templates;
    }

    private function syncDefaults(Collection $stock): int
    {
        $changed = 0;
        foreach ($stock->where('shared', false) as $template) {
            unset($template['shared']);
            $row = DialplanTemplate::where('template_key', $template['template_key'])->where('type', 'default')
                ->oldest()->orderBy('template_uuid')->first() ?? new DialplanTemplate(['type' => 'default']);
            $row->fill($template);
            if ($row->isDirty()) {
                $row->save();
                $changed++;
            }
        }
        return $changed;
    }

    private function readLegacy(Collection $stock): array
    {
        $directory = public_path(self::LEGACY_DIRECTORY);
        if (! is_dir($directory)) {
            return [];
        }
        $byKey = $stock->keyBy('template_key');
        $templates = [];
        foreach (File::files($directory) as $file) {
            if (strtolower($file->getExtension()) !== 'xml') {
                continue;
            }
            $filename = $file->getFilename();
            $content = File::get($file->getPathname());
            if ($this->isLegacyStock($filename, $content)) {
                continue;
            }
            try {
                $template = $this->describeFile($filename, $content);
                $named = $stock->get($filename);
                $identified = $byKey->get($template['template_key']);
                if ($named && $identified && $named['template_key'] !== $identified['template_key']) {
                    logger()->warning("Skipped {$filename}. Its filename and app_uuid identify different shipped dialplans.");
                    continue;
                }
                $default = $identified ?? $named;
                if ($default && $default['content'] === $template['content'] && $default['dialplan_order'] === $template['dialplan_order']) {
                    continue;
                }
                if ($template['shared'] || ($default['shared'] ?? false)) {
                    if (! $default || $default['shared'] !== $template['shared']) {
                        logger()->warning("Review shared dialplan {$filename} in Dialplan Manager.");
                    }
                    continue;
                }
                if ($default) {
                    $template['template_key'] = $default['template_key'];
                }
                unset($template['shared']);
                $templates[$template['template_key']] ??= $template;
            } catch (InvalidArgumentException $error) {
                logger()->warning("Skipped {$filename}. ".$error->getMessage());
            }
        }
        return array_values($templates);
    }

    public function ensureSeeded(bool $refreshDefaults = false): int
    {
        if (! Schema::hasTable('dialplan_templates')) {
            throw new ServiceUnavailableHttpException(null, 'Run the pending database migrations to use dialplan templates.');
        }
        if (! $refreshDefaults && DialplanTemplate::query()->exists()) {
            return 0;
        }
        if (! $this->subscriptionReady()) {
            throw new ServiceUnavailableHttpException(null, 'Dialplan templates will be available once the initial database replication sync finishes.');
        }
        return DB::transaction(function () use ($refreshDefaults) {
            // Serialize first use and the updater on this database.
            DB::statement('LOCK TABLE dialplan_templates IN SHARE ROW EXCLUSIVE MODE');
            $empty = ! DialplanTemplate::query()->exists();
            if (! $empty && ! $refreshDefaults) {
                return 0;
            }
            $stock = $this->shipped();
            $changed = $this->syncDefaults($stock);
            if ($empty) {
                foreach ($this->readLegacy($stock) as $template) {
                    DialplanTemplate::create(['type' => 'custom'] + $template);
                }
            }
            return $changed;
        });
    }

    private function subscriptionReady(): bool
    {
        // The FS PBX subscriptions already carry v_dialplans. Each must have finished
        // its inbound copy of the new table before this database originates rows.
        return (bool) DB::scalar(<<<'SQL'
            SELECT NOT EXISTS (
                SELECT FROM pg_subscription_rel AS member
                WHERE member.srrelid IN (to_regclass('v_dialplans'), to_regclass('dialplan_templates'))
                AND NOT EXISTS (
                    SELECT FROM pg_subscription_rel AS templates
                    WHERE templates.srsubid = member.srsubid
                      AND templates.srrelid = to_regclass('dialplan_templates')
                      AND templates.srsubstate = 'r'
                )
            )
            SQL);
    }

    public function effective(): Collection
    {
        $this->ensureSeeded();
        return DialplanTemplate::canonical()->orderBy('type')->get()
            ->unique('template_key')
            // Before the flag migration runs, all templates still apply.
            ->reject(fn (DialplanTemplate $template) => $template->enabled === false)
            ->sortBy([['dialplan_order', 'asc'], ['name', 'asc']])->values();
    }

    public function deduplicate(): int
    {
        return DB::transaction(function () {
            DB::statement('LOCK TABLE dialplan_templates IN SHARE ROW EXCLUSIVE MODE');
            return DialplanTemplate::whereNotIn('template_uuid', DialplanTemplate::canonicalIds())->delete();
        });
    }
}
