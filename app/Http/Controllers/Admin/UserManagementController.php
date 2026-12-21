<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUserEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', Rule::in(['admin', 'commercant', 'client'])],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
        ]);

        $users = User::query()
            ->with('boutique')
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where(
                'is_active',
                $status === 'active'
            ))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'filters'));
    }

    public function show(User $user): View
    {
        $user->load('boutique');
        $events = AdminUserEvent::query()
            ->with('actor')
            ->where('subject_id', $user->id)
            ->latest()
            ->paginate(20);

        return view('admin.users.show', compact('user', 'events'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(['admin', 'commercant', 'client'])],
            'is_active' => ['required', 'boolean'],
            'suspension_reason' => ['nullable', 'string', 'max:500', 'required_if:is_active,0'],
        ]);
        $isActive = (bool) $data['is_active'];

        if ($request->user()->is($user)
            && ($data['role'] !== 'admin' || ! $isActive)) {
            throw ValidationException::withMessages([
                'role' => 'Vous ne pouvez pas modifier votre propre rôle ni suspendre votre compte.',
            ]);
        }

        if ($data['role'] === 'commercant' && ! $user->boutique()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'Un compte commerçant doit posséder une boutique associée.',
            ]);
        }

        $emailChanged = false;

        DB::transaction(function () use ($request, $user, $data, $isActive, &$emailChanged): void {
            $accessLock = DB::table('admin_access_locks')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();

            if ($accessLock === null) {
                throw new RuntimeException('Le verrou de gestion des administrateurs est absent.');
            }

            $managedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $wasActiveAdministrator = $managedUser->role === 'admin' && $managedUser->is_active;
            $willBeActiveAdministrator = $data['role'] === 'admin' && $isActive;

            if ($wasActiveAdministrator && ! $willBeActiveAdministrator) {
                $activeAdministratorCount = User::query()
                    ->where('role', 'admin')
                    ->where('is_active', true)
                    ->count();

                if ($activeAdministratorCount <= 1) {
                    throw ValidationException::withMessages([
                        'role' => 'Le dernier administrateur actif ne peut pas être suspendu ni rétrogradé.',
                    ]);
                }
            }

            $before = [
                'name' => $managedUser->name,
                'email' => $managedUser->email,
                'role' => $managedUser->role,
                'is_active' => (bool) $managedUser->is_active,
                'suspension_reason' => $managedUser->suspension_reason,
            ];
            $emailChanged = $managedUser->email !== $data['email'];
            $after = [
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $data['role'],
                'is_active' => $isActive,
                'suspension_reason' => $isActive ? null : $data['suspension_reason'],
            ];

            if ($emailChanged) {
                $before['email_verified_at'] = $managedUser->email_verified_at?->toISOString();
                $after['email_verified_at'] = null;
            }

            $changes = [];

            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $changes[$field] = ['before' => $before[$field], 'after' => $value];
                }
            }

            if ($changes === []) {
                return;
            }

            $managedUser->forceFill($after)->save();

            AdminUserEvent::query()->create([
                'actor_id' => $request->user()->id,
                'subject_id' => $managedUser->id,
                'action' => match (true) {
                    array_key_exists('is_active', $changes) && $isActive => 'reactivated',
                    array_key_exists('is_active', $changes) => 'suspended',
                    array_key_exists('role', $changes) => 'role_changed',
                    default => 'profile_updated',
                },
                'changes' => $changes,
            ]);
        });

        if ($emailChanged) {
            $user->refresh()->sendEmailVerificationNotification();

            return redirect()
                ->route('verification.notice')
                ->with('status', 'verification-link-sent');
        }

        return redirect()
            ->route('admin.users.show', $user)
            ->with('success', 'Le compte utilisateur a été mis à jour et journalisé.');
    }
}
