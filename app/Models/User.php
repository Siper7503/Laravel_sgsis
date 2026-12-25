<?php

namespace App\Models;

use App\UserFunction;
use App\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserRole $role
 * @property UserFunction|null $organizational_function
 * @property bool $is_active
 * @property int $session_version
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected $attributes = [
        'session_version' => 1,
    ];

    protected static function booted(): void
    {
        static::updated(static function (User $user): void {
            if ($user->wasChanged(['two_factor_secret', 'two_factor_confirmed_at'])) {
                $user->tokens()->delete();
            }
        });
    }

    /**
     * Establishments this agent is assigned to.
     *
     * @return BelongsToMany<Etablissement, $this>
     */
    public function etablissements(): BelongsToMany
    {
        return $this->belongsToMany(
            Etablissement::class,
            'etablissement_agent',
            'agent_id',
            'etablissement_id',
        )->withTimestamps();
    }

    /**
     * Annual reports created by this user.
     *
     * @return HasMany<AnnualReport, $this>
     */
    public function annualReports(): HasMany
    {
        return $this->hasMany(AnnualReport::class, 'created_by');
    }

    /**
     * Annual report events performed by this user.
     *
     * @return HasMany<AnnualReportEvent, $this>
     */
    public function annualReportEvents(): HasMany
    {
        return $this->hasMany(AnnualReportEvent::class, 'actor_id');
    }

    /**
     * Final reports created by this user.
     *
     * @return HasMany<FinalReport, $this>
     */
    public function finalReports(): HasMany
    {
        return $this->hasMany(FinalReport::class, 'created_by');
    }

    /**
     * Final report events performed by this user.
     *
     * @return HasMany<FinalReportEvent, $this>
     */
    public function finalReportEvents(): HasMany
    {
        return $this->hasMany(FinalReportEvent::class, 'actor_id');
    }

    /**
     * Access changes made to this account.
     *
     * @return HasMany<UserAccessEvent, $this>
     */
    public function accessEvents(): HasMany
    {
        return $this->hasMany(UserAccessEvent::class);
    }

    /**
     * Access changes performed by this user.
     *
     * @return HasMany<UserAccessEvent, $this>
     */
    public function performedAccessEvents(): HasMany
    {
        return $this->hasMany(UserAccessEvent::class, 'actor_id');
    }

    /**
     * Discussions this user participates in.
     *
     * @return BelongsToMany<Discussion, $this>
     */
    public function discussions(): BelongsToMany
    {
        return $this->belongsToMany(Discussion::class, 'discussion_participants')
            ->withPivot('joined_at');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'organizational_function' => UserFunction::class,
            'is_active' => 'boolean',
            'session_version' => 'integer',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
