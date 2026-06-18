<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        /** @var \App\Models\Workspace $workspace */
        $workspace = app('current_workspace');
        $settings  = $workspace->settings ?? [];

        return response()->json([
            'primary_color'   => $settings['primary_color'] ?? '#4f46e5',
            'secondary_color' => $settings['secondary_color'] ?? null,
            'logo_url'        => $settings['logo_url'] ?? null,
            'font_family'     => $settings['font_family'] ?? 'Inter, sans-serif',
            'webhook_url'     => $settings['webhook_url'] ?? null,
            // Record-key configuration. `silabic_key_authorized` is the
            // developer-only gate; `key_mode` toggles numeric vs syllabic keys.
            'silabic_key_authorized' => (bool) ($settings['silabic_key_authorized'] ?? false),
            'key_mode'        => $settings['key_mode'] ?? 'numeric',
            'plan'            => $workspace->plan ?? 'free',
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var \App\Models\Workspace $workspace */
        $workspace = app('current_workspace');

        $validated = $request->validate([
            'primary_color'   => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'secondary_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            // Accept either a remote URL or an inline data: URI (logo uploaded
            // from the device, downscaled client-side to a small base64 image).
            'logo_url'        => ['nullable', 'string', 'max:300000', 'regex:#^(https?://|data:image/(png|jpe?g|webp|svg\+xml);base64,)#i'],
            'font_family'     => ['nullable', 'string', 'max:100'],
            'webhook_url'     => ['nullable', 'url', 'max:500'],
            'silabic_key_authorized' => ['nullable', 'boolean'],
            'key_mode'        => ['nullable', 'in:numeric,silabic'],
        ]);

        $settings = $workspace->settings ?? [];

        // Syllabic mode is only selectable when the workspace is authorised
        // (developer gate). Effective flag = incoming value, else stored.
        $authorised = array_key_exists('silabic_key_authorized', $validated)
            ? (bool) $validated['silabic_key_authorized']
            : (bool) ($settings['silabic_key_authorized'] ?? false);

        if (($validated['key_mode'] ?? null) === 'silabic' && ! $authorised) {
            $validated['key_mode'] = 'numeric';
        }

        // Keys present with an explicit null are unset (e.g. removing the logo);
        // keys absent from the request keep their stored value.
        foreach ($validated as $key => $value) {
            if ($value === null) {
                unset($settings[$key]);
            } else {
                $settings[$key] = $value;
            }
        }

        $workspace->update(['settings' => $settings]);

        return response()->json(['message' => 'Settings updated.']);
    }
}
