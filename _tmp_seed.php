<?php
for ($i=1; $i<=20; $i++) {
    App\Models\Product::create([
        'business_type_id' => 6,
        'category_id' => 1,
        'name' => "Test Product $i",
        'sku' => "TP-$i",
        'unit' => 'pcs',
        'product_type' => 'standard',
        'cost_price' => 5,
        'selling_price' => 10 + $i,
        'track_stock' => false,
        'is_active' => true,
    ]);
}
echo "created 20\n";
