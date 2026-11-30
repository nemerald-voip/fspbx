<?php

namespace App\Exports;

use App\Models\Destinations;
use App\Services\PhoneNumberAccessService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class PhoneNumbersExport implements FromCollection, WithHeadings
{
    public function headings(): array
    {
        // Match the spec (prefix, phone number, destination, description)
        return ['country_code', 'phone_number', 'destination', 'description'];
    }

    public function collection(): Collection
    {
        return app(PhoneNumberAccessService::class)->listingQuery()
            ->get(['domain_uuid', 'destination_prefix', 'destination_number', 'destination_actions', 'destination_description'])
            ->map(fn (Destinations $number) => [
                'country_code' => $number->destination_prefix,
                'phone_number' => $number->destination_number_formatted,
                'destination' => $this->buildDestinationLabel($number),
                'description' => $number->destination_description,
            ]);
    }

    private function buildDestinationLabel($r): string
    {
        $parts = [];
        $options = $r->routing_options ?? null;

        if (is_array($options) && !empty($options)) {
            foreach ($options as $opt) {
                $type = $opt['type'] ?? null;
                $ext = $opt['extension'] ?? null;

                if ($type || $ext) {
                    $labelBits = [];
                    if (!empty($type)) {
                        $labelBits[] = "Type: {$type}";
                    }
                    if (!empty($ext)) {
                        $labelBits[] = "Extension: {$ext}";
                    }
                    // Add the formatted string to the main parts array
                    $parts[] = implode(', ', $labelBits);
                }
            }
        }

        // Returns the joined string, or an empty string "" if $parts is empty
        return implode(' | ', $parts);
    }

}
