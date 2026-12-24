<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessType;
use App\Models\PosTemplate;

/**
 * Resolves the POS template for a business and provides a safe fallback
 * for legacy businesses that do not have a template assigned yet.
 */
class PosTemplateResolver
{
    public function forBusiness(Business $business): array
    {
        $template = null;

        if ($business->pos_template_id !== null) {
            $template = PosTemplate::query()->find($business->pos_template_id);
        }

        if (($template === null || ! $template->is_active) && $business->business_type_id !== null) {
            $type = BusinessType::query()->find($business->business_type_id);
            if ($type !== null && $type->pos_template_id !== null) {
                $candidate = PosTemplate::query()->find($type->pos_template_id);
                if ($candidate !== null && $candidate->is_active) {
                    $template = $candidate;
                }
            }
        }

        $isFallback = false;
        if ($template === null || ! $template->is_active) {
            $template = $this->defaultTemplate();
            $isFallback = true;
        }

        return $this->toArray($template, $isFallback);
    }

    public function forBusinessType(BusinessType $type): array
    {
        $template = $type->pos_template_id !== null
            ? PosTemplate::query()->find($type->pos_template_id)
            : null;

        $isFallback = false;
        if ($template === null || ! $template->is_active) {
            $template = $this->defaultTemplate();
            $isFallback = true;
        }

        return $this->toArray($template, $isFallback);
    }

    public function resolveForRegistration(BusinessType $type): ?PosTemplate
    {
        if ($type->pos_template_id !== null) {
            $template = PosTemplate::query()->find($type->pos_template_id);
            if ($template !== null && $template->is_active) {
                return $template;
            }
        }

        return PosTemplate::query()
            ->where('key', 'general-pos')
            ->where('is_active', true)
            ->first()
            ?? PosTemplate::query()->where('is_active', true)->orderBy('id')->first();
    }

    public function defaultTemplate(): PosTemplate
    {
        $template = PosTemplate::query()->where('key', 'general-pos')->where('is_active', true)->first()
            ?? PosTemplate::query()->where('is_active', true)->orderBy('id')->first();

        if ($template !== null) {
            return $template;
        }

        // Last-resort in-memory fallback when the database has no template rows.
        return new PosTemplate([
            'key' => 'general-pos',
            'name' => 'General POS',
            'layout_key' => 'standard_grid',
            'default_modules' => [],
            'default_attributes' => [],
            'default_units' => ['pcs'],
            'receipt_format' => '80mm',
            'inventory_mode' => 'standard',
            'is_active' => true,
        ]);
    }

    private function toArray(PosTemplate $template, bool $isFallback): array
    {
        return [
            'id' => $template->id,
            'key' => $template->key,
            'name' => $template->name,
            'description' => $template->description,
            'layout_key' => $template->layout_key,
            'default_modules' => $template->default_modules ?? [],
            'default_attributes' => $template->default_attributes ?? [],
            'default_units' => $template->default_units ?? [],
            'receipt_format' => $template->receipt_format,
            'inventory_mode' => $template->inventory_mode,
            'is_fallback' => $isFallback,
        ];
    }
}
