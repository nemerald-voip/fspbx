<?php

namespace App\Models;

use App\Models\Traits\TraitUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Organization extends Model
{
    use \App\Traits\HasContactInfo, TraitUuid; 

    protected $primaryKey = 'organization_uuid';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'organization_uuid',
        'domain_uuid',
        'name',
        'website',
        'notes',
        'billing_provider',
        'billing_provider_customer_id',
        'billing_livemode',
        'billing_enabled',
        'billing_synced_at',
        'billing_last_sync_error',
        'billing_metadata',
        'billing_invoice_prefix',
        'billing_next_invoice_sequence',
    ];

    protected $casts = [
        'billing_livemode' => 'boolean',
        'billing_enabled' => 'boolean',
        'billing_synced_at' => 'datetime',
        'billing_metadata' => 'array',
        'billing_next_invoice_sequence' => 'integer',
    ];

    // Relationships
    public function contacts() {
        return $this->hasMany(Contact::class, 'organization_uuid');
    }
    
    public function addresses() {
        return $this->morphMany(ContactAddress::class, 'addressable');
    }

    public function emails() {
        return $this->morphMany(ContactEmail::class, 'emailable');
    }

    public static function releaseDomain(string $domainUuid): void
    {
        $owned = static::where('domain_uuid', $domainUuid);
        $addressBook = clone $owned;
        $columns = Schema::getColumnListing('organizations');
        foreach (['billing_domain_uuid', 'billing_provider_customer_id', 'billing_history_synced_at'] as $column) {
            if (in_array($column, $columns, true)) {
                $addressBook->whereNull($column);
            }
        }
        if (in_array('billing_enabled', $columns, true)) {
            $addressBook->where('billing_enabled', false);
        }
        // Older customers can have financial history even after billing was disabled or unlinked.
        foreach (['billing_quotes', 'billing_invoice_items', 'billing_invoices', 'billing_payments'] as $table) {
            if (Schema::hasTable($table)) {
                $addressBook->whereNotExists(fn ($q) => $q->from($table)
                    ->whereColumn($table.'.organization_uuid', 'organizations.organization_uuid'));
            }
        }
        foreach ($addressBook->lockForUpdate()->lazyById(100) as $organization) {
            if (! $organization->delete()) {
                throw new \RuntimeException('Could not remove the account-owned organization.');
            }
        }
        // Keep the customer identity and all financial records if it also had an address-book owner.
        if (in_array('billing_enabled', $columns, true) && Schema::hasColumn('contact_addresses', 'domain_uuid')) {
            DB::table('contact_addresses')->where('addressable_type', (new static)->getMorphClass())
                ->where('domain_uuid', $domainUuid)->whereIn('addressable_id', (clone $owned)->select('organization_uuid'))
                ->update(['domain_uuid' => null]);
        }
        $owned->toBase()->update(['domain_uuid' => null]);
        if (in_array('billing_domain_uuid', $columns, true)) {
            DB::table('organizations')->where('billing_domain_uuid', $domainUuid)->update(['billing_domain_uuid' => null]);
        }
    }

    public function billingSnapshot(): array
    {
        $email = $this->emails()->where('label', 'billing')->value('email_address')
            ?: $this->emails()->where('label', 'work')->value('email_address');
        $address = $this->addresses()->where('label', 'billing')->first()
            ?: $this->addresses()->where('label', 'main')->first();

        return [
            'organization_uuid' => $this->organization_uuid,
            'provider_customer_id' => $this->billing_provider_customer_id,
            'name' => $this->name,
            'email' => $email,
            'address' => $address ? [
                'line1' => $address->street,
                'line2' => $address->extended,
                'city' => $address->city,
                'state' => $address->region,
                'postal_code' => $address->postal_code,
                'country' => $address->country_code,
            ] : null,
        ];
    }

}
