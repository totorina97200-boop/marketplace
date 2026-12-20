<?php

namespace App\Http\Controllers;

use App\Models\DataSubjectRequest;
use App\Models\DataSubjectRequestEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DataSubjectRequestController extends Controller
{
    public function create(): View
    {
        return view('legal.data-request', [
            'requestTypes' => [
                'access' => 'Accès',
                'rectification' => 'Rectification',
                'erasure' => 'Effacement',
                'restriction' => 'Limitation',
                'objection' => 'Opposition',
                'portability' => 'Portabilité',
                'other' => 'Autre demande',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'request_type' => ['required', Rule::in(DataSubjectRequest::TYPES)],
            'details' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $dataSubjectRequest = DB::transaction(function () use ($data, $request): DataSubjectRequest {
            $subjectRequest = DataSubjectRequest::create([
                'user_id' => $request->user()?->id,
                'email' => mb_strtolower($data['email']),
                'request_type' => $data['request_type'],
                'details' => $data['details'],
                'status' => 'pending',
                'submitted_at' => now(),
            ]);
            DataSubjectRequestEvent::create([
                'data_subject_request_id' => $subjectRequest->id,
                'actor_id' => $request->user()?->id,
                'from_status' => null,
                'to_status' => 'pending',
                'created_at' => now(),
            ]);

            return $subjectRequest;
        });

        return redirect()
            ->route('legal.data-requests.create')
            ->with('success', 'La demande a été enregistrée sous la référence '.$dataSubjectRequest->id.'. Son traitement doit être vérifié par une personne autorisée.');
    }
}
