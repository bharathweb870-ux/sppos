<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\BusinessType;
use App\Models\ModuleCompatibility;
use Illuminate\Support\Facades\DB;

class ModuleManager
{
    public function __construct(private readonly ModuleRegistry $registry) {}

    public function isEnabled(int $businessId, string $key): bool
    {
        return (bool) BusinessModule::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('module_key', $key)
            ->value('is_enabled');
    }

    public function enable(int $businessId, string $key, array $settings = []): BusinessModule
    {
        return DB::transaction(function () use ($businessId, $key, $settings) {
            $row = BusinessModule::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('module_key', $key)
                ->first();

            if ($row === null) {
                $row = new BusinessModule(['module_key' => $key, 'is_enabled' => true, 'settings' => $settings]);
                $row->business_id = $businessId;
                $row->save();
            } else {
                $row->is_enabled = true;
                if ($settings !== []) {
                    $row->settings = array_merge($row->settings ?? [], $settings);
                }
                $row->save();
            }

            return $row;
        });
    }

    public function disable(int $businessId, string $key): void
    {
        BusinessModule::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('module_key', $key)
            ->update(['is_enabled' => false]);
    }

    public function settings(int $businessId, string $key): array
    {
        $row = BusinessModule::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('module_key', $key)
            ->first();

        return $row?->settings ?? [];
    }

    public function enabledFor(int $businessId): array
    {
        return BusinessModule::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('is_enabled', true)
            ->pluck('module_key')
            ->all();
    }

    /**
     * Module keys that match a business type slug.
     * Platform Admin compatibility overrides take priority when defined for a type.
     *
     * @return array<int, string>
     */
    public function keysForBusinessType(?string $typeSlug): array
    {
        if ($typeSlug === null || $typeSlug === '') {
            return [];
        }

        $typeId = BusinessType::query()->where('slug', $typeSlug)->value('id');
        if ($typeId !== null) {
            $overrides = ModuleCompatibility::query()
                ->where('business_type_id', $typeId)
                ->get();

            if ($overrides->isNotEmpty()) {
                return $overrides
                    ->where('is_compatible', true)
                    ->pluck('module_key')
                    ->filter(fn ($key) => $this->registry->get($key) !== null)
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        $keys = [];
        foreach ($this->registry->all() as $key => $info) {
            if (in_array($typeSlug, $info['business_types'] ?? [], true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Replace compatibility overrides for one business type.
     *
     * @param  array<int, string>  $moduleKeys
     */
    public function setCompatibility(int $businessTypeId, array $moduleKeys): void
    {
        DB::transaction(function () use ($businessTypeId, $moduleKeys) {
            foreach ($this->registry->keys() as $key) {
                ModuleCompatibility::query()->updateOrCreate(
                    ['module_key' => $key, 'business_type_id' => $businessTypeId],
                    ['is_compatible' => in_array($key, $moduleKeys, true)]
                );
            }
        });
    }

    /**
     * Enable every module that matches the business type of this business.
     *
     * @return array<int, string> The enabled module keys.
     */
    public function enableForBusinessType(Business $business): array
    {
        $keys = $this->keysForBusinessType($business->type?->slug);

        foreach ($keys as $key) {
            $this->enable((int) $business->id, $key);
        }

        return $keys;
    }
}
