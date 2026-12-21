<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Models\EmailTemplateEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmailTemplateController extends Controller
{
    public function index(): View
    {
        $templates = EmailTemplate::query()
            ->whereIn('template_key', array_keys(EmailTemplate::PLACEHOLDERS))
            ->orderBy('id')
            ->get();
        $events = EmailTemplateEvent::query()
            ->with(['actor', 'template'])
            ->latest('created_at')
            ->limit(50)
            ->get();

        return view('admin.notifications.email-templates', compact('templates', 'events'));
    }

    public function update(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        abort_unless(array_key_exists($emailTemplate->template_key, EmailTemplate::PLACEHOLDERS), 404);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $allowedPlaceholders = EmailTemplate::PLACEHOLDERS[$emailTemplate->template_key];
        preg_match_all('/\{\{([a-z_]+)\}\}/', $data['subject']."\n".$data['body'], $matches);

        foreach (array_unique($matches[1]) as $placeholder) {
            if (! in_array($placeholder, $allowedPlaceholders, true)) {
                throw ValidationException::withMessages([
                    'body' => 'Le modèle contient une variable qui n’est pas autorisée pour ce type de courriel.',
                ]);
            }
        }

        $changedFields = collect($data)
            ->filter(fn (string $value, string $key) => $emailTemplate->getAttribute($key) !== $value)
            ->keys()
            ->all();

        if ($changedFields !== []) {
            DB::transaction(function () use ($emailTemplate, $data, $changedFields, $request): void {
                $emailTemplate->update($data);
                EmailTemplateEvent::query()->create([
                    'email_template_id' => $emailTemplate->id,
                    'actor_id' => $request->user()->id,
                    'changed_fields' => $changedFields,
                    'created_at' => now(),
                ]);
            });
        }

        return back()->with('success', $changedFields === []
            ? 'Le modèle est déjà à jour.'
            : 'Le modèle de courriel a été enregistré et journalisé.');
    }
}
