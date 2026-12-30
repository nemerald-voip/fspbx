<?php

namespace App\Http\Controllers\Api\V1;

use App\Data\Api\V1\DeletedResponseData;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBusinessHoursHolidayRequest;
use App\Http\Requests\Api\V1\StoreBusinessHoursRequest;
use App\Http\Requests\Api\V1\UpdateBusinessHoursHolidayRequest;
use App\Http\Requests\Api\V1\UpdateBusinessHoursRequest;
use App\Models\BusinessHour;
use App\Models\BusinessHourHoliday;
use App\Models\BusinessHourPeriod;
use App\Models\Domain;
use App\Services\BusinessHoursService;
use App\Services\CallRoutingOptionsService;
use App\Services\HolidayCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BusinessHoursController extends Controller
{
    public function __construct(private BusinessHoursService $businessHours) {}

    /**
     * List business hours
     *
     * Returns the business hours in the specified domain. Opening periods are left out here; retrieve one
     * set of business hours to see them.
     *
     * Pagination (cursor-based):
     * - Both `limit` and `starting_after` are optional.
     * - If `limit` is not provided, it defaults to 50.
     * - If `has_more` is true, request the next page by passing `starting_after`
     *   equal to the last item's `business_hour_uuid` from the previous response.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_list_view` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @queryParam limit integer Optional. Number of results to return (min 1, max 100). Defaults to 50. Example: 50
     * @queryParam starting_after string Optional. Return results after this business hours UUID (cursor). Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     *
     * @response 200 scenario="Success" {
     *   "object": "list",
     *   "url": "/api/v1/domains/4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b/business-hours",
     *   "has_more": false,
     *   "data": [
     *     {
     *       "business_hour_uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *       "object": "business_hours",
     *       "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *       "name": "Office Hours",
     *       "extension": "9200",
     *       "timezone": "America/Los_Angeles",
     *       "description": null,
     *       "enabled": true,
     *       "after_hours_action": "voicemails",
     *       "after_hours_target": "1001"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid cursor UUID" {"error":{"type":"invalid_request_error","message":"Invalid starting_after UUID.","code":"invalid_request","param":"starting_after"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_list_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     */
    public function index(Request $request, string $domain_uuid)
    {
        $domain = $this->domain($domain_uuid);
        [$limit, $startingAfter] = $this->cursor($request);
        $rows = $this->businessHours->list($domain->domain_uuid, $limit + 1, $startingAfter);

        return response()->json([
            'object' => 'list',
            'url' => "/api/v1/domains/{$domain_uuid}/business-hours",
            'has_more' => $rows->count() > $limit,
            'data' => $rows->take($limit)->map(fn (BusinessHour $businessHour) => $this->payload($businessHour))->values(),
        ]);
    }

    /**
     * Create business hours
     *
     * Creates business hours with their weekly opening periods.
     *
     * A call goes to the destination of the first match: a holiday, then an opening period, then
     * `after_hours_action`. Send one period for each day and time span. `day_of_week` runs from
     * 1 (Sunday) to 7 (Saturday).
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_create` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     *
     * @response 201 scenario="Created" {
     *   "business_hour_uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *   "object": "business_hours",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "name": "Office Hours",
     *   "extension": "9200",
     *   "timezone": "America/Los_Angeles",
     *   "description": null,
     *   "enabled": true,
     *   "after_hours_action": "voicemails",
     *   "after_hours_target": "1001",
     *   "periods": [
     *     {
     *       "day_of_week": 2,
     *       "start_time": "09:00",
     *       "end_time": "17:00",
     *       "action": "ring_groups",
     *       "target": "9000"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"after_hours_target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_create"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The business hours operation failed.","code":"internal_error"}}
     */
    public function store(StoreBusinessHoursRequest $request, string $domain_uuid)
    {
        $domain = $this->domain($domain_uuid);

        try {
            $businessHour = $this->businessHours->create($domain, $request->validated());
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()
            ->json($this->payload($businessHour, withPeriods: true), 201)
            ->header('Location', "/api/v1/domains/{$domain_uuid}/business-hours/{$businessHour->uuid}");
    }

    /**
     * Retrieve business hours
     *
     * Returns one set of business hours with its opening periods.
     *
     * A target is null when its action does not need one, or when the stored destination no longer
     * exists.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_list_view` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam business_hour_uuid string required The business hours UUID. Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     *
     * @response 200 scenario="Success" {
     *   "business_hour_uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *   "object": "business_hours",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "name": "Office Hours",
     *   "extension": "9200",
     *   "timezone": "America/Los_Angeles",
     *   "description": null,
     *   "enabled": true,
     *   "after_hours_action": "voicemails",
     *   "after_hours_target": "1001",
     *   "periods": [
     *     {
     *       "day_of_week": 2,
     *       "start_time": "09:00",
     *       "end_time": "17:00",
     *       "action": "ring_groups",
     *       "target": "9000"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid business hours UUID" {"error":{"type":"invalid_request_error","message":"Invalid business hours UUID.","code":"invalid_request","param":"business_hour_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_list_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Business hours not found" {"error":{"type":"invalid_request_error","message":"Business hours not found.","code":"resource_missing","param":"business_hour_uuid"}}
     */
    public function show(Request $request, string $domain_uuid, string $business_hour_uuid)
    {
        $businessHour = $this->businessHour($this->domain($domain_uuid), $business_hour_uuid);

        return response()->json($this->payload($businessHour, withPeriods: true));
    }

    /**
     * Update business hours
     *
     * Updates only the fields that are sent.
     *
     * `periods` replaces every opening period. Leave it out to keep them, or send an empty list to
     * remove them all.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_update` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam business_hour_uuid string required The business hours UUID. Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     *
     * @response 200 scenario="Updated" {
     *   "business_hour_uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *   "object": "business_hours",
     *   "domain_uuid": "4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b",
     *   "name": "Office Hours",
     *   "extension": "9200",
     *   "timezone": "America/Los_Angeles",
     *   "description": null,
     *   "enabled": true,
     *   "after_hours_action": "voicemails",
     *   "after_hours_target": "1001",
     *   "periods": [
     *     {
     *       "day_of_week": 2,
     *       "start_time": "09:00",
     *       "end_time": "17:00",
     *       "action": "ring_groups",
     *       "target": "9000"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid business hours UUID" {"error":{"type":"invalid_request_error","message":"Invalid business hours UUID.","code":"invalid_request","param":"business_hour_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"after_hours_target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_update"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Business hours not found" {"error":{"type":"invalid_request_error","message":"Business hours not found.","code":"resource_missing","param":"business_hour_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The business hours operation failed.","code":"internal_error"}}
     */
    public function update(UpdateBusinessHoursRequest $request, string $domain_uuid, string $business_hour_uuid)
    {
        $businessHour = $this->businessHour($this->domain($domain_uuid), $business_hour_uuid);

        try {
            $businessHour = $this->businessHours->update($businessHour, $request->validated());
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json($this->payload($businessHour, withPeriods: true));
    }

    /**
     * Delete business hours
     *
     * Deletes the business hours with their opening periods, holidays and dialplan. Other features that
     * route to them are not changed.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_delete` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam business_hour_uuid string required The business hours UUID. Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     *
     * @response 200 scenario="Deleted" {
     *   "uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *   "object": "business_hours",
     *   "deleted": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid business hours UUID" {"error":{"type":"invalid_request_error","message":"Invalid business hours UUID.","code":"invalid_request","param":"business_hour_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_delete"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Business hours not found" {"error":{"type":"invalid_request_error","message":"Business hours not found.","code":"resource_missing","param":"business_hour_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The business hours operation failed.","code":"internal_error"}}
     */
    public function destroy(Request $request, string $domain_uuid, string $business_hour_uuid)
    {
        $businessHour = $this->businessHour($this->domain($domain_uuid), $business_hour_uuid);

        try {
            $this->businessHours->delete($businessHour);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return $this->deleted($business_hour_uuid, 'business_hours');
    }

    /**
     * List holidays
     *
     * Returns the holidays of one set of business hours.
     *
     * Pagination (cursor-based):
     * - Both `limit` and `starting_after` are optional.
     * - If `limit` is not provided, it defaults to 50.
     * - If `has_more` is true, request the next page by passing `starting_after`
     *   equal to the last item's `holiday_uuid` from the previous response.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_holidays_list_view` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam business_hour_uuid string required The business hours UUID. Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     * @queryParam limit integer Optional. Number of results to return (min 1, max 100). Defaults to 50. Example: 50
     * @queryParam starting_after string Optional. Return results after this holiday UUID (cursor). Example: c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21
     *
     * @response 200 scenario="Success" {
     *   "object": "list",
     *   "url": "/api/v1/domains/4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b/business-hours/3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34/holidays",
     *   "has_more": false,
     *   "data": [
     *     {
     *       "holiday_uuid": "c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21",
     *       "object": "business_hours_holiday",
     *       "business_hour_uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *       "holiday_type": "single_date",
     *       "description": "Staff day",
     *       "country": null,
     *       "region": null,
     *       "mode": null,
     *       "holiday_ids": [],
     *       "start_date": "2027-03-12",
     *       "end_date": "2027-03-12",
     *       "start_time": null,
     *       "end_time": null,
     *       "mon": null,
     *       "mday": null,
     *       "wday": null,
     *       "mweek": null,
     *       "week": null,
     *       "action": "voicemails",
     *       "target": "1001"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid business hours UUID" {"error":{"type":"invalid_request_error","message":"Invalid business hours UUID.","code":"invalid_request","param":"business_hour_uuid"}}
     * @response 400 scenario="Invalid cursor UUID" {"error":{"type":"invalid_request_error","message":"Invalid starting_after UUID.","code":"invalid_request","param":"starting_after"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_holidays_list_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Business hours not found" {"error":{"type":"invalid_request_error","message":"Business hours not found.","code":"resource_missing","param":"business_hour_uuid"}}
     */
    public function indexHolidays(Request $request, string $domain_uuid, string $business_hour_uuid)
    {
        $businessHour = $this->businessHour($this->domain($domain_uuid), $business_hour_uuid);
        [$limit, $startingAfter] = $this->cursor($request);
        $rows = $this->businessHours->listHolidays($businessHour, $limit + 1, $startingAfter);

        return response()->json([
            'object' => 'list',
            'url' => "/api/v1/domains/{$domain_uuid}/business-hours/{$business_hour_uuid}/holidays",
            'has_more' => $rows->count() > $limit,
            'data' => $rows->take($limit)->map(fn (BusinessHourHoliday $holiday) => $this->holidayPayload($holiday, $businessHour))->values(),
        ]);
    }

    /**
     * Create a holiday
     *
     * Adds a holiday, which takes priority over the opening periods.
     *
     * The fields that apply depend on `holiday_type`. Others are ignored.
     * - `single_date`: `start_date`.
     * - `date_range`: `start_date` and `end_date`, up to 366 days.
     * - `recurring_pattern`: any of `mon`, `mday`, `wday`, `mweek` and `week`.
     * - `us_holiday`, `ca_holiday`, `uk_holiday`: `mon` with `mday`, or `mon` with `wday` and `mweek`.
     * - `public_holiday_calendar`: `country`, `region`, `mode` and `holiday_ids`. The values come from the
     *   holiday calendar endpoints. The description is set from the calendar.
     *
     * All types except `public_holiday_calendar` also accept `start_time` and `end_time`.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_holidays_create` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam business_hour_uuid string required The business hours UUID. Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     *
     * @response 201 scenario="Created" {
     *   "holiday_uuid": "c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21",
     *   "object": "business_hours_holiday",
     *   "business_hour_uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *   "holiday_type": "single_date",
     *   "description": "Staff day",
     *   "country": null,
     *   "region": null,
     *   "mode": null,
     *   "holiday_ids": [],
     *   "start_date": "2027-03-12",
     *   "end_date": "2027-03-12",
     *   "start_time": null,
     *   "end_time": null,
     *   "mon": null,
     *   "mday": null,
     *   "wday": null,
     *   "mweek": null,
     *   "week": null,
     *   "action": "voicemails",
     *   "target": "1001"
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid business hours UUID" {"error":{"type":"invalid_request_error","message":"Invalid business hours UUID.","code":"invalid_request","param":"business_hour_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_holidays_create"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Business hours not found" {"error":{"type":"invalid_request_error","message":"Business hours not found.","code":"resource_missing","param":"business_hour_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The business hours operation failed.","code":"internal_error"}}
     */
    public function storeHoliday(StoreBusinessHoursHolidayRequest $request, string $domain_uuid, string $business_hour_uuid)
    {
        $businessHour = $this->businessHour($this->domain($domain_uuid), $business_hour_uuid);

        try {
            $holiday = $this->businessHours->createHoliday($businessHour, $request->validated());
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()
            ->json($this->holidayPayload($holiday, $businessHour), 201)
            ->header('Location', "/api/v1/domains/{$domain_uuid}/business-hours/{$business_hour_uuid}/holidays/{$holiday->uuid}");
    }

    /**
     * Retrieve a holiday
     *
     * Returns one holiday.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_holidays_list_view` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam business_hour_uuid string required The business hours UUID. Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     * @urlParam holiday_uuid string required The holiday UUID. Example: c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21
     *
     * @response 200 scenario="Success" {
     *   "holiday_uuid": "c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21",
     *   "object": "business_hours_holiday",
     *   "business_hour_uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *   "holiday_type": "single_date",
     *   "description": "Staff day",
     *   "country": null,
     *   "region": null,
     *   "mode": null,
     *   "holiday_ids": [],
     *   "start_date": "2027-03-12",
     *   "end_date": "2027-03-12",
     *   "start_time": null,
     *   "end_time": null,
     *   "mon": null,
     *   "mday": null,
     *   "wday": null,
     *   "mweek": null,
     *   "week": null,
     *   "action": "voicemails",
     *   "target": "1001"
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid business hours UUID" {"error":{"type":"invalid_request_error","message":"Invalid business hours UUID.","code":"invalid_request","param":"business_hour_uuid"}}
     * @response 400 scenario="Invalid holiday UUID" {"error":{"type":"invalid_request_error","message":"Invalid holiday UUID.","code":"invalid_request","param":"holiday_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_holidays_list_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Business hours not found" {"error":{"type":"invalid_request_error","message":"Business hours not found.","code":"resource_missing","param":"business_hour_uuid"}}
     * @response 404 scenario="Holiday not found" {"error":{"type":"invalid_request_error","message":"Holiday not found.","code":"resource_missing","param":"holiday_uuid"}}
     */
    public function showHoliday(Request $request, string $domain_uuid, string $business_hour_uuid, string $holiday_uuid)
    {
        $businessHour = $this->businessHour($this->domain($domain_uuid), $business_hour_uuid);

        return response()->json($this->holidayPayload($this->holiday($businessHour, $holiday_uuid), $businessHour));
    }

    /**
     * Update a holiday
     *
     * Updates only the fields that are sent. The result must still be a complete holiday.
     *
     * When `holiday_type` changes, the date fields of the old type are cleared, so send the ones the
     * new type needs.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_holidays_update` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam business_hour_uuid string required The business hours UUID. Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     * @urlParam holiday_uuid string required The holiday UUID. Example: c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21
     *
     * @response 200 scenario="Updated" {
     *   "holiday_uuid": "c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21",
     *   "object": "business_hours_holiday",
     *   "business_hour_uuid": "3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34",
     *   "holiday_type": "single_date",
     *   "description": "Staff day",
     *   "country": null,
     *   "region": null,
     *   "mode": null,
     *   "holiday_ids": [],
     *   "start_date": "2027-03-12",
     *   "end_date": "2027-03-12",
     *   "start_time": null,
     *   "end_time": null,
     *   "mon": null,
     *   "mday": null,
     *   "wday": null,
     *   "mweek": null,
     *   "week": null,
     *   "action": "voicemails",
     *   "target": "1001"
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid business hours UUID" {"error":{"type":"invalid_request_error","message":"Invalid business hours UUID.","code":"invalid_request","param":"business_hour_uuid"}}
     * @response 400 scenario="Invalid holiday UUID" {"error":{"type":"invalid_request_error","message":"Invalid holiday UUID.","code":"invalid_request","param":"holiday_uuid"}}
     * @response 400 scenario="Validation error" {"error":{"type":"invalid_request_error","message":"A target must be provided when action is selected.","code":"invalid_parameter","param":"target"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_holidays_update"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Business hours not found" {"error":{"type":"invalid_request_error","message":"Business hours not found.","code":"resource_missing","param":"business_hour_uuid"}}
     * @response 404 scenario="Holiday not found" {"error":{"type":"invalid_request_error","message":"Holiday not found.","code":"resource_missing","param":"holiday_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The business hours operation failed.","code":"internal_error"}}
     */
    public function updateHoliday(UpdateBusinessHoursHolidayRequest $request, string $domain_uuid, string $business_hour_uuid, string $holiday_uuid)
    {
        $businessHour = $this->businessHour($this->domain($domain_uuid), $business_hour_uuid);
        $holiday = $this->holiday($businessHour, $holiday_uuid);

        try {
            $holiday = $this->businessHours->updateHoliday($holiday, $businessHour, $request->validated());
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json($this->holidayPayload($holiday, $businessHour));
    }

    /**
     * Delete a holiday
     *
     * Removes one holiday.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_holidays_delete` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam business_hour_uuid string required The business hours UUID. Example: 3f6b8c12-9a4d-4e7b-8c21-5d0e7f9a1b34
     * @urlParam holiday_uuid string required The holiday UUID. Example: c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21
     *
     * @response 200 scenario="Deleted" {
     *   "uuid": "c4a1d7e2-5b36-4f80-9e12-7a6b5c4d3e21",
     *   "object": "business_hours_holiday",
     *   "deleted": true
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Invalid business hours UUID" {"error":{"type":"invalid_request_error","message":"Invalid business hours UUID.","code":"invalid_request","param":"business_hour_uuid"}}
     * @response 400 scenario="Invalid holiday UUID" {"error":{"type":"invalid_request_error","message":"Invalid holiday UUID.","code":"invalid_request","param":"holiday_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_holidays_delete"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 404 scenario="Business hours not found" {"error":{"type":"invalid_request_error","message":"Business hours not found.","code":"resource_missing","param":"business_hour_uuid"}}
     * @response 404 scenario="Holiday not found" {"error":{"type":"invalid_request_error","message":"Holiday not found.","code":"resource_missing","param":"holiday_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The business hours operation failed.","code":"internal_error"}}
     */
    public function destroyHoliday(Request $request, string $domain_uuid, string $business_hour_uuid, string $holiday_uuid)
    {
        $businessHour = $this->businessHour($this->domain($domain_uuid), $business_hour_uuid);
        $holiday = $this->holiday($businessHour, $holiday_uuid);

        try {
            $this->businessHours->deleteHoliday($holiday);
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return $this->deleted($holiday_uuid, 'business_hours_holiday');
    }

    /**
     * List holiday calendars
     *
     * Returns the countries that have a public holiday calendar.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_holidays_list_view` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     *
     * @response 200 scenario="Success" {
     *   "object": "list",
     *   "url": "/api/v1/domains/4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b/holiday-calendars",
     *   "has_more": false,
     *   "data": [
     *     {
     *       "country": "US",
     *       "object": "holiday_calendar",
     *       "name": "United States"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_holidays_list_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The business hours operation failed.","code":"internal_error"}}
     */
    public function indexCalendars(Request $request, string $domain_uuid)
    {
        $this->domain($domain_uuid);

        try {
            $countries = app(HolidayCalendar::class)->countries();
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json([
            'object' => 'list',
            'url' => "/api/v1/domains/{$domain_uuid}/holiday-calendars",
            'has_more' => false,
            'data' => array_map(fn (array $country) => [
                'country' => (string) $country['value'],
                'object' => 'holiday_calendar',
                'name' => $country['label'],
            ], $countries),
        ]);
    }

    /**
     * Retrieve a holiday calendar
     *
     * Returns the regions, holidays and coming dates of one country. Use the holiday IDs in
     * `holiday_ids` when you create a `public_holiday_calendar` holiday.
     *
     * Access rules:
     * - Caller must have access to the target domain (domain scope).
     * - Caller must have the `business_hours_holidays_list_view` permission.
     *
     * @group Business Hours
     * @authenticated
     *
     * @urlParam domain_uuid string required The domain UUID. Example: 4018f7a3-8e0a-47bb-9f4f-04b1313e0e1b
     * @urlParam country string required The country code. Example: US
     * @queryParam region string Optional. Region code. Leave it out for national holidays. Example: CA
     *
     * @response 200 scenario="Success" {
     *   "country": "US",
     *   "object": "holiday_calendar",
     *   "region": null,
     *   "regions": [
     *     {
     *       "region": "CA",
     *       "name": "California"
     *     }
     *   ],
     *   "holidays": [
     *     {
     *       "holiday_id": "0f1e2d3c4b5a69788796",
     *       "name": "Christmas Day"
     *     }
     *   ],
     *   "dates": [
     *     {
     *       "date": "2027-12-25",
     *       "holiday_id": "0f1e2d3c4b5a69788796"
     *     }
     *   ]
     * }
     * @response 400 scenario="Invalid domain UUID" {"error":{"type":"invalid_request_error","message":"Invalid domain UUID.","code":"invalid_request","param":"domain_uuid"}}
     * @response 400 scenario="Unknown country" {"error":{"type":"invalid_request_error","message":"Choose a country.","code":"invalid_parameter","param":"country"}}
     * @response 400 scenario="Unknown region" {"error":{"type":"invalid_request_error","message":"Choose a region in this country.","code":"invalid_parameter","param":"region"}}
     * @response 401 scenario="Unauthenticated" {"error":{"type":"authentication_error","message":"Unauthenticated.","code":"unauthenticated"}}
     * @response 403 scenario="Forbidden" {"success":false,"message":"Forbidden (missing permission).","error":{"code":"forbidden_permission","permission":"business_hours_holidays_list_view"}}
     * @response 404 scenario="Domain not found" {"error":{"type":"invalid_request_error","message":"Domain not found.","code":"resource_missing","param":"domain_uuid"}}
     * @response 500 scenario="Internal error" {"error":{"type":"api_error","message":"The business hours operation failed.","code":"internal_error"}}
     */
    public function showCalendar(Request $request, string $domain_uuid, string $country)
    {
        $domain = $this->domain($domain_uuid);
        $region = $request->query('region');

        if ($region !== null && ! is_string($region)) {
            throw ValidationException::withMessages(['region' => __('Choose a region in this country.')]);
        }

        try {
            $calendar = app(HolidayCalendar::class)->options($country, $region, get_local_time_zone($domain->domain_uuid));
        } catch (Throwable $e) {
            $this->operationException($e);
        }

        return response()->json([
            'country' => $country,
            'object' => 'holiday_calendar',
            'region' => $region ?: null,
            'regions' => array_map(fn (array $row) => ['region' => $row['value'], 'name' => $row['label']], $calendar['regions']),
            'holidays' => collect((array) $calendar['names'])->map(fn ($name, $id) => ['holiday_id' => (string) $id, 'name' => $name])->values(),
            'dates' => array_map(fn (array $row) => ['date' => $row['date'], 'holiday_id' => (string) $row['id']], $calendar['dates']),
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

    private function businessHour(Domain $domain, string $businessHourUuid): BusinessHour
    {
        if (! $this->isUuid($businessHourUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid business hours UUID.', 'invalid_request', 'business_hour_uuid');
        }

        return $this->businessHours->find($domain->domain_uuid, $businessHourUuid)
            ?? throw new ApiException(404, 'invalid_request_error', 'Business hours not found.', 'resource_missing', 'business_hour_uuid');
    }

    private function holiday(BusinessHour $businessHour, string $holidayUuid): BusinessHourHoliday
    {
        if (! $this->isUuid($holidayUuid)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid holiday UUID.', 'invalid_request', 'holiday_uuid');
        }

        return $this->businessHours->findHoliday($businessHour, $holidayUuid)
            ?? throw new ApiException(404, 'invalid_request_error', 'Holiday not found.', 'resource_missing', 'holiday_uuid');
    }

    /** @return array{0:int, 1:?string} */
    private function cursor(Request $request): array
    {
        $startingAfter = (string) $request->input('starting_after', '');

        if ($startingAfter !== '' && ! $this->isUuid($startingAfter)) {
            throw new ApiException(400, 'invalid_request_error', 'Invalid starting_after UUID.', 'invalid_request', 'starting_after');
        }

        return [max(1, min(100, (int) $request->input('limit', 50))), $startingAfter ?: null];
    }

    private function payload(BusinessHour $businessHour, bool $withPeriods = false): array
    {
        $routing = new CallRoutingOptionsService($businessHour->domain_uuid);
        $payload = [
            'business_hour_uuid' => (string) $businessHour->uuid,
            'object' => 'business_hours',
            'domain_uuid' => (string) $businessHour->domain_uuid,
            'name' => (string) $businessHour->name,
            'extension' => (string) $businessHour->extension,
            'timezone' => $businessHour->timezone,
            'description' => $businessHour->description,
            'enabled' => (bool) $businessHour->enabled,
            'after_hours_action' => $businessHour->after_hours_action,
            'after_hours_target' => $routing->targetDestination((string) $businessHour->after_hours_action, $businessHour->after_hours_target_id),
        ];

        if ($withPeriods) {
            $targets = [];
            $payload['periods'] = $businessHour->periods
                ->sortBy([['day_of_week', 'asc'], ['start_time', 'asc']])
                ->map(function (BusinessHourPeriod $period) use ($routing, &$targets) {
                    // Most periods share one destination, so look each destination up once.
                    $key = $period->action.'|'.$period->target_id;
                    $targets[$key] ??= [$routing->targetDestination((string) $period->action, $period->target_id)];

                    return [
                        'day_of_week' => $period->day_of_week,
                        'start_time' => substr($period->start_time, 0, 5),
                        'end_time' => substr($period->end_time, 0, 5),
                        'action' => $period->action,
                        'target' => $targets[$key][0],
                    ];
                })
                ->values();
        }

        return $payload;
    }

    private function holidayPayload(BusinessHourHoliday $holiday, BusinessHour $businessHour): array
    {
        $number = fn (?string $value) => $value !== null && ctype_digit($value) ? (int) $value : $value;

        return [
            'holiday_uuid' => (string) $holiday->uuid,
            'object' => 'business_hours_holiday',
            'business_hour_uuid' => (string) $holiday->business_hour_uuid,
            'holiday_type' => $holiday->holiday_type,
            'description' => $holiday->description,
            'country' => $holiday->calendar['country'] ?? null,
            'region' => $holiday->calendar['region'] ?? null,
            'mode' => $holiday->calendar['mode'] ?? null,
            'holiday_ids' => array_map('strval', array_keys($holiday->calendar['holidays'] ?? [])),
            'start_date' => $holiday->start_date?->format('Y-m-d'),
            'end_date' => $holiday->end_date?->format('Y-m-d'),
            'start_time' => $holiday->start_time?->format('H:i'),
            'end_time' => $holiday->end_time?->format('H:i'),
            'mon' => $number($holiday->mon),
            'mday' => $holiday->mday,
            'wday' => $number($holiday->wday),
            'mweek' => $number($holiday->mweek),
            'week' => $number($holiday->week),
            'action' => $holiday->action,
            'target' => (new CallRoutingOptionsService($businessHour->domain_uuid))->targetDestination((string) $holiday->action, $holiday->target_id),
        ];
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

        logger('API business hours operation error: '.$e->getMessage());
        throw new ApiException(500, 'api_error', 'The business hours operation failed.', 'internal_error');
    }
}
