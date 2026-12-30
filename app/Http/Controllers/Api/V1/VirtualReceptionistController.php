<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\Api\V1\DeletedResponseData;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreVirtualReceptionistKeyRequest;
use App\Http\Requests\Api\V1\StoreVirtualReceptionistRequest;
use App\Http\Requests\Api\V1\UpdateVirtualReceptionistKeyRequest;
use App\Http\Requests\Api\V1\UpdateVirtualReceptionistRequest;
use App\Models\Domain;
use App\Models\IvrMenuOptions;
use App\Models\IvrMenus;
use App\Services\CallRoutingOptionsService;
use App\Services\VirtualReceptionistService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class VirtualReceptionistController extends Controller
{
    public function __construct(private VirtualReceptionistService $receptionists) {}

    /**
     * List virtual receptionists
     *
     * Returns the virtual receptionists (IVR menus) in the specified domain. Keys are left out here;
     * retrieve one receptionist, or list its keys, to see them.
     *
     * Pagination (cursor-based):
     * - Both `limit` and `starting_after` are optional.
     * - If `limit` is not provided, it defaults to 50.
     * - If `has_more` is true, request the next page by passing `starting_after`
     *   equal to the last item's `ivr_menu_uuid` from the previous response.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_view` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @queryParam limit integer Optional. Number of results to return (min 1, max 100). Defaults to 50. Example: 50
     * @queryParam starting_after string Optional. Return results after this virtual receptionist UUID (cursor). Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     *
     * @response 200 scenario="Success" {
     *   "object": "list",
     *   "url": "/api/v1/domains/4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b/virtual-receptionists",
     *   "has_more": false,
     *   "data": [
     *     {
     *       "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *       "object": "virtual_receptionist",
     *       "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *       "ivr_menu_name": "Main Menu",
     *       "ivr_menu_extension": "9150",
     *       "ivr_menu_enabled": true,
     *       "ivr_menu_description": null,
     *       "ivr_menu_greet_long": "main-menu.wav",
     *       "ivr_menu_timeout": 3,
     *       "repeat_prompt": 3,
     *       "ivr_menu_digit_len": 5,
     *       "ivr_menu_direct_dial": false,
     *       "ivr_menu_pin_set": false,
     *       "ivr_menu_ringback": "${us-ring}",
     *       "ivr_menu_invalid_sound": "ivr/ivr-that_was_an_invalid_entry.wav",
     *       "ivr_menu_exit_sound": "silence_stream://100",
     *       "ivr_menu_cid_prefix": null,
     *       "ivr_menu_exit_action": "voicemails",
     *       "ivr_menu_exit_target": "1001"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid cursor UUID" {"error":{"type":"invalid_request_error","message":"Invalid starting_after UUID.","code":"invalid_request","param":"starting_after"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     */
    public function index(Request $request, string $domain_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $limit = max(1, min(100, (int) $request->input('limit', 50)));
        $startingAfter = (string) $request->input('starting_after', '');

        if ($startingAfter !== '' && ! $this->isUuid($startingAfter)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid starting_after UUID.', 'invalid_request', 'starting_after');
        }

        $rows = $this->receptionists->list($domain->domain_uuid, $limit + 1, $startingAfter ?: null);

        return response()->json([
            'object' => 'list',
            'url' => "/api/v1/domains/{$domain_uuid}/virtual-receptionists",
            'has_more' => $rows->count() > $limit,
            'data' => $rows->take($limit)->map(fn (IvrMenus $ivr) => $this->payload($ivr))->values(),
        ]);
    }

    /**
     * Create a virtual receptionist
     *
     * Creates a virtual receptionist. Fields that are left out get the same defaults as the web form.
     *
     * Add keys afterwards with the keys endpoint. `ivr_menu_timeout` is in seconds.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_add` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     *
     * @response 201 scenario="Created" {
     *   "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *   "object": "virtual_receptionist",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "ivr_menu_name": "Main Menu",
     *   "ivr_menu_extension": "9150",
     *   "ivr_menu_enabled": true,
     *   "ivr_menu_description": null,
     *   "ivr_menu_greet_long": "main-menu.wav",
     *   "ivr_menu_timeout": 3,
     *   "repeat_prompt": 3,
     *   "ivr_menu_digit_len": 5,
     *   "ivr_menu_direct_dial": false,
     *   "ivr_menu_pin_set": false,
     *   "ivr_menu_ringback": "${us-ring}",
     *   "ivr_menu_invalid_sound": "ivr/ivr-that_was_an_invalid_entry.wav",
     *   "ivr_menu_exit_sound": "silence_stream://100",
     *   "ivr_menu_cid_prefix": null,
     *   "ivr_menu_exit_action": "voicemails",
     *   "ivr_menu_exit_target": "1001",
     *   "keys": []
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"ivr_menu_exit_target"}}
     * @response 400 scenario="Limit reached" {"error":{"type":"invalid_request_error","message":"You have reached the maximum number of Virtual Receptionists allowed (5).","code":"invalid_parameter","param":"ivr_menus"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_add"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The virtual receptionist operation failed.","code":"internal_error"}}
     */
    public function store(StoreVirtualReceptionistRequest $request, string $domain_uuid)
    {
        $domain = $this->domain($domain_uuid);

        try {
            $ivr = $this->receptionists->create($domain, $request->validated(), $request->user()?->user_uuid);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()
            ->json($this->payload($ivr, withKeys: true), 201)
            ->header('Location', "/api/v1/domains/{$domain_uuid}/virtual-receptionists/{$ivr->ivr_menu_uuid}");
    }

    /**
     * Retrieve a virtual receptionist
     *
     * Returns one virtual receptionist and its keys.
     *
     * The PIN is never returned. `ivr_menu_pin_set` shows whether there is one. An action is null
     * when it is not set, or when the stored destination no longer exists.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_view` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam ivr_menu_uuid string required The virtual receptionist UUID. Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     *
     * @response 200 scenario="Success" {
     *   "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *   "object": "virtual_receptionist",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "ivr_menu_name": "Main Menu",
     *   "ivr_menu_extension": "9150",
     *   "ivr_menu_enabled": true,
     *   "ivr_menu_description": null,
     *   "ivr_menu_greet_long": "main-menu.wav",
     *   "ivr_menu_timeout": 3,
     *   "repeat_prompt": 3,
     *   "ivr_menu_digit_len": 5,
     *   "ivr_menu_direct_dial": false,
     *   "ivr_menu_pin_set": false,
     *   "ivr_menu_ringback": "${us-ring}",
     *   "ivr_menu_invalid_sound": "ivr/ivr-that_was_an_invalid_entry.wav",
     *   "ivr_menu_exit_sound": "silence_stream://100",
     *   "ivr_menu_cid_prefix": null,
     *   "ivr_menu_exit_action": "voicemails",
     *   "ivr_menu_exit_target": "1001",
     *   "keys": [
     *     {
     *       "ivr_menu_option_uuid": "9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88",
     *       "object": "virtual_receptionist_key",
     *       "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *       "ivr_menu_option_digits": "1",
     *       "ivr_menu_option_action": "ring_groups",
     *       "ivr_menu_option_target": "9000",
     *       "ivr_menu_option_description": "Sales",
     *       "ivr_menu_option_enabled": true
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist UUID.","code":"invalid_request","param":"ivr_menu_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Virtual receptionist not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist not found.","code":"resource_missing","param":"ivr_menu_uuid"}}
     */
    public function show(Request $request, string $domain_uuid, string $ivr_menu_uuid)
    {
        $domain = $this->domain($domain_uuid);

        return response()->json($this->payload($this->receptionist($domain, $ivr_menu_uuid), withKeys: true));
    }

    /**
     * Update a virtual receptionist
     *
     * Updates only the fields that are sent. Change keys with the keys endpoints.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_edit` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam ivr_menu_uuid string required The virtual receptionist UUID. Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     *
     * @response 200 scenario="Updated" {
     *   "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *   "object": "virtual_receptionist",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "ivr_menu_name": "Main Menu",
     *   "ivr_menu_extension": "9150",
     *   "ivr_menu_enabled": true,
     *   "ivr_menu_description": null,
     *   "ivr_menu_greet_long": "main-menu.wav",
     *   "ivr_menu_timeout": 3,
     *   "repeat_prompt": 3,
     *   "ivr_menu_digit_len": 5,
     *   "ivr_menu_direct_dial": false,
     *   "ivr_menu_pin_set": false,
     *   "ivr_menu_ringback": "${us-ring}",
     *   "ivr_menu_invalid_sound": "ivr/ivr-that_was_an_invalid_entry.wav",
     *   "ivr_menu_exit_sound": "silence_stream://100",
     *   "ivr_menu_cid_prefix": null,
     *   "ivr_menu_exit_action": "voicemails",
     *   "ivr_menu_exit_target": "1001",
     *   "keys": [
     *     {
     *       "ivr_menu_option_uuid": "9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88",
     *       "object": "virtual_receptionist_key",
     *       "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *       "ivr_menu_option_digits": "1",
     *       "ivr_menu_option_action": "ring_groups",
     *       "ivr_menu_option_target": "9000",
     *       "ivr_menu_option_description": "Sales",
     *       "ivr_menu_option_enabled": true
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist UUID.","code":"invalid_request","param":"ivr_menu_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"ivr_menu_exit_target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_edit"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Virtual receptionist not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist not found.","code":"resource_missing","param":"ivr_menu_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The virtual receptionist operation failed.","code":"internal_error"}}
     */
    public function update(UpdateVirtualReceptionistRequest $request, string $domain_uuid, string $ivr_menu_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $ivr = $this->receptionist($domain, $ivr_menu_uuid);

        try {
            $ivr = $this->receptionists->update($ivr, $domain, $request->validated(), $request->user()?->user_uuid);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json($this->payload($ivr, withKeys: true));
    }

    /**
     * Delete a virtual receptionist
     *
     * Deletes the virtual receptionist with its keys and dialplan. Other features that route to it are
     * not changed.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_delete` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam ivr_menu_uuid string required The virtual receptionist UUID. Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     *
     * @response 200 scenario="Deleted" {
     *   "uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *   "object": "virtual_receptionist",
     *   "deleted": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist UUID.","code":"invalid_request","param":"ivr_menu_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_delete"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Virtual receptionist not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist not found.","code":"resource_missing","param":"ivr_menu_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The virtual receptionist operation failed.","code":"internal_error"}}
     */
    public function destroy(Request $request, string $domain_uuid, string $ivr_menu_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $ivr = $this->receptionist($domain, $ivr_menu_uuid);

        try {
            $this->receptionists->delete($ivr, $domain);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return $this->deleted($ivr_menu_uuid, 'virtual_receptionist');
    }

    /**
     * List virtual receptionist keys
     *
     * Returns the keys callers can press.
     *
     * Pagination (cursor-based):
     * - Both `limit` and `starting_after` are optional.
     * - If `limit` is not provided, it defaults to 50.
     * - If `has_more` is true, request the next page by passing `starting_after`
     *   equal to the last item's `ivr_menu_option_uuid` from the previous response.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_view` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam ivr_menu_uuid string required The virtual receptionist UUID. Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     * @queryParam limit integer Optional. Number of results to return (min 1, max 100). Defaults to 50. Example: 50
     * @queryParam starting_after string Optional. Return results after this virtual receptionist key UUID (cursor). Example: 9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88
     *
     * @response 200 scenario="Success" {
     *   "object": "list",
     *   "url": "/api/v1/domains/4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b/virtual-receptionists/5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11/keys",
     *   "has_more": false,
     *   "data": [
     *     {
     *       "ivr_menu_option_uuid": "9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88",
     *       "object": "virtual_receptionist_key",
     *       "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *       "ivr_menu_option_digits": "1",
     *       "ivr_menu_option_action": "ring_groups",
     *       "ivr_menu_option_target": "9000",
     *       "ivr_menu_option_description": "Sales",
     *       "ivr_menu_option_enabled": true
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist UUID.","code":"invalid_request","param":"ivr_menu_uuid"}}
     * @response 400 scenario="Invalid cursor UUID" {"error":{"type":"invalid_request_error","message":"Invalid starting_after UUID.","code":"invalid_request","param":"starting_after"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Virtual receptionist not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist not found.","code":"resource_missing","param":"ivr_menu_uuid"}}
     */
    public function indexKeys(Request $request, string $domain_uuid, string $ivr_menu_uuid)
    {
        $ivr = $this->receptionist($this->domain($domain_uuid), $ivr_menu_uuid);
        $limit = max(1, min(100, (int) $request->input('limit', 50)));
        $startingAfter = (string) $request->input('starting_after', '');

        if ($startingAfter !== '' && ! $this->isUuid($startingAfter)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid starting_after UUID.', 'invalid_request', 'starting_after');
        }

        $rows = $this->receptionists->listKeys($ivr, $limit + 1, $startingAfter ?: null);

        return response()->json([
            'object' => 'list',
            'url' => "/api/v1/domains/{$domain_uuid}/virtual-receptionists/{$ivr_menu_uuid}/keys",
            'has_more' => $rows->count() > $limit,
            'data' => $rows->take($limit)->map(fn (IvrMenuOptions $key) => $this->keyPayload($key))->values(),
        ]);
    }

    /**
     * Create a virtual receptionist key
     *
     * Adds a key and the destination callers reach by pressing it.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_edit` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam ivr_menu_uuid string required The virtual receptionist UUID. Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     *
     * @response 201 scenario="Created" {
     *   "ivr_menu_option_uuid": "9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88",
     *   "object": "virtual_receptionist_key",
     *   "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *   "ivr_menu_option_digits": "1",
     *   "ivr_menu_option_action": "ring_groups",
     *   "ivr_menu_option_target": "9000",
     *   "ivr_menu_option_description": "Sales",
     *   "ivr_menu_option_enabled": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist UUID.","code":"invalid_request","param":"ivr_menu_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"ivr_menu_option_target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_edit"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Virtual receptionist not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist not found.","code":"resource_missing","param":"ivr_menu_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The virtual receptionist operation failed.","code":"internal_error"}}
     */
    public function storeKey(StoreVirtualReceptionistKeyRequest $request, string $domain_uuid, string $ivr_menu_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $ivr = $this->receptionist($domain, $ivr_menu_uuid);

        try {
            $key = $this->receptionists->createKey($ivr, $domain, $request->validated());
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()
            ->json($this->keyPayload($key), 201)
            ->header('Location', "/api/v1/domains/{$domain_uuid}/virtual-receptionists/{$ivr_menu_uuid}/keys/{$key->ivr_menu_option_uuid}");
    }

    /**
     * Retrieve a virtual receptionist key
     *
     * Returns one key.
     *
     * The action is null when the key runs something other than a routing destination, or when the
     * stored destination no longer exists.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_view` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam ivr_menu_uuid string required The virtual receptionist UUID. Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     * @urlParam ivr_menu_option_uuid string required The virtual receptionist key UUID. Example: 9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88
     *
     * @response 200 scenario="Success" {
     *   "ivr_menu_option_uuid": "9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88",
     *   "object": "virtual_receptionist_key",
     *   "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *   "ivr_menu_option_digits": "1",
     *   "ivr_menu_option_action": "ring_groups",
     *   "ivr_menu_option_target": "9000",
     *   "ivr_menu_option_description": "Sales",
     *   "ivr_menu_option_enabled": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist UUID.","code":"invalid_request","param":"ivr_menu_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist key UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist key UUID.","code":"invalid_request","param":"ivr_menu_option_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Virtual receptionist not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist not found.","code":"resource_missing","param":"ivr_menu_uuid"}}
     * @response 404 scenario="Virtual receptionist key not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist key not found.","code":"resource_missing","param":"ivr_menu_option_uuid"}}
     */
    public function showKey(Request $request, string $domain_uuid, string $ivr_menu_uuid, string $ivr_menu_option_uuid)
    {
        $ivr = $this->receptionist($this->domain($domain_uuid), $ivr_menu_uuid);

        return response()->json($this->keyPayload($this->key($ivr, $ivr_menu_option_uuid)));
    }

    /**
     * Update a virtual receptionist key
     *
     * Updates only the fields that are sent.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_edit` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam ivr_menu_uuid string required The virtual receptionist UUID. Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     * @urlParam ivr_menu_option_uuid string required The virtual receptionist key UUID. Example: 9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88
     *
     * @response 200 scenario="Updated" {
     *   "ivr_menu_option_uuid": "9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88",
     *   "object": "virtual_receptionist_key",
     *   "ivr_menu_uuid": "5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11",
     *   "ivr_menu_option_digits": "1",
     *   "ivr_menu_option_action": "ring_groups",
     *   "ivr_menu_option_target": "9000",
     *   "ivr_menu_option_description": "Sales",
     *   "ivr_menu_option_enabled": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist UUID.","code":"invalid_request","param":"ivr_menu_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist key UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist key UUID.","code":"invalid_request","param":"ivr_menu_option_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"ivr_menu_option_target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_edit"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Virtual receptionist not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist not found.","code":"resource_missing","param":"ivr_menu_uuid"}}
     * @response 404 scenario="Virtual receptionist key not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist key not found.","code":"resource_missing","param":"ivr_menu_option_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The virtual receptionist operation failed.","code":"internal_error"}}
     */
    public function updateKey(UpdateVirtualReceptionistKeyRequest $request, string $domain_uuid, string $ivr_menu_uuid, string $ivr_menu_option_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $ivr = $this->receptionist($domain, $ivr_menu_uuid);
        $key = $this->key($ivr, $ivr_menu_option_uuid);

        try {
            $key = $this->receptionists->updateKey($key, $ivr, $domain, $request->validated());
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json($this->keyPayload($key));
    }

    /**
     * Delete a virtual receptionist key
     *
     * Removes one key. The destination it routes to is not changed.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `ivr_menu_edit` permission.
     *
     * @group Virtual Receptionists
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam ivr_menu_uuid string required The virtual receptionist UUID. Example: 5d1c7e0a-3c52-4a51-9d0b-2f6c0c7f8a11
     * @urlParam ivr_menu_option_uuid string required The virtual receptionist key UUID. Example: 9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88
     *
     * @response 200 scenario="Deleted" {
     *   "uuid": "9a2e4b6c-7d18-4c3f-8e5a-1b0d2f4a6c88",
     *   "object": "virtual_receptionist_key",
     *   "deleted": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist UUID.","code":"invalid_request","param":"ivr_menu_uuid"}}
     * @response 400 scenario="Invalid virtual receptionist key UUID" {"error":{"type":"invalid_request_error","message":"Invalid virtual receptionist key UUID.","code":"invalid_request","param":"ivr_menu_option_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"ivr_menu_edit"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Virtual receptionist not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist not found.","code":"resource_missing","param":"ivr_menu_uuid"}}
     * @response 404 scenario="Virtual receptionist key not found" {"error":{"type":"invalid_request_error","message":"Virtual receptionist key not found.","code":"resource_missing","param":"ivr_menu_option_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The virtual receptionist operation failed.","code":"internal_error"}}
     */
    public function destroyKey(Request $request, string $domain_uuid, string $ivr_menu_uuid, string $ivr_menu_option_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $ivr = $this->receptionist($domain, $ivr_menu_uuid);
        $key = $this->key($ivr, $ivr_menu_option_uuid);

        try {
            $this->receptionists->deleteKey($key, $ivr, $domain);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return $this->deleted($ivr_menu_option_uuid, 'virtual_receptionist_key');
    }

    private function domain(string $domainUuid): Domain
    {
        if (! $this->isUuid($domainUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid domain UUID.', 'invalid_request', 'domain_uuid');
        }

        return Domain::query()->whereKey($domainUuid)->first()
            ?? throw new ApiException(404, 'invalid_request_error', 'Domain not found.', 'resource_missing', 'domain_uuid');
    }

    private function receptionist(Domain $domain, string $ivrMenuUuid): IvrMenus
    {
        if (! $this->isUuid($ivrMenuUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid virtual receptionist UUID.', 'invalid_request', 'ivr_menu_uuid');
        }

        return $this->receptionists->find($domain->domain_uuid, $ivrMenuUuid)
            ?? throw new ApiException(404, 'invalid_request_error', 'Virtual receptionist not found.', 'resource_missing', 'ivr_menu_uuid');
    }

    private function key(IvrMenus $ivr, string $optionUuid): IvrMenuOptions
    {
        if (! $this->isUuid($optionUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid virtual receptionist key UUID.', 'invalid_request', 'ivr_menu_option_uuid');
        }

        return $this->receptionists->findKey($ivr, $optionUuid)
            ?? throw new ApiException(404, 'invalid_request_error', 'Virtual receptionist key not found.', 'resource_missing', 'ivr_menu_option_uuid');
    }

    private function payload(IvrMenus $ivr, bool $withKeys = false): array
    {
        $payload = [
            'ivr_menu_uuid' => (string) $ivr->ivr_menu_uuid,
            'object' => 'virtual_receptionist',
            'domain_uuid' => (string) $ivr->domain_uuid,
            'ivr_menu_name' => (string) $ivr->ivr_menu_name,
            'ivr_menu_extension' => (string) $ivr->ivr_menu_extension,
            'ivr_menu_enabled' => $ivr->ivr_menu_enabled === 'true',
            'ivr_menu_description' => $ivr->ivr_menu_description,
            'ivr_menu_greet_long' => $ivr->ivr_menu_greet_long,
            // Stored in milliseconds.
            'ivr_menu_timeout' => $ivr->ivr_menu_timeout === null ? null : (int) $ivr->ivr_menu_timeout / 1000,
            'repeat_prompt' => $ivr->ivr_menu_max_timeouts === null ? null : (int) $ivr->ivr_menu_max_timeouts,
            'ivr_menu_digit_len' => $ivr->ivr_menu_digit_len === null ? null : (int) $ivr->ivr_menu_digit_len,
            'ivr_menu_direct_dial' => $ivr->ivr_menu_direct_dial === 'true',
            'ivr_menu_pin_set' => filled($ivr->ivr_menu_pin_number),
            'ivr_menu_ringback' => $ivr->ivr_menu_ringback,
            'ivr_menu_invalid_sound' => $ivr->ivr_menu_invalid_sound,
            'ivr_menu_exit_sound' => $ivr->ivr_menu_exit_sound,
            'ivr_menu_cid_prefix' => $ivr->ivr_menu_cid_prefix,
            'ivr_menu_exit_action' => $ivr->exit_action,
            'ivr_menu_exit_target' => $this->target($ivr->exit_action, $ivr->exit_target_extension),
        ];

        if ($withKeys) {
            $payload['keys'] = $this->receptionists->listKeys($ivr)
                ->sortBy('ivr_menu_option_digits', SORT_NATURAL)
                ->map(fn (IvrMenuOptions $key) => $this->keyPayload($key))
                ->values();
        }

        return $payload;
    }

    private function keyPayload(IvrMenuOptions $key): array
    {
        return [
            'ivr_menu_option_uuid' => (string) $key->ivr_menu_option_uuid,
            'object' => 'virtual_receptionist_key',
            'ivr_menu_uuid' => (string) $key->ivr_menu_uuid,
            'ivr_menu_option_digits' => (string) $key->ivr_menu_option_digits,
            'ivr_menu_option_action' => $key->key_type,
            'ivr_menu_option_target' => $this->target($key->key_type, $key->key_extension),
            'ivr_menu_option_description' => $key->ivr_menu_option_description,
            'ivr_menu_option_enabled' => filter_var($key->ivr_menu_option_enabled, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    private function target(?string $action, ?string $target): ?string
    {
        return $action && CallRoutingOptionsService::requiresTarget($action) ? $target : null;
    }

    private function deleted(string $uuid, string $object)
    {
        return response()->json(DeletedResponseData::from([
            'uuid' => $uuid,
            'object' => $object,
            'deleted' => true,
        ])->toArray());
    }

    private function isUuid(string $value): bool
    {
        return Str::isUuid($value);
    }

    private function operationException(Throwable $e): never
    {
        if ($e instanceof ValidationException) {
            throw $e;
        }

        logger('API virtual receptionist operation error: '.$e->getMessage());
        throw new ApiException(500, 'api_error', 'The virtual receptionist operation failed.', 'internal_error');
    }
}
