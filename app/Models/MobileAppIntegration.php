<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobileAppIntegration extends Model
{
    protected $primaryKey = 'provider';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['provider', 'credentials'];
    protected $casts = ['credentials' => 'encrypted:array'];
    protected $hidden = ['credentials'];
}
