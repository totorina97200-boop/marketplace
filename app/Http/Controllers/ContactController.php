<?php

namespace App\Http\Controllers;

use App\Mail\ContactSubmissionReceived;
use App\Models\ContactSubmission;
use App\Models\ContactSubmissionMailEvent;
use App\Models\SiteContactSetting;
use App\Models\User;
use App\Notifications\SiteContactSubmitted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ContactController extends Controller
{
    public function show(): View
    {
        $settings = SiteContactSetting::current();

        return view('contact.show', compact('settings'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'website' => ['prohibited'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);
        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'subject' => $validated['subject'],
            'message' => $validated['message'],
        ];
        $settings = SiteContactSetting::current();
        $submission = ContactSubmission::query()->create([
            ...$data,
            'recipient_email' => $settings->recipient_email,
            'mail_status' => $settings->recipient_email ? 'pending' : 'not_configured',
        ]);

        if (! $submission->recipient_email) {
            $submission->mailEvents()->create([
                'status' => 'not_configured',
            ]);
        }

        User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->get()
            ->each(fn (User $administrator) => $administrator->notify(
                new SiteContactSubmitted($submission)
            ));

        if ($submission->recipient_email) {
            $this->sendContactNotification($submission->id, null);
        }

        $submission->refresh();
        $confirmation = $submission->mail_status === 'failed'
            ? 'Votre message est enregistré dans l’espace d’administration, mais le courriel de notification n’a pas pu être envoyé.'
            : 'Votre message a bien été transmis à l’administration.';

        return redirect()
            ->route('contact.show')
            ->with('success', $confirmation);
    }

    public function retryEmail(Request $request, ContactSubmission $submission): RedirectResponse
    {
        if ($submission->mail_status !== 'failed' || ! $submission->recipient_email) {
            return back()->with('error', 'Seul un courriel en échec avec destinataire peut être rejoué.');
        }

        $sent = $this->sendContactNotification($submission->id, $request->user()->id);

        return back()->with(
            $sent ? 'success' : 'error',
            $sent ? 'Le courriel a été envoyé.' : 'Le courriel n’a pas pu être envoyé; l’échec est journalisé.'
        );
    }

    private function sendContactNotification(int $submissionId, ?int $actorId): bool
    {
        $started = DB::transaction(function () use ($submissionId, $actorId): bool {
            $submission = ContactSubmission::query()
                ->lockForUpdate()
                ->findOrFail($submissionId);

            if (! in_array($submission->mail_status, ['pending', 'failed'], true)
                || ! $submission->recipient_email) {
                return false;
            }

            $submission->update([
                'mail_status' => 'pending',
                'mail_attempt_count' => $submission->mail_attempt_count + 1,
                'mail_last_error' => null,
            ]);
            $submission->mailEvents()->create([
                'actor_id' => $actorId,
                'status' => 'attempting',
                'recipient_email' => $submission->recipient_email,
            ]);

            return true;
        });

        if (! $started) {
            return false;
        }

        $submission = ContactSubmission::query()->findOrFail($submissionId);

        try {
            Mail::to($submission->recipient_email)->send(
                new ContactSubmissionReceived($submission)
            );
        } catch (Throwable $exception) {
            $publicError = 'Le fournisseur de courriel n’a pas confirmé la remise.';
            DB::transaction(function () use ($submission, $actorId, $publicError): void {
                $lockedSubmission = ContactSubmission::query()
                    ->lockForUpdate()
                    ->findOrFail($submission->id);
                $lockedSubmission->update([
                    'mail_status' => 'failed',
                    'mail_last_error' => $publicError,
                ]);
                $lockedSubmission->mailEvents()->create([
                    'actor_id' => $actorId,
                    'status' => 'failed',
                    'recipient_email' => $lockedSubmission->recipient_email,
                    'error_message' => $publicError,
                ]);
            });

            Log::warning('A site contact notification email could not be delivered.', [
                'contact_submission_id' => $submission->id,
                'exception_class' => $exception::class,
            ]);

            return false;
        }

        DB::transaction(function () use ($submission, $actorId): void {
            $lockedSubmission = ContactSubmission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);
            $lockedSubmission->update([
                'mail_status' => 'sent',
                'email_sent_at' => now(),
                'mail_last_error' => null,
            ]);
            $lockedSubmission->mailEvents()->create([
                'actor_id' => $actorId,
                'status' => 'sent',
                'recipient_email' => $lockedSubmission->recipient_email,
            ]);
        });

        return true;
    }
}
