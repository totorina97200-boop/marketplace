<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailBehavior;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, MustVerifyEmailBehavior, Notifiable;

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    // COMMANDES DU CLIENT
    public function commandes(): HasMany
    {
        return $this->hasMany(Commande::class);
    }

    // BOUTIQUE DU COMMERÇANT
    public function boutique(): HasOne
    {
        return $this->hasOne(Boutique::class);
    }

    // AVIS LAISSÉS PAR LE CLIENT
    public function avis(): HasMany
    {
        return $this->hasMany(Avis::class);
    }

    public function favoris(): BelongsToMany
    {
        return $this->belongsToMany(Produit::class, 'favoris', 'user_id', 'produit_id')
            ->withTimestamps();
    }

    public function conversationsClient(): HasMany
    {
        return $this->hasMany(Conversation::class, 'client_id');
    }

    public function adminEventsAsActor(): HasMany
    {
        return $this->hasMany(AdminUserEvent::class, 'actor_id');
    }

    public function adminEventsAsSubject(): HasMany
    {
        return $this->hasMany(AdminUserEvent::class, 'subject_id');
    }
}
