<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactSubmission;
use App\Models\SiteContactSetting;
use App\Models\SiteContactSettingEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function index(): View
    {
        $settings = SiteContactSetting::current();
        $submissions = ContactSubmission::query()
            ->latest('created_at')
            ->limit(50)
            ->get();
        $submissions->load('mailEvents.actor');
        $events = SiteContactSettingEvent::query()
            ->with('actor')
            ->latest('created_at')
            ->limit(25)
            ->get();

        return view('admin.contact.index', compact('settings', 'submissions', 'events'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'title' => ['required', 'string', 'max:150'],
            'instructions' => ['required', 'string', 'max:2000'],
            'recipient_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'postal_address' => ['nullable', 'string', 'max:1000'],
            'availability_hours' => ['nullable', 'string', 'max:255'],
            'social_links' => ['nullable', 'array', 'max:10'],
            'social_links.*' => ['array:label,url'],
            'social_links.*.label' => ['required', 'string', 'max:80'],
            'social_links.*.url' => ['required', 'url:http,https', 'max:2048'],
            'show_email' => ['sometimes', 'boolean'],
            'show_phone' => ['sometimes', 'boolean'],
            'show_address' => ['sometimes', 'boolean'],
            'show_hours' => ['sometimes', 'boolean'],
            'show_social_links' => ['sometimes', 'boolean'],
        ]);

        $settings = SiteContactSetting::current();
        $values = [
            ...$data,
            'social_links' => $data['social_links'] ?? [],
            'show_email' => $request->boolean('show_email'),
            'show_phone' => $request->boolean('show_phone'),
            'show_address' => $request->boolean('show_address'),
            'show_hours' => $request->boolean('show_hours'),
            'show_social_links' => $request->boolean('show_social_links'),
        ];
        $changedFields = collect($values)
            ->filter(fn ($value, $key) => $settings->getAttribute($key) !== $value)
            ->keys()
            ->all();

        if ($changedFields !== []) {
            DB::transaction(function () use ($settings, $values, $changedFields, $request): void {
                $settings->update($values);
                SiteContactSettingEvent::query()->create([
                    'actor_id' => $request->user()->id,
                    'changed_fields' => $changedFields,
                ]);
            });
        }

        return back()->with('success', $changedFields === []
            ? 'Les informations de contact sont déjà à jour.'
            : 'La page Contact a été mise à jour et journalisée.');
    }
}
