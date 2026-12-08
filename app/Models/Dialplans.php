<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;

class Dialplans extends Model
{
    use HasFactory, \App\Models\Traits\TraitUuid;

    public const TIME_CONDITION_APP_UUID = '4b821450-926b-175a-af93-a03c441818b1';

    protected $table = "v_dialplans";

    public $timestamps = false;

    protected $primaryKey = 'dialplan_uuid';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'domain_uuid',
        'dialplan_uuid',
        'app_uuid',
        'hostname',
        'dialplan_name',
        'dialplan_destination',
        'dialplan_number',
        'dialplan_context',
        'dialplan_continue',
        'dialplan_xml',
        'dialplan_order',
        'dialplan_enabled',
        'dialplan_description',
        'insert_date',
        'insert_user',
        'update_date',
        'update_user',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct();
        $this->attributes['domain_uuid'] = Session::get('domain_uuid');
        $this->attributes['insert_date'] = date('Y-m-d H:i:s');
        $this->attributes['insert_user'] = Session::get('user_uuid');
        $this->fill($attributes);
    }

    /**
     * Get the dialplan details this Dialplan object associated with.
     *  returns Eloquent Object
     */
    public function dialplan_details()
    {
        return $this->hasMany(DialplanDetails::class,'dialplan_uuid','dialplan_uuid');
    }

    public function domain()
    {
        return $this->belongsTo(Domain::class, 'domain_uuid', 'domain_uuid');
    }

    public function fax()
    {
        return $this->hasOne(Faxes::class,'dialplan_uuid','dialplan_uuid');
    }

    public function scopeRoutingDestination(Builder $query): Builder
    {
        return $query->where('dialplan_enabled', 'true')
            ->where('dialplan_destination', 'true')
            ->where('dialplan_number', '<>', '');
    }

    public function isRoutingDestination(): bool
    {
        return $this->dialplan_enabled && in_array($this->dialplan_destination, [true, 'true'], true)
            && filled($this->dialplan_number);
    }

    /**
     * Force to use it, cause laravel's casting method doesn't determine string 'false' as a valid boolean value.
     *
     * @param  string|null  $value
     * @return bool
     */
    public function getDialplanEnabledAttribute(?string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Set the dialplan_enabled attribute.
     *
     * @param  bool $value
     * @return void
     */
    public function setDialplanEnabledAttribute($value): void
    {
        $this->attributes['dialplan_enabled'] = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
    }
}
