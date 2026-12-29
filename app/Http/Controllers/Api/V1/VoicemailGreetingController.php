<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\Api\V1\DeletedResponseData;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreVoicemailGreetingRequest;
use App\Http\Requests\Api\V1\UpdateVoicemailGreetingRequest;
use App\Models\Domain;
use App\Models\VoicemailGreetings;
use App\Models\Voicemails;
use App\Services\AudioLinkService;
use App\Services\VoicemailGreetingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class VoicemailGreetingController extends Controller
{
    public function __construct(
        private VoicemailGreetingService $greetings,
        private AudioLinkService $links
    ) {}

    /**
     * List voicemail greetings
     *
     * Returns the custom greetings stored for one voicemail box.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `voicemail_view` permission.
     *
     * Pagination (cursor-based):
     * - Both `limit` and `starting_after` are optional.
     * - If `limit` is not provided, it defaults to 50.
     * - If `has_more` is true, request the next page by passing `starting_after`
     *   equal to the last item's `voicemail_greeting_uuid` from the previous response.
     *
     * @group Voicemail Greetings
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam voicemail_uuid string required The voicemail UUID. Example: 5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10
     * @queryParam limit integer Optional. Number of results to return (min 1, max 100). Defaults to 50. Example: 50
     * @queryParam starting_after string Optional. Return results after this greeting UUID (cursor). Example: c0ec8113-aa15-40ac-8437-47185dd9dcf4
     *
     * @response 200 scenario="Success" {
     *   "object": "list",
     *   "url": "/api/v1/domains/4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b/voicemails/5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10/greetings",
     *   "has_more": false,
     *   "data": [
     *     {
     *       "voicemail_greeting_uuid": "c0ec8113-aa15-40ac-8437-47185dd9dcf4",
     *       "object": "voicemail_greeting",
     *       "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *       "voicemail_uuid": "5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10",
     *       "voicemail_id": "1001",
     *       "greeting_id": 1,
     *       "greeting_name": "Holiday greeting",
     *       "greeting_description": "Played while the office is closed",
     *       "greeting_filename": "greeting_1.wav",
     *       "active": false,
     *       "audio_available": true
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid voicemail UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail UUID.","code":"invalid_request","param":"voicemail_uuid"}}
     * @response 400 scenario="Invalid cursor UUID" {"error":{"type":"invalid_request_error","message":"Invalid starting_after UUID.","code":"invalid_request","param":"starting_after"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"voicemail_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Voicemail not found" {"error":{"type":"invalid_request_error","message":"Voicemail not found.","code":"resource_missing","param":"voicemail_uuid"}}
     */
    public function index(Request $request, string $domain_uuid, string $voicemail_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $voicemail = $this->voicemail($domain_uuid, $voicemail_uuid);
        $limit = max(1, min(100, (int) $request->input('limit', 50)));
        $startingAfter = (string) $request->input('starting_after', '');

        if ($startingAfter !== '' && ! $this->isUuid($startingAfter)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid starting_after UUID.', 'invalid_request', 'starting_after');
        }

        $rows = $this->greetings->list($voicemail, $limit + 1, $startingAfter ?: null);

        return response()->json([
            'object' => 'list',
            'url' => $this->url($voicemail),
            'has_more' => $rows->count() > $limit,
            'data' => $rows->take($limit)->map(fn (VoicemailGreetings $greeting) => $this->payload($greeting, $voicemail, $domain))->values(),
        ]);
    }

    /**
     * Create a voicemail greeting
     *
     * Uploads a greeting and converts it to mono, 16 kHz, 16-bit PCM WAV. The next
     * free `greeting_id` is assigned.
     *
     * The new greeting is stored but not played until it is selected. To select it,
     * update the voicemail with the returned `greeting_id`.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `voicemail_edit` permission.
     *
     * Send this request as `multipart/form-data`.
     *
     * @group Voicemail Greetings
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam voicemail_uuid string required The voicemail UUID. Example: 5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10
     * @bodyParam greeting_name string required The greeting display name. Example: Holiday greeting
     * @bodyParam greeting_description string Optional description. Example: Played while the office is closed
     * @bodyParam file file required WAV, MP3, or M4A audio file. Maximum size: 50 MB.
     *
     * @response 201 scenario="Created" {
     *   "voicemail_greeting_uuid": "c0ec8113-aa15-40ac-8437-47185dd9dcf4",
     *   "object": "voicemail_greeting",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "voicemail_uuid": "5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10",
     *   "voicemail_id": "1001",
     *   "greeting_id": 1,
     *   "greeting_name": "Holiday greeting",
     *   "greeting_description": "Played while the office is closed",
     *   "greeting_filename": "greeting_1.wav",
     *   "active": false,
     *   "audio_available": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid voicemail UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail UUID.","code":"invalid_request","param":"voicemail_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"The file field is required.","code":"invalid_parameter","param":"file"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"voicemail_edit"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Voicemail not found" {"error":{"type":"invalid_request_error","message":"Voicemail not found.","code":"resource_missing","param":"voicemail_uuid"}}
     * @response 422 scenario="Audio processing failed" {"error":{"type":"invalid_request_error","message":"The uploaded audio could not be converted to a valid recording.","code":"audio_processing_failed","param":"file"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The greeting operation failed.","code":"internal_error"}}
     */
    public function store(StoreVoicemailGreetingRequest $request, string $domain_uuid, string $voicemail_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $voicemail = $this->voicemail($domain_uuid, $voicemail_uuid);
        $validated = $request->validated();

        try {
            $greeting = $this->greetings->create(
                $voicemail,
                $domain,
                $validated['greeting_name'],
                $validated['greeting_description'] ?? null,
                $request->file('file'),
                $request->user()?->user_uuid
            );
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()
            ->json($this->payload($greeting, $voicemail, $domain), 201)
            ->header('Location', $this->url($voicemail).'/'.$greeting->voicemail_greeting_uuid);
    }

    /**
     * Retrieve a voicemail greeting
     *
     * Returns one greeting. `active` shows whether the voicemail box currently plays it.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `voicemail_view` permission.
     *
     * @group Voicemail Greetings
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam voicemail_uuid string required The voicemail UUID. Example: 5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10
     * @urlParam voicemail_greeting_uuid string required The greeting UUID. Example: c0ec8113-aa15-40ac-8437-47185dd9dcf4
     *
     * @response 200 scenario="Success" {
     *   "voicemail_greeting_uuid": "c0ec8113-aa15-40ac-8437-47185dd9dcf4",
     *   "object": "voicemail_greeting",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "voicemail_uuid": "5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10",
     *   "voicemail_id": "1001",
     *   "greeting_id": 1,
     *   "greeting_name": "Holiday greeting",
     *   "greeting_description": "Played while the office is closed",
     *   "greeting_filename": "greeting_1.wav",
     *   "active": false,
     *   "audio_available": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid voicemail UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail UUID.","code":"invalid_request","param":"voicemail_uuid"}}
     * @response 400 scenario="Invalid greeting UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail greeting UUID.","code":"invalid_request","param":"voicemail_greeting_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"voicemail_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Voicemail not found" {"error":{"type":"invalid_request_error","message":"Voicemail not found.","code":"resource_missing","param":"voicemail_uuid"}}
     * @response 404 scenario="Greeting not found" {"error":{"type":"invalid_request_error","message":"Voicemail greeting not found.","code":"resource_missing","param":"voicemail_greeting_uuid"}}
     */
    public function show(Request $request, string $domain_uuid, string $voicemail_uuid, string $voicemail_greeting_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $voicemail = $this->voicemail($domain_uuid, $voicemail_uuid);

        return response()->json($this->payload($this->greeting($voicemail, $voicemail_greeting_uuid), $voicemail, $domain));
    }

    /**
     * Update a voicemail greeting
     *
     * Updates the name, description, or both. Omitted fields are unchanged. To replace
     * the audio, create a new greeting and select it on the voicemail.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `voicemail_edit` permission.
     *
     * @group Voicemail Greetings
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam voicemail_uuid string required The voicemail UUID. Example: 5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10
     * @urlParam voicemail_greeting_uuid string required The greeting UUID. Example: c0ec8113-aa15-40ac-8437-47185dd9dcf4
     *
     * @response 200 scenario="Updated" {
     *   "voicemail_greeting_uuid": "c0ec8113-aa15-40ac-8437-47185dd9dcf4",
     *   "object": "voicemail_greeting",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "voicemail_uuid": "5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10",
     *   "voicemail_id": "1001",
     *   "greeting_id": 1,
     *   "greeting_name": "Summer holiday greeting",
     *   "greeting_description": "Played in January",
     *   "greeting_filename": "greeting_1.wav",
     *   "active": false,
     *   "audio_available": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid voicemail UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail UUID.","code":"invalid_request","param":"voicemail_uuid"}}
     * @response 400 scenario="Invalid greeting UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail greeting UUID.","code":"invalid_request","param":"voicemail_greeting_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"voicemail_edit"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Voicemail not found" {"error":{"type":"invalid_request_error","message":"Voicemail not found.","code":"resource_missing","param":"voicemail_uuid"}}
     * @response 404 scenario="Greeting not found" {"error":{"type":"invalid_request_error","message":"Voicemail greeting not found.","code":"resource_missing","param":"voicemail_greeting_uuid"}}
     * @response 422 scenario="No update fields" {"error":{"type":"invalid_request_error","message":"Provide a name or description to update.","code":"validation_error"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The greeting operation failed.","code":"internal_error"}}
     */
    public function update(UpdateVoicemailGreetingRequest $request, string $domain_uuid, string $voicemail_uuid, string $voicemail_greeting_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $voicemail = $this->voicemail($domain_uuid, $voicemail_uuid);
        $greeting = $this->greeting($voicemail, $voicemail_greeting_uuid);
        $validated = $request->validated();

        if ($validated === []) {
            throw new ApiException(422, 'invalid_request_error', 'Provide a name or description to update.', 'validation_error');
        }

        try {
            $greeting = $this->greetings->update($greeting, $validated, $request->user()?->user_uuid);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json($this->payload($greeting, $voicemail, $domain));
    }

    /**
     * Delete a voicemail greeting
     *
     * Deletes the greeting and its audio file. If the voicemail box was using it, the
     * box returns to the system default greeting.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `voicemail_edit` permission.
     *
     * @group Voicemail Greetings
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam voicemail_uuid string required The voicemail UUID. Example: 5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10
     * @urlParam voicemail_greeting_uuid string required The greeting UUID. Example: c0ec8113-aa15-40ac-8437-47185dd9dcf4
     *
     * @response 200 scenario="Deleted" {
     *   "uuid": "c0ec8113-aa15-40ac-8437-47185dd9dcf4",
     *   "object": "voicemail_greeting",
     *   "deleted": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid voicemail UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail UUID.","code":"invalid_request","param":"voicemail_uuid"}}
     * @response 400 scenario="Invalid greeting UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail greeting UUID.","code":"invalid_request","param":"voicemail_greeting_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"voicemail_edit"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Voicemail not found" {"error":{"type":"invalid_request_error","message":"Voicemail not found.","code":"resource_missing","param":"voicemail_uuid"}}
     * @response 404 scenario="Greeting not found" {"error":{"type":"invalid_request_error","message":"Voicemail greeting not found.","code":"resource_missing","param":"voicemail_greeting_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The greeting operation failed.","code":"internal_error"}}
     */
    public function destroy(Request $request, string $domain_uuid, string $voicemail_uuid, string $voicemail_greeting_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $voicemail = $this->voicemail($domain_uuid, $voicemail_uuid);
        $greeting = $this->greeting($voicemail, $voicemail_greeting_uuid);

        try {
            $this->greetings->delete($voicemail, $greeting, $domain);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json(DeletedResponseData::from([
            'uuid' => $voicemail_greeting_uuid,
            'object' => 'voicemail_greeting',
            'deleted' => true,
        ])->toArray());
    }

    /**
     * Get voicemail greeting playback URLs
     *
     * Returns temporary signed URLs for playing or downloading the greeting. The URLs
     * expire after 10 minutes and need no API token, so treat them as confidential.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `voicemail_view` permission.
     *
     * @group Voicemail Greetings
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam voicemail_uuid string required The voicemail UUID. Example: 5c2a4b1e-6d3f-4c1b-9a57-2f0f3b7f6a10
     * @urlParam voicemail_greeting_uuid string required The greeting UUID. Example: c0ec8113-aa15-40ac-8437-47185dd9dcf4
     *
     * @response 200 scenario="Success" {
     *   "object": "voicemail_greeting_audio_url",
     *   "voicemail_greeting_uuid": "c0ec8113-aa15-40ac-8437-47185dd9dcf4",
     *   "audio_url": "https://pbx.example.com/audio/voicemail-greetings/c0ec8113-aa15-40ac-8437-47185dd9dcf4/stream?expires=1767052800&signature=abc123",
     *   "download_url": "https://pbx.example.com/audio/voicemail-greetings/c0ec8113-aa15-40ac-8437-47185dd9dcf4/download?expires=1767052800&signature=def456",
     *   "filename": "greeting_1.wav",
     *   "expires_at": 1767052800
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid voicemail UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail UUID.","code":"invalid_request","param":"voicemail_uuid"}}
     * @response 400 scenario="Invalid greeting UUID" {"error":{"type":"invalid_request_error","message":"Invalid voicemail greeting UUID.","code":"invalid_request","param":"voicemail_greeting_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"voicemail_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Voicemail not found" {"error":{"type":"invalid_request_error","message":"Voicemail not found.","code":"resource_missing","param":"voicemail_uuid"}}
     * @response 404 scenario="Greeting not found" {"error":{"type":"invalid_request_error","message":"Voicemail greeting not found.","code":"resource_missing","param":"voicemail_greeting_uuid"}}
     * @response 404 scenario="Audio not found" {"error":{"type":"invalid_request_error","message":"No audio available for this greeting.","code":"resource_missing","param":"voicemail_greeting_uuid"}}
     */
    public function audioUrl(Request $request, string $domain_uuid, string $voicemail_uuid, string $voicemail_greeting_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $greeting = $this->greeting($this->voicemail($domain_uuid, $voicemail_uuid), $voicemail_greeting_uuid);

        if ($this->links->greetingPath($greeting, $domain) === null) {
            throw new ApiException(404, 'invalid_request_error', 'No audio available for this greeting.', 'resource_missing', 'voicemail_greeting_uuid');
        }

        $links = $this->links->links('audio.voicemail-greetings', $greeting->voicemail_greeting_uuid);

        return response()->json([
            'object' => 'voicemail_greeting_audio_url',
            'voicemail_greeting_uuid' => (string) $greeting->voicemail_greeting_uuid,
            'audio_url' => $links['audio_url'],
            'download_url' => $links['download_url'],
            'filename' => (string) $greeting->greeting_filename,
            'expires_at' => $links['expires_at'],
        ]);
    }

    private function domain(string $domainUuid): Domain
    {
        if (! $this->isUuid($domainUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid domain UUID.', 'invalid_request', 'domain_uuid');
        }

        return Domain::query()->whereKey($domainUuid)->first()
            ?? throw new ApiException(404, 'invalid_request_error', 'Domain not found.', 'resource_missing', 'domain_uuid');
    }

    private function voicemail(string $domainUuid, string $voicemailUuid): Voicemails
    {
        if (! $this->isUuid($voicemailUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid voicemail UUID.', 'invalid_request', 'voicemail_uuid');
        }

        return Voicemails::query()->where('domain_uuid', $domainUuid)->whereKey($voicemailUuid)->first()
            ?? throw new ApiException(404, 'invalid_request_error', 'Voicemail not found.', 'resource_missing', 'voicemail_uuid');
    }

    private function greeting(Voicemails $voicemail, string $greetingUuid): VoicemailGreetings
    {
        if (! $this->isUuid($greetingUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid voicemail greeting UUID.', 'invalid_request', 'voicemail_greeting_uuid');
        }

        return $this->greetings->find($voicemail, $greetingUuid)
            ?? throw new ApiException(404, 'invalid_request_error', 'Voicemail greeting not found.', 'resource_missing', 'voicemail_greeting_uuid');
    }

    private function payload(VoicemailGreetings $greeting, Voicemails $voicemail, Domain $domain): array
    {
        return [
            'voicemail_greeting_uuid' => (string) $greeting->voicemail_greeting_uuid,
            'object' => 'voicemail_greeting',
            'domain_uuid' => (string) $greeting->domain_uuid,
            'voicemail_uuid' => (string) $voicemail->voicemail_uuid,
            'voicemail_id' => (string) $greeting->voicemail_id,
            'greeting_id' => (int) $greeting->greeting_id,
            'greeting_name' => (string) $greeting->greeting_name,
            'greeting_description' => $greeting->greeting_description,
            'greeting_filename' => (string) $greeting->greeting_filename,
            'active' => $this->greetings->isActive($voicemail, $greeting),
            'audio_available' => $this->links->greetingPath($greeting, $domain) !== null,
        ];
    }

    private function url(Voicemails $voicemail): string
    {
        return "/api/v1/domains/{$voicemail->domain_uuid}/voicemails/{$voicemail->voicemail_uuid}/greetings";
    }

    private function isUuid(string $value): bool
    {
        return Str::isUuid($value);
    }

    private function operationException(Throwable $e): never
    {
        logger('API voicemail greeting operation error: '.$e->getMessage());
        // Database errors also extend RuntimeException, so match the converter's exception exactly.
        if ($e::class === RuntimeException::class) {
            throw new ApiException(422, 'invalid_request_error', $e->getMessage(), 'audio_processing_failed', 'file');
        }

        throw new ApiException(500, 'api_error', 'The greeting operation failed.', 'internal_error');
    }
}
