<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\Api\V1\DeletedResponseData;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCallFlowRequest;
use App\Http\Requests\Api\V1\UpdateCallFlowRequest;
use App\Models\CallFlows;
use App\Models\Domain;
use App\Services\CallFlowService;
use App\Services\CallRoutingOptionsService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CallFlowController extends Controller
{
    public function __construct(private CallFlowService $callFlows) {}

    /**
     * List call flows
     *
     * Returns the call flow switches in the specified domain.
     *
     * Pagination (cursor-based):
     * - Both `limit` and `starting_after` are optional.
     * - If `limit` is not provided, it defaults to 50.
     * - If `has_more` is true, request the next page by passing `starting_after`
     *   equal to the last item's `call_flow_uuid` from the previous response.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `call_flow_view` permission.
     *
     * @group Call Flows
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @queryParam limit integer Optional. Number of results to return (min 1, max 100). Defaults to 50. Example: 50
     * @queryParam starting_after string Optional. Return results after this call flow UUID (cursor). Example: 7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10
     *
     * @response 200 scenario="Success" {
     *   "object": "list",
     *   "url": "/api/v1/domains/4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b/call-flows",
     *   "has_more": false,
     *   "data": [
     *     {
     *       "call_flow_uuid": "7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10",
     *       "object": "call_flow",
     *       "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *       "call_flow_name": "Night Mode",
     *       "call_flow_extension": "9250",
     *       "call_flow_feature_code": "*9250",
     *       "call_flow_status": true,
     *       "call_flow_pin_set": false,
     *       "call_flow_label": "Open",
     *       "call_flow_sound": null,
     *       "call_flow_action": "ring_groups",
     *       "call_flow_target": "9000",
     *       "call_flow_alternate_label": "Closed",
     *       "call_flow_alternate_sound": null,
     *       "call_flow_alternate_action": "voicemails",
     *       "call_flow_alternate_target": "1001",
     *       "call_flow_group": null,
     *       "call_flow_enabled": true,
     *       "call_flow_description": "Switches reception to voicemail"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid cursor UUID" {"error":{"type":"invalid_request_error","message":"Invalid starting_after UUID.","code":"invalid_request","param":"starting_after"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"call_flow_view"}}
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

        $rows = $this->callFlows->list($domain->domain_uuid, $limit + 1, $startingAfter ?: null);

        return response()->json([
            'object' => 'list',
            'url' => "/api/v1/domains/{$domain_uuid}/call-flows",
            'has_more' => $rows->count() > $limit,
            'data' => $rows->take($limit)->map(fn (CallFlows $callFlow) => $this->payload($callFlow))->values(),
        ]);
    }

    /**
     * Create a call flow
     *
     * Creates a call flow switch with a default destination and an optional alternate one.
     *
     * `call_flow_status` selects the route in use: `true` for the default destination and
     * `false` for the alternate one.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `call_flow_add` permission.
     *
     * @group Call Flows
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     *
     * @response 201 scenario="Created" {
     *   "call_flow_uuid": "7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10",
     *   "object": "call_flow",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "call_flow_name": "Night Mode",
     *   "call_flow_extension": "9250",
     *   "call_flow_feature_code": "*9250",
     *   "call_flow_status": true,
     *   "call_flow_pin_set": false,
     *   "call_flow_label": "Open",
     *   "call_flow_sound": null,
     *   "call_flow_action": "ring_groups",
     *   "call_flow_target": "9000",
     *   "call_flow_alternate_label": "Closed",
     *   "call_flow_alternate_sound": null,
     *   "call_flow_alternate_action": "voicemails",
     *   "call_flow_alternate_target": "1001",
     *   "call_flow_group": null,
     *   "call_flow_enabled": true,
     *   "call_flow_description": "Switches reception to voicemail"
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"call_flow_target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"call_flow_add"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The call flow operation failed.","code":"internal_error"}}
     */
    public function store(StoreCallFlowRequest $request, string $domain_uuid)
    {
        $domain = $this->domain($domain_uuid);

        try {
            $callFlow = $this->callFlows->create($domain, $request->validated());
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()
            ->json($this->payload($callFlow), 201)
            ->header('Location', "/api/v1/domains/{$domain_uuid}/call-flows/{$callFlow->call_flow_uuid}");
    }

    /**
     * Retrieve a call flow
     *
     * Returns one call flow switch, including which route it is using now.
     *
     * The PIN is never returned. `call_flow_pin_set` shows whether there is one. An action is
     * null when the stored destination no longer exists.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `call_flow_view` permission.
     *
     * @group Call Flows
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam call_flow_uuid string required The call flow UUID. Example: 7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10
     *
     * @response 200 scenario="Success" {
     *   "call_flow_uuid": "7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10",
     *   "object": "call_flow",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "call_flow_name": "Night Mode",
     *   "call_flow_extension": "9250",
     *   "call_flow_feature_code": "*9250",
     *   "call_flow_status": true,
     *   "call_flow_pin_set": false,
     *   "call_flow_label": "Open",
     *   "call_flow_sound": null,
     *   "call_flow_action": "ring_groups",
     *   "call_flow_target": "9000",
     *   "call_flow_alternate_label": "Closed",
     *   "call_flow_alternate_sound": null,
     *   "call_flow_alternate_action": "voicemails",
     *   "call_flow_alternate_target": "1001",
     *   "call_flow_group": null,
     *   "call_flow_enabled": true,
     *   "call_flow_description": "Switches reception to voicemail"
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid call flow UUID" {"error":{"type":"invalid_request_error","message":"Invalid call flow UUID.","code":"invalid_request","param":"call_flow_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"call_flow_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Call flow not found" {"error":{"type":"invalid_request_error","message":"Call flow not found.","code":"resource_missing","param":"call_flow_uuid"}}
     */
    public function show(Request $request, string $domain_uuid, string $call_flow_uuid)
    {
        $domain = $this->domain($domain_uuid);

        return response()->json($this->payload($this->callFlow($domain, $call_flow_uuid)));
    }

    /**
     * Update a call flow
     *
     * Updates only the fields that are sent.
     *
     * To switch the call flow, send `call_flow_status` on its own: `false` turns the alternate
     * route on and `true` returns to the default route. Phones that watch the call flow are
     * updated. When a call flow in a group moves to its alternate route, the others in that
     * group return to their default route.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `call_flow_edit` permission.
     *
     * @group Call Flows
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam call_flow_uuid string required The call flow UUID. Example: 7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10
     *
     * @response 200 scenario="Updated" {
     *   "call_flow_uuid": "7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10",
     *   "object": "call_flow",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "call_flow_name": "Night Mode",
     *   "call_flow_extension": "9250",
     *   "call_flow_feature_code": "*9250",
     *   "call_flow_status": false,
     *   "call_flow_pin_set": false,
     *   "call_flow_label": "Open",
     *   "call_flow_sound": null,
     *   "call_flow_action": "ring_groups",
     *   "call_flow_target": "9000",
     *   "call_flow_alternate_label": "Closed",
     *   "call_flow_alternate_sound": null,
     *   "call_flow_alternate_action": "voicemails",
     *   "call_flow_alternate_target": "1001",
     *   "call_flow_group": null,
     *   "call_flow_enabled": true,
     *   "call_flow_description": "Switches reception to voicemail"
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid call flow UUID" {"error":{"type":"invalid_request_error","message":"Invalid call flow UUID.","code":"invalid_request","param":"call_flow_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"call_flow_target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"call_flow_edit"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Call flow not found" {"error":{"type":"invalid_request_error","message":"Call flow not found.","code":"resource_missing","param":"call_flow_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The call flow operation failed.","code":"internal_error"}}
     */
    public function update(UpdateCallFlowRequest $request, string $domain_uuid, string $call_flow_uuid)
    {
        $domain = $this->domain($domain_uuid);
        $callFlow = $this->callFlow($domain, $call_flow_uuid);

        try {
            $callFlow = $this->callFlows->update($callFlow, $domain, $request->validated());
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json($this->payload($callFlow));
    }

    /**
     * Delete a call flow
     *
     * Deletes the call flow and its dialplan. Other features that route to it are not changed.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `call_flow_delete` permission.
     *
     * @group Call Flows
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam call_flow_uuid string required The call flow UUID. Example: 7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10
     *
     * @response 200 scenario="Deleted" {
     *   "uuid": "7b0f3f5e-1d5c-4a0f-9a37-6b8d2c1e4f10",
     *   "object": "call_flow",
     *   "deleted": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid call flow UUID" {"error":{"type":"invalid_request_error","message":"Invalid call flow UUID.","code":"invalid_request","param":"call_flow_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"call_flow_delete"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Call flow not found" {"error":{"type":"invalid_request_error","message":"Call flow not found.","code":"resource_missing","param":"call_flow_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The call flow operation failed.","code":"internal_error"}}
     */
    public function destroy(Request $request, string $domain_uuid, string $call_flow_uuid)
    {
        $callFlow = $this->callFlow($this->domain($domain_uuid), $call_flow_uuid);

        try {
            $this->callFlows->delete($callFlow);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json(DeletedResponseData::from([
            'uuid' => $call_flow_uuid,
            'object' => 'call_flow',
            'deleted' => true,
        ])->toArray());
    }

    private function domain(string $domainUuid): Domain
    {
        if (! $this->isUuid($domainUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid domain UUID.', 'invalid_request', 'domain_uuid');
        }

        return Domain::query()->whereKey($domainUuid)->first()
            ?? throw new ApiException(404, 'invalid_request_error', 'Domain not found.', 'resource_missing', 'domain_uuid');
    }

    private function callFlow(Domain $domain, string $callFlowUuid): CallFlows
    {
        if (! $this->isUuid($callFlowUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid call flow UUID.', 'invalid_request', 'call_flow_uuid');
        }

        return $this->callFlows->find($domain->domain_uuid, $callFlowUuid)
            ?? throw new ApiException(404, 'invalid_request_error', 'Call flow not found.', 'resource_missing', 'call_flow_uuid');
    }

    private function payload(CallFlows $callFlow): array
    {
        return [
            'call_flow_uuid' => (string) $callFlow->call_flow_uuid,
            'object' => 'call_flow',
            'domain_uuid' => (string) $callFlow->domain_uuid,
            'call_flow_name' => (string) $callFlow->call_flow_name,
            'call_flow_extension' => (string) $callFlow->call_flow_extension,
            'call_flow_feature_code' => $callFlow->call_flow_feature_code,
            // Anything except 'false' plays the default route, as in the call flow script.
            'call_flow_status' => $callFlow->call_flow_status !== 'false',
            'call_flow_pin_set' => filled($callFlow->call_flow_pin_number),
            'call_flow_label' => $callFlow->call_flow_label,
            'call_flow_sound' => $callFlow->call_flow_sound,
            ...$this->route('call_flow', $callFlow->call_flow_action, $callFlow->call_flow_target_extension),
            'call_flow_alternate_label' => $callFlow->call_flow_alternate_label,
            'call_flow_alternate_sound' => $callFlow->call_flow_alternate_sound,
            ...$this->route('call_flow_alternate', $callFlow->call_flow_alternate_action, $callFlow->call_flow_alternate_target_extension),
            'call_flow_group' => $callFlow->call_flow_group,
            'call_flow_enabled' => $callFlow->call_flow_enabled === 'true',
            'call_flow_description' => $callFlow->call_flow_description,
        ];
    }

    private function route(string $prefix, ?string $action, ?string $target): array
    {
        return [
            "{$prefix}_action" => $action,
            "{$prefix}_target" => $action && CallRoutingOptionsService::requiresTarget($action) ? $target : null,
        ];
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

        logger('API call flow operation error: '.$e->getMessage());
        throw new ApiException(500, 'api_error', 'The call flow operation failed.', 'internal_error');
    }
}
