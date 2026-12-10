<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DialplanTemplate extends Model
{
    // PostgreSQL generates the UUID. Eloquent reads it back with INSERT ... RETURNING.
    protected $primaryKey = 'template_uuid';
    protected $keyType = 'string';
    protected $fillable = ['template_key', 'type', 'name', 'dialplan_order', 'content'];
    protected $casts = ['enabled' => 'boolean'];
    protected $dateFormat = 'Y-m-d H:i:s.u';

    public static function canonicalIds(): Builder
    {
        return static::query()->select('template_uuid')->distinct(['template_key', 'type'])
            ->orderBy('template_key')->orderBy('type')
            ->oldest()->orderBy('template_uuid');
    }

    public function scopeCanonical(Builder $query): Builder
    {
        return $query->whereIn('template_uuid', static::canonicalIds());
    }
}
