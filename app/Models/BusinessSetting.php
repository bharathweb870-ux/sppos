<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class BusinessSetting extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'logo_path', 'invoice_prefix', 'tax_enabled', 'default_tax_rate', 'receipt_footer',
        'allow_negative_stock', 'stock_deduction_method', 'allow_expired_sale',
        'require_transfer_approval', 'recipe_deduction_timing',
        'service_charge_enabled', 'service_charge_rate', 'restaurant_receipt_width',
    ];

    protected function casts(): array
    {
        return [
            'tax_enabled' => 'boolean',
            'default_tax_rate' => 'decimal:2',
            'onboarding_state' => 'array',
            'onboarding_completed_at' => 'datetime',
            'allow_negative_stock' => 'boolean',
            'allow_expired_sale' => 'boolean',
            'require_transfer_approval' => 'boolean',
            'service_charge_enabled' => 'boolean',
            'service_charge_rate' => 'decimal:2',
        ];
    }
}
