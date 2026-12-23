<?php

namespace App\Services;

use App\DTO\RingotelUserDTO;
use App\DTO\RingotelRegionDTO;
use App\Models\DomainSettings;
use App\Models\DefaultSettings;
use App\DTO\RingotelConnectionDTO;
use Illuminate\Support\Facades\DB;
use App\DTO\RingotelOrganizationDTO;
use App\Models\MobileAppUsers;
use Illuminate\Support\Facades\Http;

class RingotelApiService
{
    public const ORG_ID_SETTING = 'ringotel_org_id';

    // protected $apiUrl;
    protected $timeout = 30;

    public function __construct()
    {
        // $this->apiUrl = config('services.third_party_api.url');
    }

    /**
     * Retrieve the configuration value for Ringotel settings with fallback.
     *
     * @return mixed
     */
    public function getRingotelApiToken()
    {
        // Check the DefaultSettings table
        $value = DefaultSettings::where([
            ['default_setting_category', '=', 'mobile_apps'],
            ['default_setting_subcategory', '=', 'ringotel_api_token'],
            ['default_setting_enabled', '=', 'true'],
        ])->value('default_setting_value');

        if ($value !== null) {
            return $value;
        }

        // Fallback to config and .env
        return config("ringotel.token", '');
    }

    /**
     * Ensure that the API token exists before making API calls.
     *
     * @throws \Exception
     * @return string
     */
    protected function ensureApiTokenExists(): string
    {
        $token = $this->getRingotelApiToken();

        if (empty($token)) {
            throw new \Exception(__("API token is missing."));
        }

        return $token;
    }


    public function createOrganization($params)
    {
        $this->ensureApiTokenExists();
        // Prepare the payload
        $data = [
            'method' => 'createOrganization',
            'params' => [
                'name' => $params['organization_name'],
                'region' => $params['region'],
                'domain' => $params['organization_domain'],
                'packageid' => (int) $params['package'],
                'params' => [
                    'hidePassInEmail' => $params['dont_send_user_credentials'],
                ],
            ],
        ];

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to activate organization"));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        return $response['result'];
    }

    public function updateOrganization($params)
    {
        $this->ensureApiTokenExists();

        // Prepare the payload
        $data = [
            'method' => 'updateOrganization',
            'params' => [
                'id' => $params['organization_id'],
                'name' => $params['organization_name'],
                'packageid' => (int) $params['package'],
                'params' => [
                    'hidePassInEmail' => $params['dont_send_user_credentials'],
                ],
            ],
        ];

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to update organization"));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        // Handle empty response
        if (!$response) {
            return ['success' => true, 'message' => __('Organization updated successfully')];
        }

        return $response['result'];
    }

    public function getOrganization($org_id): ?RingotelOrganizationDTO
    {
        $this->ensureApiTokenExists();

        // Prepare the payload
        $data = array(
            'method' => 'getOrganization',
            'params' => array(
                'id' => $org_id,
            )
        );

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to fetch organization"));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        // Ringotel can return HTTP 200 with an empty result for an inaccessible ID.
        $organization = $response['result'];
        if ($organization === []) {
            return null;
        }
        if (! is_array($organization) || ! isset($organization['id']) || (string) $organization['id'] !== (string) $org_id) {
            throw new \UnexpectedValueException(__('Ringotel did not return the requested organization.'));
        }

        return RingotelOrganizationDTO::fromArray($organization);
    }

