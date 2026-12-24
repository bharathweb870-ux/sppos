<?php

namespace App\Http\Controllers;

use App\Models\BusinessSetting;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class BusinessLogoController extends Controller
{
    /**
     * Serve the current tenant's logo from private storage to its members.
     */
    public function show(TenantContext $context): Response
    {
        $settings = BusinessSetting::query()->first();

        abort_if($settings === null || empty($settings->logo_path), 404);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($settings->logo_path), 404);

        return $disk->response($settings->logo_path);
    }
}
