<?php

namespace App\Console\Commands;

use App\Models\ProductVariant;
use App\Models\ProductVariantStock;
use App\Models\StockMovement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergeVariantDuplicates extends Command
{
    protected $signature = 'variants:merge-duplicates {--force : Apply the merge. Dry run by default.}';

    protected $description = 'Merge duplicate product variants by product_id, size and color.';

    public function handle(): int
    {
        if (! $this->option('force')) {
            $groups = DB::table('product_variants')
                ->select('product_id', 'size', 'color', DB::raw('COUNT(*) as duplicate_count'))
                ->whereNull('deleted_at')
                ->groupBy('product_id', 'size', 'color')
                ->having('duplicate_count', '>', 1)
                ->get();

            if ($groups->isEmpty()) {
                $this->info('No duplicate product variants found.');
                return self::SUCCESS;
            }

            $this->info('Found '.$groups->count().' duplicate group(s).');

            foreach ($groups as $group) {
                $variants = ProductVariant::query()
                    ->where('product_id', $group->product_id)
                    ->where('size', $group->size)
                    ->where('color', $group->color)
                    ->whereNull('deleted_at')
                    ->orderBy('id')
                    ->get();

                if ($variants->count() < 2) {
                    continue;
                }

                $keeper = $variants->first();
                $duplicates = $variants->slice(1);
                $duplicateIds = $duplicates->pluck('id')->map(fn ($id) => (int) $id)->all();

                $this->line('Product '.$group->product_id.' size '.($group->size === '' ? "''" : (string) $group->size).' color '.($group->color === '' ? "''" : (string) $group->color).': keep variant '.$keeper->id.', merge '.implode(', ', $duplicateIds).'.');
                $this->line('  Reference counts: sale_items='.DB::table('sale_items')->whereIn('variant_id', $duplicateIds)->count().', return_items=0, purchase_order_items='.DB::table('purchase_order_items')->whereIn('variant_id', $duplicateIds)->count().', product_variant_stocks='.DB::table('product_variant_stocks')->whereIn('product_variant_id', $duplicateIds)->count().', stock_movements=0.');
            }

            $this->info('Dry run only. Re-run with --force to apply.');
            return self::SUCCESS;
        }

        $mergedAny = false;

        DB::transaction(function () use (&$mergedAny) {
            $activeVariants = ProductVariant::query()
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            $groups = $activeVariants
                ->groupBy(fn (ProductVariant $variant) => $variant->product_id.'|'.$variant->size.'|'.$variant->color)
                ->filter(fn ($variants) => $variants->count() > 1);

            if ($groups->isEmpty()) {
                $this->info('No duplicate product variants found.');
                return;
            }

            $mergedAny = true;
            $this->info('Found '.$groups->count().' duplicate group(s).');

            foreach ($groups as $groupKey => $variants) {
                [$productId, $size, $color] = array_pad(explode('|', (string) $groupKey, 3), 3, '');

                $keeper = $variants->first();
                $duplicates = $variants->slice(1)->values();
                $duplicateIds = $duplicates->pluck('id')->map(fn ($id) => (int) $id)->all();

                $this->line('Product '.$productId.' size '.($size === '' ? "''" : (string) $size).' color '.($color === '' ? "''" : (string) $color).': keep variant '.$keeper->id.', merge '.implode(', ', $duplicateIds).'.');
                $this->line('  Reference counts: sale_items='.DB::table('sale_items')->whereIn('variant_id', $duplicateIds)->count().', return_items=0, purchase_order_items='.DB::table('purchase_order_items')->whereIn('variant_id', $duplicateIds)->count().', product_variant_stocks='.DB::table('product_variant_stocks')->whereIn('product_variant_id', $duplicateIds)->count().', stock_movements=0.');

                $allIds = array_merge([$keeper->id], $duplicateIds);

                $lockedVariants = ProductVariant::withTrashed()
                    ->whereIn('id', $allIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $keeperVariant = $lockedVariants->get($keeper->id);
                if ($keeperVariant === null) {
                    throw new \RuntimeException('Keeper variant not found.');
                }

                foreach ($duplicates as $duplicate) {
                    $duplicateStocks = ProductVariantStock::query()
                        ->where('product_variant_id', $duplicate->id)
                        ->lockForUpdate()
                        ->get();

                    $mergedByBranch = [];

                    foreach ($duplicateStocks as $duplicateStock) {
                        $branchId = (int) $duplicateStock->branch_id;
                        $mergedByBranch[$branchId] = bcadd(
                            (string) ($mergedByBranch[$branchId] ?? '0'),
                            (string) $duplicateStock->quantity,
                            3
                        );

                        $keeperStock = ProductVariantStock::query()
                            ->where('branch_id', $branchId)
                            ->where('product_variant_id', $keeperVariant->id)
                            ->lockForUpdate()
                            ->first();

                        if ($keeperStock === null) {
                            $keeperStock = new ProductVariantStock([
                                'business_id' => $keeperVariant->business_id,
                                'branch_id' => $branchId,
                                'product_variant_id' => $keeperVariant->id,
                                'quantity' => 0,
                            ]);
                            $keeperStock->save();
                            $keeperStock = ProductVariantStock::query()
                                ->whereKey($keeperStock->id)
                                ->lockForUpdate()
                                ->firstOrFail();
                        }

                        $keeperStock->quantity = bcadd((string) $keeperStock->quantity, (string) $duplicateStock->quantity, 3);
                        $keeperStock->save();

                        $duplicateStock->quantity = '0.000';
                        $duplicateStock->save();
                    }

                    foreach ($mergedByBranch as $branchId => $quantity) {
                        if (bccomp($quantity, '0', 3) === 0) {
                            continue;
                        }

                        $movement = new StockMovement([
                            'branch_id' => $branchId,
                            'product_id' => $keeperVariant->product_id,
                            'product_variant_id' => $keeperVariant->id,
                            'user_id' => null,
                            'type' => 'variant_merge',
                            'quantity_change' => $quantity,
                            'reference_type' => 'product_variant',
                            'reference_id' => $duplicate->id,
                            'reason' => 'Merged variant '.$duplicate->id.' into variant '.$keeperVariant->id.' (variants: '.implode(', ', $duplicateIds).').',
                        ]);
                        $movement->business_id = $keeperVariant->business_id;
                        $movement->save();
                    }

                    $duplicateModel = $lockedVariants->get($duplicate->id);
                    if ($duplicateModel !== null) {
                        $duplicateModel->merged_into_variant_id = $keeperVariant->id;
                        $duplicateModel->save();
                        $duplicateModel->delete();
                    }
                }

                $aggregate = ProductVariantStock::query()
                    ->where('product_variant_id', $keeperVariant->id)
                    ->sum('quantity');

                $keeperVariant->stock_quantity = (string) $aggregate;
                $keeperVariant->save();
            }
        });

        if (! $mergedAny) {
            return self::SUCCESS;
        }

        $this->info('Merge complete.');
        return self::SUCCESS;
    }
}
