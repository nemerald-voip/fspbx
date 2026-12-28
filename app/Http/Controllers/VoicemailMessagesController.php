<?php

namespace App\Http\Controllers;

use App\Models\VoicemailMessages;
use App\Services\FreeswitchEslService;
use App\Services\VoicemailMessageAccessService;
use App\Services\VoicemailMessageUrlService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class VoicemailMessagesController extends Controller
{
    protected $viewName = 'VoicemailMessages';

    public function __construct(private VoicemailMessageAccessService $access) {}

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        // Check permissions
        if (!userCheckPermission("voicemail_message_view")) {
            return redirect('/');
        }

        $voicemail_uuid = request()->route('voicemail');
        $domain_uuid = session('domain_uuid');

        // Fetch the mailbox with the extension relationship
        $mailbox = $this->access->mailboxes()
            ->whereKey($voicemail_uuid)
            ->with(['extension' => function ($query) use ($domain_uuid) {
                $query->without('advSettings')->select('extension_uuid', 'extension', 'effective_caller_id_name')
                    ->where('domain_uuid', $domain_uuid);
            }])
            ->firstOrFail();

        $play = $request->query('play');
        $linkedMessage = null;
        if (is_string($play) && Str::isUuid($play)) {
            $linkedMessage = DB::table('v_voicemail_messages')
                ->where('domain_uuid', $domain_uuid)
                ->where('voicemail_uuid', $voicemail_uuid)
                ->where('voicemail_message_uuid', $play)
                ->first(['voicemail_message_uuid', 'message_status']);
        }

        // Apply the exact logic from your CallRoutingOptionsService
        if ($mailbox->extension) {
            // Use extension's name_formatted (e.g., "John Doe - 101")
            $mailboxLabel = $mailbox->extension->name_formatted;
        } else {
            // Fallback for team voicemails (e.g., "7001 - Team voicemail (Sales)")
            $mailboxLabel = __(':id - Team voicemail', ['id' => $mailbox->voicemail_id]) .
                ($mailbox->voicemail_description ? ' (' . $mailbox->voicemail_description . ')' : '');
        }

        $startPeriod = Carbon::now(get_local_time_zone($domain_uuid))->subDays(30)->startOfDay()->setTimeZone('UTC');
        $endPeriod = Carbon::now(get_local_time_zone($domain_uuid))->endOfDay()->setTimeZone('UTC');

        return Inertia::render(
            $this->viewName,
            [
                'voicemail_uuid' => $voicemail_uuid,
                'linkedMessage' => $linkedMessage,

                'mailbox_label'  => $mailboxLabel,

                'startPeriod' => function () use ($startPeriod) {
                    return $startPeriod;
                },
                'endPeriod' => function ()  use ($endPeriod) {
                    return $endPeriod;
                },
                'timezone' => function () use ($domain_uuid) {
                    return get_local_time_zone($domain_uuid);
                },

                'routes' => [
                    'current_page' => route('voicemails.messages.index', request()->route('voicemail')),
                    'get_message_url' => route('voicemail.message.url'),
                    'select_all' => route('voicemails.messages.select.all'),
                    'bulk_delete' => route('voicemails.messages.bulk.delete'),
                    'data_route' => route('voicemails.messages.data'),
                    'update_status' => route('voicemails.messages.update-status'),
                    'recording_route' => route('voicemails.messages.recording'),

                ],
                'permissions' => function () {
                    return $this->getUserPermissions();
                },
            ]
        );
    }

    private function filteredMessages(): QueryBuilder
    {
        $messages = $this->access->messages();
        $params = request()->all();

        if (!empty(data_get($params, 'filter.dateRange'))) {
            $params['filter']['startPeriod'] = Carbon::parse(data_get($params, 'filter.dateRange.0'))->getTimestamp();
            $params['filter']['endPeriod']   = Carbon::parse(data_get($params, 'filter.dateRange.1'))->getTimestamp();
            unset($params['filter']['dateRange']);
        }

        return QueryBuilder::for($messages, request()->merge($params))
            ->allowedFilters([
                AllowedFilter::exact('voicemail_uuid'),

                AllowedFilter::callback('startPeriod', function ($query, $value) {
                    $query->where('created_epoch', '>=', (int) $value);
                }),

                AllowedFilter::callback('endPeriod', function ($query, $value) {
                    $query->where('created_epoch', '<=', (int) $value);
                }),

                AllowedFilter::callback('search', function ($query, $value) {
                    if (blank($value)) {
                        return;
                    }

                    $query->where(function ($q) use ($value) {
                        $q->whereLike('caller_id_name', "%{$value}%")
                            ->whereLike('caller_id_number', "%{$value}%", boolean: 'or')
                            ->whereLike('message_transcription', "%{$value}%", boolean: 'or');
                    });
                }),
            ]);
    }

    public function getData()
    {
        $data = $this->filteredMessages()
            ->select([
                'voicemail_message_uuid',
                'voicemail_uuid',
                'created_epoch',
                'caller_id_name',
                'caller_id_number',
                'message_length',
                'message_status',
                'message_priority',
                'message_transcription',
            ])
            ->allowedSorts(['created_epoch'])
            ->defaultSort('-created_epoch')
            ->paginate(50);

        return response()->json($data);
    }

    public function selectAll()
    {
        return response()->json([
            'messages' => ['success' => [__('All items selected')]],
            'items' => $this->filteredMessages()->pluck('voicemail_message_uuid'),
        ]);
    }

    public function getVoicemailMessage(string $message, VoicemailMessageUrlService $urls)
    {
        return $urls->audioResponse($this->access->message($message), false);
    }

    public function downloadVoicemailMessage(string $message, VoicemailMessageUrlService $urls)
    {
        return $urls->audioResponse($this->access->message($message), true);
    }

    public function downloadSignedVoicemailMessage(
        Request $request,
        string $message_uuid,
        VoicemailMessageUrlService $voicemailMessageUrlService
    ) {
        if (!$request->hasValidSignature()) {
            abort(403, __('Invalid or expired link.'));
        }

        $message = VoicemailMessages::findOrFail($message_uuid);
        return $voicemailMessageUrlService->audioResponse($message, true);
    }

    public function getVoicemailMessageUrl(VoicemailMessageUrlService $urls)
    {
        $message = $this->access->message(request('voicemail_message_uuid'));
        $file = $urls->resolveMessageFile($message);
        abort_unless($file, 404, __('Voicemail recording not found.'));

        return response()->json([
            'success' => true,
            'file_url' => route('voicemails.messages.file', ['uuid' => $message->getKey()]),
            'file_name' => $file['filename'],
        ]);
    }

    public function getRecording(Request $request)
    {
        $message = $this->access->message($request->query('item_uuid'));
        $fileUrl = route('voicemails.messages.file', ['uuid' => $message->getKey()]);

        return response()->json([
            'item' => [
                'xml_cdr_uuid' => $message->voicemail_message_uuid,
                'start_date' => $message->created_epoch_formatted,
                'caller_id_name' => $message->caller_id_name,
                'caller_id_number_formatted' => $message->caller_id_number,
                'caller_destination_formatted' => $message->voicemail->voicemail_id,
                'transcription' => $message->message_transcription,
            ],
            'audio_url' => $fileUrl,
            'download_url' => $fileUrl . '?download=true',
            'filename' => 'voicemail.wav',
        ]);
    }

    public function getFile(string $uuid, VoicemailMessageUrlService $urls)
    {
        return $urls->audioResponse($this->access->message($uuid), request()->has('download'));
    }

    public function updateStatus(Request $request)
    {
        abort_unless(userCheckPermission('voicemail_message_update'), 403);
        $status = $request->validate(['status' => ['present', 'nullable', 'in:saved']])['status'];

        $this->changeMessages(function ($messages) use ($status) {
            $messages->toQuery()->where('domain_uuid', session('domain_uuid'))->update(['message_status' => $status]);
        });

        return response()->json([
            'success' => true,
            'messages' => ['server' => [__('Status updated successfully.')]],
        ]);
    }

    public function bulkDelete()
    {
        abort_unless(userCheckPermission('voicemail_message_delete'), 403);

        $this->changeMessages(function ($messages) {
            $disk = Storage::disk('voicemail');
            foreach ($messages as $message) {
                $base = session('domain_name').'/'.$message->voicemail->voicemail_id.'/msg_'.$message->getKey();
                foreach (['wav', 'mp3'] as $ext) {
                    if ($disk->exists($base.'.'.$ext)) {
                        $disk->delete($base.'.'.$ext);
                    }
                }
                $message->delete();
            }
        });

        return response()->json([
            'messages' => ['server' => [__('All selected items have been deleted successfully.')]],
        ]);
    }

    private function changeMessages(callable $change): void
    {
        $query = $this->access->messages();
        $domainName = session('domain_name');
        abort_unless(filled($domainName), 403);
        $ids = request()->validate([
            'items' => ['required', 'array', 'list', 'min:1'],
            'items.*' => ['bail', 'required', 'uuid', 'distinct'],
        ])['items'];

        $mailboxes = DB::transaction(function () use ($query, $ids, $change) {
            $messages = $query->whereKey($ids)
                ->with(['voicemail' => fn ($q) => $q->where('domain_uuid', session('domain_uuid'))
                    ->select('voicemail_uuid', 'voicemail_id')])
                ->orderBy('voicemail_message_uuid')
                ->lockForUpdate()
                ->get(['voicemail_message_uuid', 'voicemail_uuid']);

            // Resolve the full selection before touching any audio files or message state.
            abort_unless($messages->count() === count($ids) && $messages->every(fn ($m) => $m->voicemail), 404);
            $mailboxes = $messages->pluck('voicemail.voicemail_id')->unique();
            $change($messages);

            return $mailboxes;
        });

        $switch = app(FreeswitchEslService::class);
        foreach ($mailboxes as $voicemailId) {
            $switch->executeCommand(sprintf("bgapi luarun app.lua voicemail mwi '%s'@'%s'", $voicemailId, $domainName));
        }
    }

    public function getUserPermissions()
    {
        $permissions = [];
        $permissions['voicemail_message_destroy'] = userCheckPermission('voicemail_message_delete');
        $permissions['voicemail_message_update'] = userCheckPermission('voicemail_message_update');

        return $permissions;
    }
}
