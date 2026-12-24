<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessType;
use App\Services\BusinessProvisioner;
use App\Services\PosTemplateResolver;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        $categories = BusinessCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $businessTypes = BusinessType::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->with('posTemplate')
            ->orderBy('name')
            ->get();

        return view('auth.register', [
            'businessCategories' => $categories,
            'businessTypes' => $businessTypes,
            'currencies' => ['USD', 'EUR', 'GBP', 'INR', 'NGN', 'KES', 'GHS', 'ZAR', 'AED', 'AUD', 'CAD', 'SAR', 'PKR', 'BDT', 'PHP', 'IDR', 'MYR', 'LKR'],
            'timezones' => [
                'UTC', 'Africa/Lagos', 'Africa/Nairobi', 'Africa/Johannesburg', 'Asia/Dubai', 'Asia/Karachi',
                'Asia/Kolkata', 'Asia/Dhaka', 'Asia/Manila', 'Asia/Jakarta', 'Asia/Kuala_Lumpur',
                'Europe/London', 'Europe/Berlin', 'America/New_York', 'America/Chicago', 'Australia/Sydney',
            ],
            'registrationToken' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, BusinessProvisioner $provisioner, PosTemplateResolver $templates): RedirectResponse
    {
        $token = trim((string) $request->input('registration_token', ''));

        // A repeated submit with the same token returns the first workspace instead of creating a duplicate.
        if ($token !== '') {
            $existing = Business::query()->where('registration_token', $token)->first();
            if ($existing instanceof Business) {
                $owner = $existing->owner;
                if ($owner !== null) {
                    Auth::login($owner);
                    $request->session()->regenerate();
                    $request->session()->put('current_business_id', $existing->id);

                    return redirect()->route('verification.notice')
                        ->with('status', 'This registration was already submitted. Continue with your workspace.');
                }
            }
        }

        $categoryId = (int) $request->input('business_category_id', 0);

        $data = Validator::make($request->all(), [
            'business_name' => ['required', 'string', 'max:150'],
            'business_category_id' => [
                'required', 'integer',
                Rule::exists('business_categories', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'business_type_id' => [
                'required', 'integer',
                Rule::exists('business_types', 'id')->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->where('business_category_id', $categoryId)),
            ],
            'registration_token' => ['required', 'string', 'max:80', 'unique:businesses,registration_token'],
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'mobile' => ['required', 'string', 'max:30'],
            'country' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'business_type_id.exists' => 'Select an active business type that belongs to the selected category.',
        ])->validate();

        $type = BusinessType::query()
            ->where('is_active', true)
            ->where('business_category_id', $data['business_category_id'])
            ->find($data['business_type_id']);

        if ($type === null) {
            return back()->withInput()->withErrors([
                'business_type_id' => 'Select an active business type that belongs to the selected category.',
            ]);
        }

        $template = $templates->resolveForRegistration($type);
        if ($template === null) {
            return back()->withInput()->withErrors([
                'business_type_id' => 'No active POS template is available for this business type.',
            ]);
        }

        $data['pos_template_id'] = $template->id;

        [$user, $business] = $provisioner->register($data);

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('current_business_id', $business->id);

        return redirect()->route('verification.notice');
    }
}
