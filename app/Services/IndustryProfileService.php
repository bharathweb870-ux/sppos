<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessType;

class IndustryProfileService
{
    public function forBusiness(?Business $business): array
    {
        if ($business === null) {
            return $this->fallback();
        }

        $type = $business->relationLoaded('type') ? $business->type : BusinessType::query()->find($business->business_type_id);

        return $this->forType($type);
    }

    public function forType(?BusinessType $type): array
    {
        if ($type === null) {
            return $this->fallback();
        }

        return $this->forSlug($type->slug, $type->name);
    }

    public function forSlug(?string $slug, ?string $label = null): array
    {
        if ($slug === null || $slug === '') {
            return $this->fallback();
        }

        $profileKey = config('industry_profiles.business_types.'.$slug);
        $profile = $profileKey !== null ? config('industry_profiles.profiles.'.$profileKey) : null;

        if ($profile === null) {
            $profile = config('industry_profiles.profiles.retail');
            $profileKey = 'retail';
        }

        return [
            'key' => $profileKey,
            'slug' => $slug,
            'label' => $profile['label'] ?? ($label ?? 'General'),
            'product_types' => $profile['product_types'] ?? ['standard'],
            'default_product_type' => $profile['default_product_type'] ?? 'standard',
            'attributes' => $profile['attributes'] ?? [],
            'units' => $profile['units'] ?? ['pcs'],
            'features' => array_merge($this->featureDefaults(), $profile['features'] ?? []),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allTypes(): array
    {
        return BusinessType::query()
            ->with(['category', 'posTemplate'])
            ->orderBy('id')
            ->get()
            ->map(function (BusinessType $type) {
                $profile = $this->forType($type);
                $profile['type'] = $type;
                $profile['modules'] = app(ModuleManager::class)->keysForBusinessType($type->slug);

                return $profile;
            })
            ->all();
    }

    private function featureDefaults(): array
    {
        return [
            'variants' => false,
            'barcode' => false,
            'batches' => false,
            'expiry' => false,
            'serials' => false,
            'imei' => false,
            'warranty' => false,
            'recipes' => false,
            'modifiers' => false,
            'wholesale' => false,
            'unit_conversion' => false,
            'rental' => false,
            'non_stock' => false,
            'warehouse' => true,
        ];
    }

    private function fallback(): array
    {
        return [
            'key' => 'retail',
            'slug' => null,
            'label' => 'General retail',
            'product_types' => ['standard'],
            'default_product_type' => 'standard',
            'attributes' => ['Brand', 'Barcode', 'Unit'],
            'units' => ['pcs', 'box', 'kg'],
            'features' => array_merge($this->featureDefaults(), ['barcode' => true]),
        ];
    }
}
