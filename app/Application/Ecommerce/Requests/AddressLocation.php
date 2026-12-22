<?php

namespace App\Application\Ecommerce\Requests;

final class AddressLocation
{
    public static function rules($longitude, string $prefix = ''): array
    {
        return [
            $prefix . 'latitude' => ['required', 'numeric', 'between:-90,90', function ($attribute, $value, $fail) use ($longitude) {
                if (is_numeric($longitude) && $longitude == 0 && $value == 0) {
                    $fail(__('ecommerce::ecommerce.location_selection_required'));
                }
            }],
            $prefix . 'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }
}
