<?php

namespace App\Http\Controllers;

use App\Models\DialplanTemplate;
use App\Services\DialplanTemplateCatalog;
use App\Services\DialplanService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Spatie\QueryBuilder\QueryBuilder;

class DialplanTemplateController extends Controller
{
    public function index()
    {
        abort_unless(isSuperAdmin(), 403);
        app(DialplanTemplateCatalog::class)->ensureSeeded();
        return Inertia::render('DialplanTemplates', [
            'routes' => ['data' => route('dialplan-templates.data'), 'store' => route('dialplan-templates.store')],
            'permissions' => ['manage' => true],
            'pagination' => ['per_page' => fspbx_pagination_per_page(), 'per_page_options' => fspbx_pagination_options()],
        ]);
    }

    public function data(Request $request)
    {
        abort_unless(isSuperAdmin(), 403);
        app(DialplanTemplateCatalog::class)->ensureSeeded();
        return QueryBuilder::for(DialplanTemplate::canonical(), $request)
            ->allowedFilters('name')->defaultSort('dialplan_order', 'name', 'type')->allowedSorts('dialplan_order', 'name', 'type')
            ->paginate(fspbx_pagination_per_page($request))->withQueryString()
            ->through(fn ($row) => [
                'name' => $row->name, 'dialplan_order' => $row->dialplan_order, 'type' => $row->type,
                'content' => $row->content, 'template_key' => $row->template_key,
                'enabled' => $row->enabled ?? true,
                'uuid' => $row->getKey(), 'url' => route('dialplan-templates.update', $row),
            ]);
    }

    public function store(Request $request, DialplanTemplateCatalog $catalog)
    {
        return $this->save($request, $catalog, new DialplanTemplate());
    }

    public function update(Request $request, DialplanTemplateCatalog $catalog, DialplanTemplate $template)
    {
        return $this->save($request, $catalog, $template);
    }

    public function updateNewAccountStatus(Request $request, DialplanTemplate $template)
    {
        abort_unless(isSuperAdmin() && $template->type === 'default', 403);
        abort_if($template->enabled === null, 503, __('Run the pending database migrations to use dialplan templates.'));
        $request->validate(['enabled' => ['required', 'boolean']]);
        $template->enabled = $request->boolean('enabled');
        $template->save();

        return response()->json(['enabled' => $template->enabled]);
    }

    private function save(Request $request, DialplanTemplateCatalog $catalog, DialplanTemplate $template)
    {
        abort_unless(isSuperAdmin() && (! $template->exists || $template->type === 'custom'), 403);
        $catalog->ensureSeeded();
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'dialplan_order' => ['nullable', 'integer', 'between:-2147483648,2147483647'],
            'base_template_key' => ['sometimes', 'uuid', Rule::exists('dialplan_templates', 'template_key')->where('type', 'default')],
            'content' => ['required', 'string'],
        ]);
        try {
            $definition = $catalog->describe($input['content']);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['content' => __($error->getMessage())]);
        }
        $errors = app(DialplanService::class)->validateXml($input['content']);
        if ($errors) {
            throw ValidationException::withMessages(['content' => $errors]);
        }
        $key = $template->template_key ?? $input['base_template_key'] ?? $definition['template_key'];
        if ($definition['template_key'] !== null && $definition['template_key'] !== $key) {
            throw ValidationException::withMessages(['content' => __('Keep the template identity when editing an existing dialplan.')]);
        }
        $source = $key === null ? null : $catalog->shipped()->firstWhere('template_key', $key);
        if ($definition['shared'] || ($source['shared'] ?? false)) {
            throw ValidationException::withMessages(['content' => __('Manage shared routes in Dialplan Manager.')]);
        }
        if (! $template->exists) {
            $identity = $key === null ? ['name' => $input['name']] : ['template_key' => $key];
            if (DialplanTemplate::where('type', 'custom')->where($identity)->exists()) {
                throw ValidationException::withMessages(['name' => __('A custom template already exists for this dialplan.')]);
            }
        }
        $template->fill([
            'name' => $input['name'],
            'dialplan_order' => $input['dialplan_order'] ?? $template->dialplan_order ?? $definition['dialplan_order'] ?? $source['dialplan_order'] ?? 0,
            'content' => $input['content'],
            'type' => 'custom',
            'template_key' => $key ?? (string) Str::uuid(),
        ])->save();
        return response()->json(['messages' => ['success' => [__('Template saved.')]]]);
    }

    public function destroy(DialplanTemplate $template)
    {
        abort_unless(isSuperAdmin() && $template->type === 'custom', 403);
        app(DialplanTemplateCatalog::class)->ensureSeeded();
        DialplanTemplate::where('type', 'custom')->where('template_key', $template->template_key)->delete();
        return response()->json(['messages' => ['success' => [__('Template deleted.')]]]);
    }
}
