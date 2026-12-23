<?php

namespace App\Console\Commands;

use App\Services\Cdr\CdrDiagnostics;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use JsonException;
use Symfony\Component\Console\Output\OutputInterface;
use UnexpectedValueException;

class ShowCdrDiagnostics extends Command
{
    protected $signature = 'cdr:diagnostics {domain_uuid} {xml_cdr_uuid}';
    protected $description = 'Show restricted troubleshooting data for one call leg in one account';

    public function handle(): int
    {
        $domain = $this->argument('domain_uuid');
        $leg = $this->argument('xml_cdr_uuid');
        if (!Str::isUuid($domain) || !Str::isUuid($leg)) {
            $this->error('Provide the account UUID and call leg UUID.');
            return self::INVALID;
        }
        if (!Schema::hasColumn('v_xml_cdr', 'cdr_diagnostics')) {
            $this->error('The CDR diagnostics migration has not been applied.');
            return self::FAILURE;
        }
        $row = DB::table('v_xml_cdr')->where('domain_uuid', $domain)->where('xml_cdr_uuid', $leg)
            ->first(['xml_cdr_uuid', 'leg', 'start_stamp', 'direction', 'duration', 'billsec',
                'hangup_cause', 'hangup_cause_q850', 'sip_hangup_disposition', 'bridge_uuid',
                'originating_leg_uuid', 'read_codec', 'write_codec', 'read_rate', 'write_rate', 'rtp_audio_in_mos',
                'network_addr', 'remote_media_ip', 'pdd_ms', 'cc_side', 'cc_cause', 'cc_cancel_reason',
                'cc_agent_bridged', 'record_length', 'cdr_diagnostics']);
        if (!$row || $row->cdr_diagnostics === null) {
            $this->error('No retained diagnostics for this account and leg.');
            return self::FAILURE;
        }
        try {
            $facts = CdrDiagnostics::expand($row->cdr_diagnostics);
            unset($row->cdr_diagnostics);
            $this->output->writeln(json_encode(['leg' => $row, 'diagnostics' => $facts],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        } catch (JsonException|UnexpectedValueException) {
            $this->error('Could not decode the stored diagnostics.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
