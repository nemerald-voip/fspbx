<?php

namespace App\Services;

use Throwable;
use ESLconnection;
use App\Models\SipProfiles;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class FreeswitchEslService
{
    protected $conn;

    public function __construct()
    {
        try {

            // Check if the 'esl' extension is loaded
            if (!extension_loaded('esl')) {
                throw new \Exception("Freeswitch PHP ESL module is not loaded. Contact the administrator.");
            } else {
            }

            // Create the event socket connection
            $this->conn = new ESLconnection(
                config('eventsocket.ip'),
                config('eventsocket.port'),
                config('eventsocket.password')
            );

            if (!$this->conn->connected()) {
                throw new \Exception("Failed to connect to FreeSWITCH event socket.");
            }
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            // throw new \Exception("Failed to connect to FreeSWITCH event socket.");
        }
    }

    public function isConnected(): bool
    {
        return $this->conn && $this->conn->connected();
    }

    /** Reuse the raw ESL connection for timed event reads and background APIs. */
    public function connection()
    {
        if (! $this->isConnected()) {
            $this->reconnect();
        }

        return $this->conn;
    }

    public function reconnect(): void
    {
        $this->disconnect(); // Optional: clear old connection

        $this->conn = new ESLconnection(
            config('eventsocket.ip'),
            config('eventsocket.port'),
            config('eventsocket.password')
        );

        if (!$this->conn->connected()) {
            throw new \Exception("Failed to reconnect to FreeSWITCH ESL.");
        }
    }

    /** Send one ESL command, preserving API bodies and background job acknowledgements. */
    public function rawCommand(string $command): ?string
    {
        if (strpbrk($command, "\r\n\0") !== false) {
            throw new \InvalidArgumentException('Expected a single FreeSWITCH command.');
        }

        if (! $this->isConnected()) {
            return null;
        }

        $reply = $this->conn->sendRecv($command);
        if (! $reply) {
            return null;
        }

        $body = (string) $reply->getBody();
        return trim($body !== '' ? $body : (string) $reply->getHeader('Reply-Text'));
    }

    public function executeCommand($cmd, $disconnect = true)
    {
        try {
            // Send the command and get the response in ESLevent Format
            $eslEvent = $this->conn->api($cmd);

            $body = trim($eslEvent->getBody());
            if (preg_match('/^\+?OK\b/i', $body) || preg_match('/^-ERR\b/i', $body)) {
                return $body; // short-circuit plain OK/ERR responses
            }

            if (!$eslEvent) {
                return null;
            }

            // Check for errors in the response
            $this->handleResponseErrors($eslEvent);

            // Convert response to XML
            return $this->convertEslResponse($eslEvent);
        } catch (Throwable $e) {
            logger($e->getMessage());
            return (null);
        } finally {
            // Disconnect only if the flag is set to true
            if ($disconnect) {
                $this->disconnect();
            }
        }
    }

    public function sendEvent(string $eventName, array $headers = [], ?string $body = null, bool $disconnect = true): ?string
    {
        try {
            if (! $this->isConnected()) {
                $this->reconnect();
            }

            if (! class_exists('\ESLevent')) {
                throw new \Exception("FreeSWITCH PHP ESL event class is not available.");
            }

            $event = new \ESLevent($eventName);

            foreach ($headers as $name => $value) {
                $event->addHeader((string) $name, (string) $value);
            }

            if ($body !== null) {
                $event->addBody($body);
            }

            $response = $this->conn->sendEvent($event);
            $reply = $response ? trim((string) $response->getHeader('Reply-Text')) : '';

            if (! preg_match('/^\+OK\b/i', $reply)) {
                logger("FreeSWITCH ESL rejected event [{$eventName}]: " . ($reply !== '' ? $reply : 'no reply from server'));

                return null;
            }

            return $reply;
        } catch (Throwable $e) {
            logger($e->getMessage());
            return null;
        } finally {
            if ($disconnect) {
                $this->disconnect();
            }
        }
    }

    public function disconnect()
    {
        if ($this->conn) {
            $this->conn->disconnect();
        }
    }

    function getAllSipRegistrations()
    {
        // Check if the 'esl' extension is loaded
        if (!extension_loaded('esl')) {
            throw new \Exception("Freeswitch PHP ESL module is not loaded. Contact administrator");
        }

        // Get all system sip profiles
        $sip_profiles = SipProfiles::where('sip_profile_enabled', 'true')
            ->get(
                [
                    'sip_profile_uuid',
                    'sip_profile_name',
                ]
            );

        $registrations = [];
        $addressResolver = new SipRegistrationAddressResolver();

        foreach ($sip_profiles as $sip_profile) {
            $cmd = "sofia xmlstatus profile '" . $sip_profile['sip_profile_name'] . "' reg";
            $xml = $this->executeCommand($cmd, $disconnect = false); // Do not disconnect after each command

            if ($xml instanceof \SimpleXMLElement && isset($xml->registrations)) {
                foreach ($xml->registrations->registration as $registration) {
                    $contactData = $addressResolver->resolve(
                        (string) $registration->contact,
                        (string) $registration->{'call-id'},
                        (string) $registration->agent,
                        (string) $registration->{'network-ip'},
                        (string) $registration->{'network-port'}
                    );

                    // Remove expiration date from status
                    $status = (string)$registration->status;
                    // Extract expsecs value if present
                    $expsecs = null;
                    if (preg_match('/expsecs\((\d+)\)/', $status, $expsecsMatches)) {
                        $expsecs = (int)$expsecsMatches[1]; // Capture expsecs value
                    }
                    // Remove expsecs(), exp() part and (unknown) from the status
                    $status = preg_replace([
                        '/expsecs\(\d+\)/', // Remove expsecs()
                        '/exp\(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\)/', // Remove expiration date
                        '/\(unknown\)/' // Remove (unknown)
                    ], '', $status);



                    // Trim any extra spaces and parentheses that may remain
                    $status = trim($status);

                    $registrations[] = [
                        'call_id' => (string)$registration->{'call-id'},
                        'user' => (string)$registration->user,
                        'status' => (string)$status,
                        'lan_ip' => $contactData['lan_ip'],
                        'port' => $contactData['port'],
                        'contact' => $contactData['contact'],
                        'agent' => (string)$registration->agent,
                        'transport' => $contactData['transport'],
                        'wan_ip' => $contactData['wan_ip'],
                        'sip_profile_name' => $sip_profile['sip_profile_name'],
                        'sip_auth_user' => (string)$registration->{'sip-auth-user'}, // Add this line
                        'sip_auth_realm' => (string)$registration->{'sip-auth-realm'},
                        'ping_time' => (string)$registration->{'ping-time'},
                        'expsecs' => (string)$expsecs,
                    ];
                }
                // logger($registrations);
            }
        }

        return collect($registrations);
    }

    /**
     * Channels belonging to one extension's presence (e.g. "101@example.com").
     */
    public function channelsForPresenceId(string $presenceId, bool $disconnect = false): Collection
    {
        return $this->getAllChannels($disconnect)
            ->filter(fn (array $channel) => (string) ($channel['presence_id'] ?? '') === $presenceId)
            ->values();
    }

    function getAllChannels($disconnect = true)
    {
        // Check if the 'esl' extension is loaded
        if (!extension_loaded('esl')) {
            throw new \Exception("Freeswitch PHP ESL module is not loaded. Contact administrator");
        }

        $cmd = "show channels as json";
        // $cmd = "show channels";
        $result = $this->executeCommand($cmd, $disconnect);

        // Initialize an array to hold channel information
        $channels = [];

        // If we received a valid response, convert the result to an array of channels
        if ($result && !empty($result['rows'])) {
            foreach ($result['rows'] as $channel) {
                // Collect channel data for each active channel 
                $channels[] = [
                    'uuid'               => $channel['uuid'] ?? '',
                    'direction'          => $channel['direction'] ?? '',
                    'created'            => $channel['created'] ?? '',
                    'created_epoch'      => $channel['created_epoch'] ?? '',
                    'name'               => $channel['name'] ?? '',
                    'state'              => $channel['state'] ?? '',
                    'cid_name'           => $channel['cid_name'] ?? '',
                    'cid_num'            => $channel['cid_num'] ?? '',
                    'ip_addr'            => $channel['ip_addr'] ?? '',
                    'dest'               => $channel['dest'] ?? '',
                    'application'        => $channel['application'] ?? '',
                    'application_data'   => $channel['application_data'] ?? '',
                    'dialplan'           => $channel['dialplan'] ?? '',
                    'context'            => $channel['context'] ?? '',
                    'read_codec'         => $channel['read_codec'] ?? '',
                    'read_rate'          => $channel['read_rate'] ?? '',
                    'read_bit_rate'      => $channel['read_bit_rate'] ?? '',
                    'write_codec'        => $channel['write_codec'] ?? '',
                    'write_rate'         => $channel['write_rate'] ?? '',
                    'write_bit_rate'     => $channel['write_bit_rate'] ?? '',
                    'secure'             => $channel['secure'] ?? '',
                    'hostname'           => $channel['hostname'] ?? '',
                    'presence_id'        => $channel['presence_id'] ?? '',
                    'presence_data'      => $channel['presence_data'] ?? '',
                    'accountcode'        => $channel['accountcode'] ?? '',
                    'callstate'          => $channel['callstate'] ?? '',
                    'callee_name'        => $channel['callee_name'] ?? '',
                    'callee_num'         => $channel['callee_num'] ?? '',
                    'callee_direction'   => $channel['callee_direction'] ?? '',
                    'call_uuid'          => $channel['call_uuid'] ?? '',
                    'sent_callee_name'   => $channel['sent_callee_name'] ?? '',
                    'sent_callee_num'    => $channel['sent_callee_num'] ?? '',
                    'initial_cid_name'   => $channel['initial_cid_name'] ?? '',
                    'initial_cid_num'    => $channel['initial_cid_num'] ?? '',
                    'initial_ip_addr'    => $channel['initial_ip_addr'] ?? '',
                    'initial_dest'       => $channel['initial_dest'] ?? '',
                    'initial_dialplan'   => $channel['initial_dialplan'] ?? '',
                    'initial_context'    => $channel['initial_context'] ?? '',
                ];
            }
        }


        return collect($channels);
    }

    function killChannel($uuid, bool $disconnect = true)
    {
        // Check if the 'esl' extension is loaded
        if (!extension_loaded('esl')) {
            throw new \Exception("Freeswitch PHP ESL module is not loaded. Contact administrator");
        }

        $cmd = "uuid_kill " . $uuid;
        $result = $this->executeCommand($cmd, $disconnect);

        return $result;
    }

    /** Called only after uuid_kill could not locate this specific listed channel. */
    public function clearStaleChannelEntry(array $channel): bool
    {
        $uuid = $channel['uuid'];
        $epoch = (string) ($channel['created_epoch'] ?? '');
        if (! Str::isUuid($uuid) || ! ctype_digit($epoch)) {
            return false;
        }

        // Preserve the authorized context as a single ESL argument, including an empty context.
        $context = 'x' . bin2hex($channel['context']);
        $reply = $this->executeCommand("lua clear_stale_channel.lua $uuid $epoch $context", false);

        return $reply === '+OK absent';
    }


    /** @param array<string, string> $filters Positive socket filters (matched as OR). */
    public function subscribeToEvents($eventType, $events, array $filters = [])
    {
        try {
            // Install filters before enabling delivery on this connection.
            $commands = [];
            foreach ($filters as $header => $value) {
                $commands[] = 'filter '.$header.' '.$value;
            }
            $commands[] = 'event '.$eventType.' '.$events;

            foreach ($commands as $command) {
                $reply = $this->conn->sendRecv($command);
                $text = $reply ? trim((string) $reply->getHeader('Reply-Text')) : '';
                if (! str_starts_with($text, '+OK')) {
                    throw new \RuntimeException($text ?: 'No FreeSWITCH subscription acknowledgement');
                }
            }
            return true;
        } catch (\Throwable $e) {
            $this->disconnect();
            logger()->error("Failed to subscribe to events: " . $e->getMessage());
            return false;
        }
    }

    public function listen(callable $callback)
    {
        $nullCount = 0;

        while (true) {
            try {
                if (!$this->isConnected()) {
                    throw new \Exception('ESL disconnected');
                }

                $event = $this->conn->recvEvent();

                if (!$event) {
                    $nullCount++;

                    // After 100 nulls (~10 seconds), assume we're stuck
                    if ($nullCount >= 100) {
                        throw new \Exception('ESL stuck or disconnected (too many null events)');
                    }

                    usleep(100000); // 100ms
                    continue;
                }

                // Reset null counter after valid event
                $nullCount = 0;

                $callback($event);
            } catch (\Throwable $e) {
                logger()->error("ESL listen error: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
                $this->disconnect(); // ✅ Always disconnect on any error
                throw $e; // bubble up to force reconnect
            }
        }
    }



    function convertEslResponse($eslEvent)
    {
        $response = trim($eslEvent->getBody());

        // Check for '+OK Job-UUID' pattern and extract the Job-UUID
        if (preg_match('/^\+OK Job-UUID: ([a-f0-9-]+)$/i', $response, $matches)) {
            return ['job_uuid' => $matches[1]];
        }

        // Check for '+OK <uuid>' format (response without 'Job-UUID')
        if (preg_match('/^\+OK ([a-f0-9-]+)$/i', $response, $matches)) {
            return $matches[1];
        }

        if ($response === '+OK') {
            return null;
        }

        if ($response === 'Invalid Profile!') {
            return null;
        }

        if ($response !== '') {
            // Check if the response is a valid JSON string
            if ($this->isValidJson($response)) {
                return json_decode($response, true); // Decode JSON response as an associative array
            }

            // XML attributes can contain pipes, notably PCRE alternatives in translate.conf.
            if (str_starts_with($response, '<')) {
                return $this->convertEslResponseToXml($response);
            }

            // Check if the response contains CSV-like data
            if (strpos($response, '|') !== false) {
                return $this->convertEslResponseToArray($response);
            }

            if (!str_starts_with($response, '<')) {
                return $response;
            }

            // Assume XML otherwise
            return $this->convertEslResponseToXml($response);
        }

        throw new \Exception("Invalid response format.");
    }

    private function convertEslResponseToXml($responseBody)
    {
        // logger($responseBody);
        try {
            $xml = simplexml_load_string($responseBody);

            if ($xml === false) {
                return null;
            }

            return $xml;
        } catch (\Exception $e) {
            logger($e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            return null;
        }
    }

    private function convertEslResponseToArray($responseBody)
    {
        $lines = explode("\n", trim($responseBody));
        $headers = explode('|', array_shift($lines));
        $data = [];

        foreach ($lines as $line) {
            if (strpos($line, '+OK') === 0) {
                continue;
            }

            $row = explode('|', $line);
            $data[] = array_combine($headers, $row);
        }

        return $data;
    }

    private function handleResponseErrors($eslEvent)
    {
        if (preg_match('/^-ERR\b/', ltrim($eslEvent->getBody()))) {
            throw new \Exception("ESL API Error: " . $eslEvent->getBody());
        }
    }

    // Helper function to check if a string is a valid JSON
    function isValidJson($string)
    {
        json_decode($string);
        return (json_last_error() === JSON_ERROR_NONE);
    }
}
