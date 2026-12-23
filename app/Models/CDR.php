<?php

namespace App\Models;

use App\Services\PhoneNumberService;
use Carbon\Carbon;
use libphonenumber\PhoneNumberFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CDR extends Model
{
    use HasFactory, \App\Models\Traits\TraitUuid;

    protected $table = "v_xml_cdr";

    public $timestamps = false;

    protected $primaryKey = 'xml_cdr_uuid';
    public $incrementing = false;
    protected $keyType = 'string';

    // Network endpoints and switch identities belong in the local diagnostic view only.
    protected $hidden = ['cdr_diagnostics'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'record_name',
    ];

    protected $appends = [
        'created_at_formatted',
        'caller_id_number_formatted',
        'caller_destination_formatted',
        'destination_number_formatted',
        'caller_id_name_formatted',
        'start_date',
        'start_time',
        'duration_formatted',
        'billsec_formatted',
        'waitsec_formatted',
        'call_disposition',
        'cc_result',
        // Add more as needed...
    ];

    public function getCreatedAtFormattedAttribute()
    {
        if (!$this->created_at || !$this->domain_uuid) return null;
        $timeZone = get_local_time_zone($this->domain_uuid);
        return Carbon::parse($this->created_at)->setTimezone($timeZone)->format(local_datetime_format($this->domain_uuid));
    }

    public function getCallerIdNumberFormattedAttribute()
    {
        return $this->caller_id_number ? app(PhoneNumberService::class)->formatForDomain(
            $this->caller_id_number,
            $this->domain_uuid,
            PhoneNumberFormat::NATIONAL
        ) : null;
    }

    public function getCallerIdNameFormattedAttribute()
    {
        // Preserve names: libphonenumber can also interpret letters as vanity numbers.
        if (!preg_match('/^\+?[0-9\s().-]+$/D', trim((string) $this->caller_id_name))) {
            return $this->caller_id_name;
        }

        return app(PhoneNumberService::class)->formatForDomain(
            $this->caller_id_name,
            $this->domain_uuid,
            PhoneNumberFormat::NATIONAL
        );
    }

    public function getCallerDestinationFormattedAttribute()
    {
        if ($this->caller_destination === null || $this->caller_destination === '') {
            return null;
        }
        return app(PhoneNumberService::class)->formatForDomain(
            $this->caller_destination,
            $this->domain_uuid,
            PhoneNumberFormat::NATIONAL
        );
    }

    public function getDestinationNumberFormattedAttribute()
    {
        if ($this->destination_number === null || $this->destination_number === '') {
            return null;
        }

        return app(PhoneNumberService::class)->formatForDomain(
            $this->destination_number,
            $this->domain_uuid,
            PhoneNumberFormat::NATIONAL
        );
    }

    public function getStartDateAttribute()
    {
        if (!$this->start_epoch || !$this->domain_uuid) return null;
        $timeZone = get_local_time_zone($this->domain_uuid);
        return Carbon::createFromTimestamp($this->start_epoch, 'UTC')->setTimezone($timeZone)->format(local_date_format($this->domain_uuid));
    }

    public function getStartTimeAttribute()
    {
        if (!$this->start_epoch || !$this->domain_uuid) return null;
        $timeZone = get_local_time_zone($this->domain_uuid);
        return Carbon::createFromTimestamp($this->start_epoch, 'UTC')->setTimezone($timeZone)->format(local_time_format($this->domain_uuid));
    }

    public function getAnswerTimeAttribute()
    {
        if (!$this->answer_epoch || !$this->domain_uuid) return null;
        $timeZone = get_local_time_zone($this->domain_uuid);
        return Carbon::createFromTimestamp($this->answer_epoch, 'UTC')->setTimezone($timeZone)->format(local_time_format($this->domain_uuid));
    }

    public function getEndTimeAttribute()
    {
        if (!$this->end_epoch || !$this->domain_uuid) return null;
        $timeZone = get_local_time_zone($this->domain_uuid);
        return Carbon::createFromTimestamp($this->end_epoch, 'UTC')->setTimezone($timeZone)->format(local_time_format($this->domain_uuid));
    }

    public function getDurationFormattedAttribute()
    {
        return $this->duration ? $this->getFormattedDuration($this->duration) : null;
    }

    public function getBillsecFormattedAttribute()
    {
        return $this->billsec ? $this->getFormattedDuration($this->billsec) : null;
    }

    public function getWaitsecFormattedAttribute()
    {
        if ($this->start_epoch && $this->answer_epoch) {
            return $this->getFormattedDuration($this->answer_epoch - $this->start_epoch);
        }
        return null;
    }

    public function getCallDispositionAttribute()
    {
        $dispositions = [
            'send_bye'    => 'The recipient hung up.',
            'recv_bye'    => 'The caller hung up.',
            'send_refuse' => 'The call was refused by the recipient (e.g., busy or unavailable).',
            'recv_refuse' => 'The call was refused by the recipient (e.g., busy or unavailable).',
            'send_cancel' => 'The call was canceled before it was answered.',
            'recv_cancel' => 'The call was canceled before it was answered.',
        ];

        if ($this->sip_hangup_disposition && $this->direction) {
            return $dispositions[$this->sip_hangup_disposition] ?? 'Unknown disposition.';
        }

        // When `sip_hangup_disposition` is null and `hangup_cause` is "ORIGINATOR_CANCEL",
        // but only if `call_disposition` hasn't been set yet
        if (is_null($this->sip_hangup_disposition) && $this->hangup_cause == "ORIGINATOR_CANCEL") {
            return 'The call was canceled before it was answered.';
        }

        // When `sip_hangup_disposition` is null and `hangup_cause` is "LOSE_RACE",
        // but only if `call_disposition` hasn't been set yet
        if (is_null($this->sip_hangup_disposition) && $this->hangup_cause == "LOSE_RACE") {
            return 'The call was answered somewhere else.';
        }

        return null;
    }


    public function getCcResultAttribute()
    {
        $outcome = \App\Services\QueueCallOutcome::fromAttributes($this->attributes);
        if ($outcome !== null) {
            return \App\Services\QueueCallOutcome::label($outcome);
        }

        if (($this->attributes['status'] ?? null) === 'callback_requested') {
            return __('Callback requested');
        }

        if ($this->cc_cause == 'answered') {
            return __('Answered');
        }

        if ($this->cc_cause === 'TIMEOUT') {
            return __('Queue timeout reached');
        }

        if ($this->cc_cause == 'cancel') {
            switch ($this->cc_cancel_reason) {
                case 'NONE':
                    return __("No specific reason");
                case 'NO_AGENT_TIMEOUT':
                    return __("No agents in queue");
                case 'BREAK_OUT':
                    return __("Abandoned");
                case 'EXIT_WITH_KEY':
                    return __("The caller pressed the exit key");
                case 'TIMEOUT':
                    return __("Queue timeout reached");
            }
        }
        return null;
    }

    public function getStatusAttribute($value)
    {
        return \App\Services\CdrStatus::fromAttributes($this->attributes);
    }

    public function getCcResultReasonAttribute(): ?string
    {
        return \App\Services\QueueCallOutcome::reason($this->attributes);
    }

    public function getFormattedDuration($value)
    {
        // Calculate hours, minutes, and seconds
        $hours = floor($value / 3600);
        $minutes = floor(($value % 3600) / 60);
        $seconds = $value % 60;

        // Format each component to be two digits with leading zeros if necessary
        $formattedHours = str_pad($hours, 2, "0", STR_PAD_LEFT);
        $formattedMinutes = str_pad($minutes, 2, "0", STR_PAD_LEFT);
        $formattedSeconds = str_pad($seconds, 2, "0", STR_PAD_LEFT);

        // Concatenate the formatted components
        $formattedDuration = $formattedHours . ':' . $formattedMinutes . ':' . $formattedSeconds;

        return $formattedDuration;
    }


    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    public function archive_recording()
    {
        return $this->hasOne(ArchiveRecording::class, 'xml_cdr_uuid', 'xml_cdr_uuid');
    }

    /**
     * Get domain that this model belongs to 
     */
    public function domain()
    {
        return $this->belongsTo(Domain::class, 'domain_uuid', 'domain_uuid');
    }

    /**
     * Get domain that this model belongs to 
     */
    public function extension()
    {
        return $this->belongsTo(Extensions::class, 'extension_uuid', 'extension_uuid');
    }

    public function callTranscription()
    {
        return $this->hasOne(CallTranscription::class, 'xml_cdr_uuid', 'xml_cdr_uuid');
    }

    public function relatedQueueCalls()
    {
        return $this->hasMany(CDR::class, 'cc_member_session_uuid', 'xml_cdr_uuid');
    }

    public function relatedRingGroupCalls()
    {
        return $this->hasMany(CDR::class, 'originating_leg_uuid', 'xml_cdr_uuid');
    }
}
