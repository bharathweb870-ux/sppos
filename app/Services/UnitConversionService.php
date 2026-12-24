<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use Illuminate\Validation\ValidationException;

/**
 * Validates unit relationships and converts decimal quantities with bcmath.
 */
class UnitConversionService
{
    public function findUnit(int $businessId, ?int $unitId = null, ?string $abbreviation = null): ?Unit
    {
        $query = Unit::query()
            ->withoutGlobalScope('business')
            ->where('is_active', true)
            ->where(function ($inner) use ($businessId) {
                $inner->where('business_id', $businessId)->orWhereNull('business_id');
            });

        if ($unitId !== null) {
            $query->whereKey($unitId);
        } elseif ($abbreviation !== null && $abbreviation !== '') {
            $query->where('abbreviation', strtolower($abbreviation));
        } else {
            return null;
        }

        // Prefer a business-specific unit over a shared global unit with the same code.
        return $query->orderByRaw('CASE WHEN business_id IS NULL THEN 1 ELSE 0 END')->first();
    }

    public function baseUnitForProduct(Product $product): ?Unit
    {
        if ($product->unit_id !== null) {
            $unit = Unit::query()->withoutGlobalScope('business')->find($product->unit_id);
            if ($unit !== null) {
                return $unit;
            }
        }

        if (! empty($product->unit)) {
            return $this->findUnit((int) $product->business_id, null, (string) $product->unit);
        }

        return null;
    }

    public function convert(string $quantity, Unit $from, Unit $to, ?Product $product = null): string
    {
        $quantity = $this->normalize($quantity);

        if ((int) $from->id === (int) $to->id) {
            return $quantity;
        }

        if ($from->category !== $to->category) {
            if ($product === null) {
                throw ValidationException::withMessages([
                    'unit' => 'Cannot convert '.$from->name.' to '.$to->name.' because their unit categories are not compatible.',
                ]);
            }
        }

        if ($product !== null) {
            $base = $this->baseUnitForProduct($product);

            if ($base !== null) {
                $fromFactor = $this->factorToBase($product, $from, $base);
                $toFactor = $this->factorToBase($product, $to, $base);

                if ($fromFactor !== null && $toFactor !== null) {
                    $inBase = bcmul($quantity, $fromFactor, 6);
                    $result = bcdiv($inBase, $toFactor, 6);

                    return $this->normalize($result);
                }
            }
        }

        if ($from->category !== $to->category) {
            throw ValidationException::withMessages([
                'unit' => 'Cannot convert '.$from->name.' to '.$to->name.' for this product. Add a product unit conversion first.',
            ]);
        }

        $fromFactor = (string) $from->conversion_factor;
        $toFactor = (string) $to->conversion_factor;

        if (bccomp($fromFactor, '0', 6) <= 0 || bccomp($toFactor, '0', 6) <= 0) {
            throw ValidationException::withMessages([
                'unit' => 'Unit conversion factors must be more than zero.',
            ]);
        }

        return $this->normalize(bcdiv(bcmul($quantity, $fromFactor, 6), $toFactor, 6));
    }

    public function convertToProductBase(string $quantity, ?Unit $fromUnit, Product $product): string
    {
        if ($fromUnit === null) {
            return $this->normalize($quantity);
        }

        $base = $this->baseUnitForProduct($product);

        if ($base === null || (int) $fromUnit->id === (int) $base->id) {
            return $this->normalize($quantity);
        }

        return $this->convert($quantity, $fromUnit, $base, $product);
    }

    public function convertFromProductBase(string $quantity, Unit $toUnit, Product $product): string
    {
        $base = $this->baseUnitForProduct($product);

        if ($base === null || (int) $toUnit->id === (int) $base->id) {
            return $this->normalize($quantity);
        }

        return $this->convert($quantity, $base, $toUnit, $product);
    }

    public function productUnitFactor(Product $product, Unit $unit): ?string
    {
        $row = ProductUnit::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $product->business_id)
            ->where('product_id', $product->id)
            ->where('unit_id', $unit->id)
            ->first();

        if ($row !== null) {
            return (string) $row->conversion_factor;
        }

        if ($unit->is_base) {
            return '1';
        }

        return null;
    }

    private function factorToBase(Product $product, Unit $unit, Unit $base): ?string
    {
        if ((int) $unit->id === (int) $base->id) {
            return '1';
        }

        $productFactor = $this->productUnitFactor($product, $unit);
        if ($productFactor !== null) {
            return $productFactor;
        }

        if ($unit->category === $base->category) {
            $baseFactor = (string) $base->conversion_factor;
            if (bccomp($baseFactor, '0', 6) <= 0) {
                return null;
            }

            return bcdiv((string) $unit->conversion_factor, $baseFactor, 6);
        }

        return null;
    }

    private function normalize(string $value): string
    {
        $value = trim($value);
        if (! is_numeric($value)) {
            throw ValidationException::withMessages(['quantity' => 'Enter a valid numeric quantity.']);
        }

        return rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.') ?: '0';
    }
}
