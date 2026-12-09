<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;

class User extends Authenticatable implements HasPasskeys
{
    public const ROLES = ['admin', 'student', 'organisatie', 'vrijwilliger', 'donateur', 'gast'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithPasskeys, Notifiable;

    public function getPasskeyDisplayName(): string
    {
        return $this->name ?: $this->email;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'login_token_hash',
        'attendance_token',
        'donation_token',
        'discord_code',
        'discord_user_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'qr_codes_emailed_at' => 'datetime',
            'discord_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_present' => 'boolean',
            'fundraising_goal_cents' => 'integer',
        ];
    }

    public function isApproved(): bool
    {
        return $this->registration_status === 'approved';
    }

    /**
     * The student's personal goal, never lower than the event minimum, so goals saved before the minimum existed still count as at least that amount.
     */
    public function fundraisingGoalCents(): int
    {
        return max(
            $this->fundraising_goal_cents ?? (int) config('event.event.studentFundraising.goalCents'),
            (int) config('event.event.studentFundraising.minGoalCents'),
        );
    }

    /** @param Builder<User> $query */
    #[Scope]
    protected function sponsorable(Builder $query): void
    {
        $query->where('role', 'student')
            ->where('registration_status', 'approved')
            ->whereNotNull('name')
            ->whereRaw('TRIM(name) <> ?', ['']);
    }

    /** @return HasMany<Donation, $this> */
    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }
}
