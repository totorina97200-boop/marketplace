<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteConfiguration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class SiteConfigurationController extends Controller
{
    public function index(): View
    {
        $settings = SiteConfiguration::current();
        $events = $settings->events()
            ->with('actor')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('admin.site-configuration.index', [
            'settings' => $settings,
            'events' => $events,
            'currency' => strtoupper((string) config('services.stripe.currency', 'eur')),
            'locale' => app()->getLocale(),
            'timezone' => config('app.timezone'),
            'logoUrl' => $settings->logo_path
                ? Storage::disk('public')->url($settings->logo_path)
                : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'maintenance_enabled' => ['sometimes', 'boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['sometimes', 'boolean'],
        ]);

        $settings = SiteConfiguration::current();
        $previousLogo = $settings->logo_path;
        $logoPath = $previousLogo;

        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('site/branding', 'public');

            if (! is_string($logoPath)) {
                throw new RuntimeException('Le logo n’a pas pu être enregistré.');
            }
        } elseif ($request->boolean('remove_logo')) {
            $logoPath = null;
        }

        $values = [
            'site_name' => $data['site_name'],
            'description' => array_key_exists('description', $data)
                ? $data['description']
                : $settings->description,
            'logo_path' => $logoPath,
            'maintenance_enabled' => array_key_exists('maintenance_enabled', $data)
                ? $request->boolean('maintenance_enabled')
                : $settings->maintenance_enabled,
            'maintenance_message' => array_key_exists('maintenance_message', $data)
                ? $data['maintenance_message']
                : $settings->maintenance_message,
        ];
        $changedFields = collect($values)
            ->filter(fn ($value, $key) => $settings->getAttribute($key) !== $value)
            ->keys()
            ->all();

        if ($changedFields === []) {
            return back()->with('success', 'La configuration du site est déjà à jour.');
        }

        $settings->fill($values);

        try {
            DB::transaction(function () use ($settings, $changedFields, $request): void {
                $settings->save();
                $settings->events()->create([
                    'actor_id' => $request->user()->id,
                    'changed_fields' => $changedFields,
                    'snapshot' => Arr::only($settings->getAttributes(), [
                        'site_name',
                        'description',
                        'logo_path',
                        'maintenance_enabled',
                        'maintenance_message',
                    ]),
                    'created_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            if ($logoPath && $logoPath !== $previousLogo) {
                Storage::disk('public')->delete($logoPath);
            }

            throw $exception;
        }

        if ($previousLogo && $previousLogo !== $logoPath) {
            if (! Storage::disk('public')->delete($previousLogo)) {
                return back()->with('warning', 'Configuration enregistrée, mais l’ancien logo n’a pas pu être supprimé.');
            }
        }

        return back()->with('success', 'La configuration du site a été mise à jour.');
    }
}