    public function deleteOrganization($org_id)
    {
        $this->ensureApiTokenExists();
        // Prepare the payload
        $data = [
            'method' => 'deleteOrganization',
            'params' => [
                'id' => $org_id,
            ],
        ];

        // Send the request
        $response = Http::ringotel() // Ensure `ringotel` is configured in the HTTP client
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response) {
                throw new \Exception(__('Failed to delete organization: :error', ['error' => $response->body()]));
            })
            ->json();

        // Check for errors in the response
        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        // Handle empty response
        if (!$response) {
            return ['success' => true, 'message' => __('Organization and its connections were successfully deleted.')];
        }

        return $response['result'];
    }


    public function getOrganizations()
    {
        $this->ensureApiTokenExists();
        $data = array(
            'method' => 'getOrganizations',
        );

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to retrieve organizations"));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        return collect($response['result'])->map(function ($item) {
            return RingotelOrganizationDTO::fromArray($item);
        });
    }

    public function createConnection($params)
    {
        $this->ensureApiTokenExists();

        // Build codecs array based on enabled flags, preserving user order
        $codecs = [];
        
        if (!empty($params['codecs']) && is_array($params['codecs'])) {
            foreach ($params['codecs'] as $codecItem) {
                if (!empty($codecItem['enabled'])) {
                    $codecName = $codecItem['name'];
                    if (strtolower($codecName) === 'opus') {
                        $codecName = 'OPUS';
                    }
                    $codecs[] = [
                        'codec' => $codecName,
                        'frame' => (int) ($codecItem['frame'] ?? 20),
                    ];
                }
            }
        }
        $callparkSlots = collect($params['callpark']['slots'] ?? [])
            ->filter(function ($slot) {
                return !empty($slot['alias']) || !empty($slot['slot']);
            })
            ->map(function ($slot) {
                return [
                    'alias' => $slot['alias'] ?? '',
                    'slot' => $slot['slot'] ?? '',
                ];
            })
            ->values()
            ->all();
        $speedDial = collect($params['speeddial'] ?? [])
            ->filter(function ($item) {
                return !empty($item['title']) || !empty($item['number']);
            })
            ->map(function ($item) {
                return [
                    'number' => $item['number'] ?? '',
                    'title' => $item['title'] ?? '',
                ];
            })
            ->values()
            ->all();
        $blfs = collect($params['blfs'] ?? [])
            ->filter(function ($item) {
                return !empty($item['title']) || !empty($item['number']);
            })
            ->map(function ($item) {
                return [
                    'number' => $item['number'] ?? '',
                    'title' => $item['title'] ?? '',
                ];
            })
            ->values()
            ->all();
        $customPages = collect($params['custompages'] ?? [])
            ->filter(function ($page) {
                return !empty($page['title']) || !empty($page['url']);
            })
            ->map(function ($page) {
                return [
                    'title' => $page['title'] ?? '',
                    'url' => $page['url'] ?? '',
                ];
            })
            ->values()
            ->all();

        // Build data array
        $data = array(
            'method' => 'createBranch',
            'params' => array(
                "orgid" => $params['org_id'],
                'name' => $params['connection_name'],
                'address' => $params['domain'] . ":" . $params['port'],
                'provision' => array(
                    'protocol' => $params['protocol'],
                    'noverify' => $params['dont_verify_server_certificate'],
                    'nosrtp' => $params['disable_srtp'],
                    'multitenant' => $params['multitenant'],
                    'norec' => !$params['allow_call_recording'],
                    // 'internal' => false,
                    // 'sms' => false,
                    'maxregs' => (int) $params['max_registrations'],
                    // 'private' => false,
                    'dtmfmode' => 'rfc2833',
                    'regexpires' => (int) $params['registration_ttl'],
                    'proxy' => array(
                        'paddr' => $params['proxy'],
                        'pauth' => '',
                        'ppass' => '',
                    ),
                    'httpsproxy' => array(
                        'address' => '',
                    ),
                    'certificate' => '',
                    'tones' => array(
                        'Ringback2' => 'Ringback 1',
                        'Progress' => 'Progress 1',
                        'Ringback' => 'United States',
                    ),
                    '1push' => $params['one_push'],
                    'noptions' => !$params['show_call_settings'],
                    'norecents' => $params['disable_iphone_recents'],
                    'novideo' => !$params['allow_video_calls'],
                    'nostates' => !$params['allow_state_change'],
                    'nochats' => !$params['allow_internal_chat'],
                    'sms' => (int) ($params['sms'] ?? 0),
                    'sms2phone' => $params['sms2phone'] ?? false,
                    'sms2email' => $params['sms2email'] ?? false,
                    'inboundFormat' => $params['inboundFormat'] ?? '',
                    'custompages' => $customPages,
                    'callwaiting' => [
                        'off' => $params['callwaiting']['off'] ?? '',
                        'on' => $params['callwaiting']['on'] ?? '',
                    ],
                    'remotehold' => $params['remotehold'] ?? false,
                    'passanumber' => $params['passanumber'] ?? false,
                    'fallback' => [
                        'prefix' => $params['fallback']['prefix'] ?? '',
                        'type' => $params['fallback']['type'] ?? '',
                    ],
                    'calldelay' => $params['call_delay'],
                    'pcdelay' => $params['desktop_app_delay'],
                    'features' => $params['pbx_features'] ? 'pbx' : '',
                    'speeddial' => $speedDial,
                    'blfs' => $blfs,
                    'paging' => (int) ($params['paging'] ?? 0),
                    'meetings' => (int) ($params['meetings'] ?? 0),
                    'integrations' => (int) ($params['integrations'] ?? 0),
                    'nologae' => $params['nologae'] ?? false,
                    'nologmc' => $params['nologmc'] ?? false,
                    'noblocks' => $params['noblocks'] ?? false,
                    'notranscription' => $params['notranscription'] ?? false,
                    'screenshotPrevention' => $params['screenshotPrevention'] ?? false,
                    'beta_updates' => $params['beta_updates'] ?? false,
                    'vmail' => [
                        'ext' => $params['voicemail_extension'] ?? '',
                        'unsolicited' => (bool) $params['voicemail_allow_unsolicited_notifications'],
                        'name' => 'Voicemail',
                        'mess' => 'You have a new message',
                        'off' => '',
                        'on' => '',
                        'spref' => ''
                    ],
                    'dnd' => [
                        'on' => $params['dnd_on_code'] ?? '',
                        'off' => $params['dnd_off_code'] ?? ''
                    ],
                    'forwarding' => [
                        'cfuon' => '',
                        'cfboff' => '',
                        'cfon' => $params['cf_on_code'] ?? '',
                        'cfbon' => '',
                        'cfuoff' => '',
                        'cfoff' => $params['cf_off_code'] ?? ''
                    ],
                    'callpark' => [
                        'slots' => $callparkSlots,
                        'subscribe' => $params['callpark']['subscribe'] ?? '',
                        'retrieve' => $params['callpark']['retrieve'] ?? '',
                        'park' => $params['callpark']['park'] ?? '',
                    ],

                    'codecs' => $codecs,
                    'app' => array(
                        'g711' => !$params['app_opus_codec'],

                    ),

                )
            )
        );

        // logger($data);

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to create connection"));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        return $response['result'];
    }

    public function updateConnection($params)
    {
        $this->ensureApiTokenExists();
        // Build codecs array based on enabled flags, preserving user order
        $codecs = [];
        
        if (!empty($params['codecs']) && is_array($params['codecs'])) {
            foreach ($params['codecs'] as $codecItem) {
                if (!empty($codecItem['enabled'])) {
                    $codecName = $codecItem['name'];
                    if (strtolower($codecName) === 'opus') {
                        $codecName = 'OPUS';
                    }
                    $codecs[] = [
                        'codec' => $codecName,
                        'frame' => (int) ($codecItem['frame'] ?? 20),
                    ];
                }
            }
        }
        $callparkSlots = collect($params['callpark']['slots'] ?? [])
            ->filter(function ($slot) {
                return !empty($slot['alias']) || !empty($slot['slot']);
            })
            ->map(function ($slot) {
                return [
                    'alias' => $slot['alias'] ?? '',
                    'slot' => $slot['slot'] ?? '',
                ];
            })
            ->values()
            ->all();
        $speedDial = collect($params['speeddial'] ?? [])
            ->filter(function ($item) {
                return !empty($item['title']) || !empty($item['number']);
            })
            ->map(function ($item) {
                return [
                    'number' => $item['number'] ?? '',
                    'title' => $item['title'] ?? '',
                ];
            })
            ->values()
            ->all();
        $blfs = collect($params['blfs'] ?? [])
            ->filter(function ($item) {
                return !empty($item['title']) || !empty($item['number']);
            })
            ->map(function ($item) {
                return [
                    'number' => $item['number'] ?? '',
                    'title' => $item['title'] ?? '',
                ];
            })
            ->values()
            ->all();
        $customPages = collect($params['custompages'] ?? [])
            ->filter(function ($page) {
                return !empty($page['title']) || !empty($page['url']);
            })
            ->map(function ($page) {
                return [
                    'title' => $page['title'] ?? '',
                    'url' => $page['url'] ?? '',
                ];
            })
            ->values()
            ->all();

        // Build data array
        $data = array(
            'method' => 'updateBranch',
            'params' => array(
                "id" => $params['conn_id'],
                "orgid" => $params['org_id'],
                'name' => $params['connection_name'],
                'address' => $params['domain'] . ":" . $params['port'],
                'provision' => array(
                    'protocol' => $params['protocol'],
                    'noverify' => $params['dont_verify_server_certificate'],
                    'nosrtp' => $params['disable_srtp'],
                    'multitenant' => $params['multitenant'],
                    'norec' => !$params['allow_call_recording'],
                    // 'internal' => false,
                    // 'sms' => false,
                    'maxregs' => (int) $params['max_registrations'],
                    // 'private' => false,
                    'dtmfmode' => 'rfc2833',
                    'regexpires' => (int) $params['registration_ttl'],
                    'proxy' => array(
                        'paddr' => $params['proxy'],
                        'pauth' => '',
                        'ppass' => '',
                    ),
                    'httpsproxy' => array(
                        'address' => '',
                    ),
                    'certificate' => '',
                    'tones' => array(
                        'Ringback2' => 'Ringback 1',
                        'Progress' => 'Progress 1',
                        'Ringback' => 'United States',
                    ),
                    '1push' => $params['one_push'],
                    'noptions' => !$params['show_call_settings'],
                    'norecents' => $params['disable_iphone_recents'],
                    'novideo' => !$params['allow_video_calls'],
                    'nostates' => !$params['allow_state_change'],
                    'nochats' => !$params['allow_internal_chat'],
                    'sms' => (int) ($params['sms'] ?? 0),
                    'sms2phone' => $params['sms2phone'] ?? false,
                    'sms2email' => $params['sms2email'] ?? false,
                    'inboundFormat' => $params['inboundFormat'] ?? '',
                    'custompages' => $customPages,
                    'callwaiting' => [
                        'off' => $params['callwaiting']['off'] ?? '',
                        'on' => $params['callwaiting']['on'] ?? '',
                    ],
                    'remotehold' => $params['remotehold'] ?? false,
                    'passanumber' => $params['passanumber'] ?? false,
                    'fallback' => [
                        'prefix' => $params['fallback']['prefix'] ?? '',
                        'type' => $params['fallback']['type'] ?? '',
                    ],
                    'calldelay' => $params['call_delay'],
                    'pcdelay' => $params['desktop_app_delay'],
                    'features' => $params['pbx_features'] ? 'pbx' : '',
                    'speeddial' => $speedDial,
                    'blfs' => $blfs,
                    'paging' => (int) ($params['paging'] ?? 0),
                    'meetings' => (int) ($params['meetings'] ?? 0),
                    'integrations' => (int) ($params['integrations'] ?? 0),
                    'nologae' => $params['nologae'] ?? false,
                    'nologmc' => $params['nologmc'] ?? false,
                    'noblocks' => $params['noblocks'] ?? false,
                    'notranscription' => $params['notranscription'] ?? false,
                    'screenshotPrevention' => $params['screenshotPrevention'] ?? false,
                    'beta_updates' => $params['beta_updates'] ?? false,
                    'vmail' => [
                        'ext' => $params['voicemail_extension'] ?? '',
                        'unsolicited' => (bool) $params['voicemail_allow_unsolicited_notifications'],
                        'name' => 'Voicemail',
                        'mess' => 'You have a new message',
                        'off' => '',
                        'on' => '',
                        'spref' => ''
                    ],
                    'dnd' => [
                        'on' => $params['dnd_on_code'] ?? '',
                        'off' => $params['dnd_off_code'] ?? ''
                    ],
                    'forwarding' => [
                        'cfuon' => '',
                        'cfboff' => '',
                        'cfon' => $params['cf_on_code'] ?? '',
                        'cfbon' => '',
                        'cfuoff' => '',
                        'cfoff' => $params['cf_off_code'] ?? ''
                    ],
                    'callpark' => [
                        'slots' => $callparkSlots,
                        'subscribe' => $params['callpark']['subscribe'] ?? '',
                        'retrieve' => $params['callpark']['retrieve'] ?? '',
                        'park' => $params['callpark']['park'] ?? '',
                    ],

                    'codecs' => $codecs,
                    'app' => array(
                        'g711' => !$params['app_opus_codec'],

                    ),

                )
            )
        );

        // logger($data);

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to update connection"));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        // Handle empty response
        if (!$response) {
            return ['success' => true, 'message' => __('Connection updated successfully')];
        }

        return $response['result'];
    }

    public function deleteConnection($params)
    {
        $this->ensureApiTokenExists();
        $data = array(
            'method' => 'deleteBranch',
            'params' => array(
                'id' => $params['conn_id'],
                'orgid' => $params['org_id'],
            )
        );

        // logger($data);

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to delete connection"));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        return $response['result'];
    }

    public function getConnections($org_id)
    {
        $this->ensureApiTokenExists();
        $data = array(
            'method' => 'getBranches',
            'params' => array(
                'orgid' => $org_id,
            )
        );

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to retrieve connections"));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        return collect($response['result'])->map(function ($item) {
            return RingotelConnectionDTO::fromArray($item);
        });
    }

    public function getUsersByOrgId($orgId)
    {
        $this->ensureApiTokenExists();

        $data = [
            'method' => 'getUsers',
            'params' => array(
                'orgid' => $orgId,
            )
        ];

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response, $e) use ($orgId) {
                throw new \Exception("Unable to retrieve users for organization ID: $orgId");
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }
        // return $response['result'];

        return collect($response['result'])->map(function ($item) {
            return RingotelUserDTO::fromArray($item);
        });
    }

    public function getUsers($org_id, $conn_id)
    {
        $this->ensureApiTokenExists();

        $data = array(
            'method' => 'getUsers',
            'params' => array(
                'orgid' => $org_id,
                'branchid' => $conn_id,
            )
        );

        $response = Http::ringotel()
            //->dd()
            ->timeout(30)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response, $e) use ($org_id) {
                throw new \Exception("Unable to retrieve users for organization ID: $org_id");
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        return collect($response['result'])->map(function ($item) {
            return RingotelUserDTO::fromArray($item);
        });
    }

    public function getUser($orgId, $userId)
    {
        $this->ensureApiTokenExists();

        $data = [
            'method' => 'getUser',
            'params' => [
                'orgid' => $orgId,
                'id' => $userId,
            ],
        ];

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () use ($userId) {
                throw new \Exception("Unable to retrieve user ID: $userId");
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        return RingotelUserDTO::fromArray($response['result']);
    }

    public function setUserState($orgId, $userId, bool $dnd)
    {
        $this->ensureApiTokenExists();

        $data = [
            'method' => 'setUserState',
            'params' => [
                'orgid' => $orgId,
                'id' => $userId,
                'dnd' => $dnd,
            ],
        ];

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () use ($userId) {
                throw new \Exception("Unable to update state for user ID: $userId");
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        return $response['result'] ?? true;
    }

    public function deleteDevice($orgId, $userId, $termId)
    {
        $this->ensureApiTokenExists();

        $data = [
            'method' => 'deleteDevice',
            'params' => [
                'orgid' => $orgId,
                'userid' => $userId,
                'termid' => $termId,
            ],
        ];

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () use ($termId) {
                throw new \Exception("Unable to remove device ID: $termId");
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        return $response['result'] ?? true;
    }

    public function normalizeUserPresence(RingotelUserDTO $user): array
    {
        $state = is_numeric($user->state) ? (int) $user->state : null;
        $stateMap = [
            -1 => ['label' => 'Unavailable', 'color' => 'gray'],
            0 => ['label' => 'Offline', 'color' => 'gray'],
            1 => ['label' => 'Online', 'color' => 'green'],
            2 => ['label' => 'Away', 'color' => 'yellow'],
            3 => ['label' => 'DND', 'color' => 'red'],
            4 => ['label' => 'At The Desk', 'color' => 'blue'],
            5 => ['label' => 'Available on PBX', 'color' => 'gray'],
            6 => ['label' => 'Calling', 'color' => 'blue'],
            7 => ['label' => 'Calling', 'color' => 'blue'],
            8 => ['label' => 'Connected', 'color' => 'green'],
        ];
        $stateMeta = $stateMap[$state] ?? ['label' => 'Unknown', 'color' => 'gray'];

        $devices = collect($user->devices ?? [])
            ->map(function ($device) {
                $timestamp = data_get($device, 'ts')
                    ?? data_get($device, 'last_login')
                    ?? data_get($device, 'lastLogin')
                    ?? data_get($device, 'lastseen')
                    ?? data_get($device, 'last_seen');
                $status = data_get($device, 'st') ?? data_get($device, 'status');

                return [
                    'id' => data_get($device, 'id'),
                    'name' => data_get($device, 'ua') ?: data_get($device, 'name') ?: data_get($device, 'devinfo') ?: 'Unknown device',
                    'ip' => data_get($device, 'ip') ?? data_get($device, 'iaddr'),
                    'status' => $status,
                    'status_label' => (string) $status === '1' ? 'Online' : 'Offline',
                    'last_login_ts' => is_numeric($timestamp) ? (int) $timestamp : null,
                    'source' => 'device',
                ];
            })
            ->values()
            ->all();

        $lastLogin = collect($devices)
            ->pluck('last_login_ts')
            ->filter()
            ->max();

        return [
            'user_id' => $user->id,
            'extension' => $user->extension,
            'state' => $state,
            'state_label' => $stateMeta['label'],
            'state_color' => $stateMeta['color'],
            'dnd' => $state === 3,
            'last_login_ts' => $lastLogin ?: null,
            'devices' => $devices,
        ];
    }

    public function normalizeRegistrationHistoryDevices(array $history): array
    {
        return collect($history)
            ->map(function ($event) {
                $registeredAt = data_get($event, 'treg');
                $unregisteredAt = data_get($event, 'tunreg');
                $lastSeen = $unregisteredAt ?: $registeredAt;

                return [
                    'id' => data_get($event, 'rid'),
                    'name' => data_get($event, 'devinfo') ?: 'Unknown device',
                    'ip' => data_get($event, 'iaddr'),
                    'status' => null,
                    'status_label' => null,
                    'last_login_ts' => is_numeric($lastSeen) ? (int) $lastSeen : null,
                    'source' => 'history',
                ];
            })
            ->filter(fn ($device) => !empty($device['name']) || !empty($device['id']))
            ->sortByDesc('last_login_ts')
            ->unique(fn ($device) => $device['name'] . '|' . ($device['id'] ?? ''))
            ->values()
            ->all();
    }

    function createUser($params): array
    {
        $this->ensureApiTokenExists();

        $data = array(
            'method' => 'createUser',
            'params' => array(
                'orgid' => $params['org_id'],
                'branchid' => $params['conn_id'],
                'name' => $params['name'],
                'email' => $params['email'],
                'extension' => $params['ext'],
                'username' => $params['username'],
                // 'domain' => $params['domain'],
                'authname' => $params['authname'],
                'password' => $params['password'],
                'status' => $params['status'],
                'noemail' => $params['noemail'] ?? true
            )
        );

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response, $e) {
                throw new \Exception(__("Unable to create user."));
            })
            ->json();

        $user = $response['result'] ?? null;
        // Ringotel can return a SIP registration failure inside a successful RPC result.
        $error = $response['error'] ?? $user['error'] ?? null;
        if ($error !== null) {
            $message = is_array($error) ? ($error['message'] ?? null) : $error;
            throw new \RuntimeException(is_string($message) && trim($message) !== '' ? $message : __('Unable to create user.'));
        }

        if (!is_array($user) || empty($user['id']) || !isset($user['status'])) {
            throw new \RuntimeException(__('Unable to create user.'));
        }

        return $user;
    }

    // Update mobile app user via Ringotel API call
    function updateUser($params)
    {
        $userParams = [
            'id' => $params['user_id'],
            'orgid' => $params['org_id'],
            'noemail' => $params['no_email'] ?? true,
        ];

        // Ringotel accepts partial updates, including SIP-password-only changes.
        foreach (['name', 'email', 'password', 'status'] as $field) {
            if (array_key_exists($field, $params)) {
                $userParams[$field] = $params[$field];
            }
        }

        if (array_key_exists('ext', $params)) {
            $userParams['extension'] = $params['ext'];
            $userParams['username'] = $params['ext'];
            $userParams['authname'] = $params['ext'];
        }

        $data = array(
            'method' => 'updateUser',
            'params' => $userParams,
        );

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response, $e) {
                throw new \Exception(__("Unable to create user."));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }
        // return $response['result'];

        return $response['result'];
    }



    function deleteUser($params)
    {
        $this->ensureApiTokenExists();

        $data = array(
            'method' => 'deleteUser',
            'params' => array(
                'id' => $params['user_id'],
                'orgid' => $params['org_id'],
            )
        );

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response, $e) {
                throw new \Exception(__("Unable to create user."));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }
        // return $response['result'];

        return $response['result'];
    }


    // Reset password for mobile app user via Ringotel API call
    function resetPassword($params)
    {
        $data = array(
            'method' => 'resetUserPassword',
            'params' => array(
                'id' => $params['user_id'],
                'orgid' => $params['org_id'],
                'noemail' => $params['noemail'] ?? true
            )
        );

        $response = Http::ringotel()
            //->dd()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response, $e) {
                return response()->json([
                    'status' => 401,
                    'error' => [
                        'message' => __("Unable to reset password"),
                    ],
                ])->getData(true);
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }
        // return $response['result'];

        return $response['result'];
    }


    function deactivateUser($params)
    {
        $this->ensureApiTokenExists();

        $data = array(
            'method' => 'deactivateUser',
            'params' => array(
                'id' => $params['user_id'],
                'orgid' => $params['org_id'],
            )
        );

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response, $e) {
                throw new \Exception(__("Unable to create user."));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }
        // return $response['result'];

        return $response['result'];
    }

    public function initCall(array $params)
    {
        $this->ensureApiTokenExists();

        $data = [
            'method' => 'initCall',
            'params' => [
                'from' => $params['from'],
                'tonumber' => $params['tonumber'],
                'toname' => $params['toname'],
                'domain' => $params['domain'],
            ],
        ];

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function () {
                throw new \Exception(__("Unable to initialize Ringotel call."));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }

        return $response['result'];
    }


    public function getRegions()
    {
        $this->ensureApiTokenExists();

        $data = [
            'method' => 'getRegions',
        ];

        $response = Http::ringotel()
            ->timeout($this->timeout)
            ->withBody(json_encode($data), 'application/json')
            ->post('/')
            ->throw(function ($response, $e) {
                throw new \Exception(__('Unable to retrieve regions: :error', ['error' => $response->body()]));
            })
            ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }

        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred while fetching regions"));
        }

        return collect($response['result'])->map(function ($item) {
            return RingotelRegionDTO::fromArray($item);
        });
    }


    public function matchLocalDomains($organizations)
    {

        $orgs = DB::table('v_domain_settings')
            ->join('v_domains', 'v_domains.domain_uuid', '=', 'v_domain_settings.domain_uuid')
            ->where('domain_setting_category', 'app shell')
            ->where('domain_setting_subcategory', self::ORG_ID_SETTING)
            ->get([
                'v_domain_settings.domain_uuid',
                'domain_setting_value AS org_id',
                'domain_name',
                'domain_description',
            ]);

        $orgArray = $organizations->map(function ($organization) use ($orgs) {
            foreach ($orgs as $org) {
                if ($organization->id == $org->org_id) {
                    $organization->domain_uuid = $org->domain_uuid;
                    $organization->domain_name = $org->domain_name;
                    $organization->domain_description = $org->domain_description;
                }
            }
            return $organization;
        });

        return $orgArray;
    }

    public function getOrgIdByDomainUuid($domain_uuid)
    {
        return DomainSettings::where([
            ['domain_uuid', '=', $domain_uuid],
            ['domain_setting_category', '=', 'app shell'],
            ['domain_setting_subcategory', '=', self::ORG_ID_SETTING],
            ['domain_setting_enabled', '=', true],
        ])->value('domain_setting_value');
    }

    public function getUserRegistrationsHistory($orgId, $userId, $beginTimestamp, $endTimestamp)
    {
        $this->ensureApiTokenExists();

        // Prepare request payload
        $data = [
            'method' => 'getUserRegistrationsHistory',
            'params' => [
                'orgid' => $orgId,
                'userid' => $userId,
                'begin' => $beginTimestamp,
                'end' => $endTimestamp,
            ],
        ];

        try {
            $response = Http::ringotel()
                ->timeout($this->timeout)
                ->withBody(json_encode($data), 'application/json')
                ->post('/')
                ->json();


            if (isset($response['error'])) {
                // logger("Ringotel API error: " . $response['error']['message'], ['error' => $response['error']]);
                throw new \Exception($response['error']['message']);
            }

            if (!isset($response['result']) || empty($response['result'])) {
                // logger("No registration history returned for user ID: {$userId} in org ID: {$orgId}");
                return [];
            }

            return $response['result'];
        } catch (\Exception $e) {
            // logger("Failed to retrieve user registration history from Ringotel API", ['error' => $e->getMessage()]);
            return [];
        }
    }

    public function getStaleUsers($staleThresholdDays)
    {
        // Generate timestamps (milliseconds since epoch)
        $endTimestamp = now()->timestamp * 1000; // Current time in milliseconds
        $beginTimestamp = now()->subDays($staleThresholdDays)->timestamp * 1000; // Convert days to milliseconds

        // Fetch all organizations
        $organizations = $this->getOrganizations();

        if (!$organizations || $organizations->isEmpty()) {
            logger("Failed to fetch organizations from Ringotel API.");
            return [];
        }

        // Array to hold stale users
        $staleUsers = [];

        // Fetch all MobileAppUsers and store them in an associative array
        $local_mobile_app_users = MobileAppUsers::ringotel()->select('user_id', 'exclude_from_stale_report')->get()
            ->keyBy('user_id'); // Key by user_id for quick lookup


        // Loop through organizations and get users
        foreach ($organizations as $organization) {
            $orgId = $organization->id;
            $users = $this->getUsersByOrgId($orgId);

            foreach ($users as $user) {
                // Ignore unactivated users (-1) and park extensions (-2)
                if ($user->status != -1 && $user->status != -2) {

                    // Ensure the user exists in MobileAppUsers
                    if (!isset($local_mobile_app_users[$user->id])) {
                        continue; // Skip users not found in MobileAppUsers
                    }

                    // Skip users that should be excluded from the stale report
                    if ($local_mobile_app_users[$user->id]->exclude_from_stale_report) {
                        continue;
                    }

                    $history = $this->getUserRegistrationsHistory($orgId, $user->id, $beginTimestamp, $endTimestamp);

                    // If history is empty, user is stale
                    if (empty($history)) {
                        $staleUsers[] = [
                            'org_id' => $organization->id,
                            'org_name' => $organization->name,
                            'user_id' => $user->id,
                            'user_name' => $user->name,
                            'extension' => $user->extension,
                            'email' => $user->email ?? 'N/A',
                        ];
                    }
                }
            }
        }

        return $staleUsers;
    }

    public function markConversationRead(string $orgId, string $sessionId): array
    {
        $this->ensureApiTokenExists();
        $response = Http::ringotel_api()->connectTimeout(5)->timeout($this->timeout)
            ->post('/', ['method' => 'read', 'params' => ['orgid' => $orgId, 'sessionid' => $sessionId]])
            ->throw()->json();
        if (!is_array($response) || isset($response['error'])) {
            throw new \RuntimeException($response['error']['message'] ?? 'Invalid Ringotel read response.');
        }
        return $response;
    }

    public function message($params)
    {
        $this->ensureApiTokenExists();

        $response = Http::ringotel_api()
        ->connectTimeout(5)
        ->timeout($this->timeout)
        ->withBody(json_encode([
            'method' => 'message',
            'params' => $params,
        ]), 'application/json')
        ->post('/')
        ->throw()
        ->json();

        if (isset($response['error'])) {
            throw new \Exception($response['error']['message']);
        }
    
        if (!isset($response['result'])) {
            throw new \Exception(__("An unknown error has occurred"));
        }
        // return $response['result'];
    
        return $response['result'];
    }

}
