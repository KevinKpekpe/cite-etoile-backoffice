<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateApplicationLogoRequest;
use App\Models\Setting;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ApplicationLogoController extends Controller
{
    public function show(SettingService $settings): BinaryFileResponse
    {
        $path = $settings->value('company', 'logo');
        $file = str_starts_with($path, 'branding/') && Storage::disk('public')->exists($path)
            ? Storage::disk('public')->path($path)
            : public_path('images/cite-etoile-logo-v1.png');

        return response()->file($file, ['Cache-Control' => 'no-cache, must-revalidate']);
    }

    public function update(UpdateApplicationLogoRequest $request, SettingService $settings): RedirectResponse
    {
        $path = $request->file('logo')->store('branding', 'public');
        try {
            $setting = Setting::query()->firstOrCreate(['setting_group' => 'company', 'setting_key' => 'logo'], ['value' => '', 'value_type' => 'string', 'is_public' => true]);
            $settings->update($setting, $request->user(), $path);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        return back()->with('status', __('branding.updated'));
    }
}
