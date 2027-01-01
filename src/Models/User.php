<?php

namespace Forumwright\Models;

use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Forumwright\Access\AccessResolver;
use Forumwright\Database\Factories\UserFactory;
use Forumwright\Helper\Setup;
use Forumwright\Mail\Owed;
use Forumwright\Members\Avatars;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A member. handle is the @name (lowercase); display_name is what people see.
 *
 * @property int $id
 * @property string $handle
 * @property string $display_name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string|null $pending_email a new address, waiting for them to confirm it
 * @property string|null $email_problem gone | spam (see Mail\Delivery)
 * @property string|null $email_problem_kind
 * @property string|null $email_problem_said
 * @property Carbon|null $email_problem_at
 * @property string|null $bio
 * @property string|null $pronouns
 * @property string|null $location
 * @property string|null $website
 * @property string|null $cover_color
 * @property string|null $avatar_path
 * @property string|null $legacy_password an imported member's old hash, until they first sign in
 * @property string|null $banner_path
 * @property int $banner_focus
 * @property Carbon|null $last_seen_at
 * @property string|null $locale
 * @property string|null $time_zone read it through Members\Zones: this server may not know the name
 * @property bool $time_zone_fixed they chose it: not asked again when their device is somewhere else
 * @property int $followers_count
 * @property int $following_count
 * @property int $trust_level
 * @property string $messages_from everyone | following | connections | nobody
 * @property bool $share_read_receipts
 * @property bool $share_typing
 * @property bool $notify_message_email
 * @property string $notify_digest instant|daily|weekly|off
 * @property bool|null $fed_share
 * @property int|null $fed_remote_actor_id
 * @property Carbon|null $fed_bluesky_at
 * @property array<string, array{site?: bool, email?: bool, push?: bool}>|null $notify_prefs
 * @property Carbon|null $last_digest_at
 * @property bool $show_online
 * @property string $online_to everyone | connections | nobody
 * @property bool $trust_locked
 * @property string|null $first_looks what they were shown once and closed, comma separated (Members\FirstLooks)
 * @property bool $ai_posts whether AI may read what they post
 * @property Carbon|null $awaiting_approval_at
 * @property Carbon|null $early_in_at
 * @property Carbon|null $suspended_at
 * @property Carbon|null $signed_out_at
 * @property string|null $suspended_reason
 * @property Carbon|null $anonymized_at
 * @property string|null $app_authentication_secret
 * @property array<string>|null $app_authentication_recovery_codes
 * @property Carbon|null $created_at
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasAvatar, HasName, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** The database defaults, so a member made in this request behaves like one read from the database. */
    protected $attributes = [
        'followers_count' => 0,
        'following_count' => 0,
        'trust_level' => 0,
        'fed_remote_actor_id' => null, // a member just made is from here: isFromHere() needn't ask
        'trust_locked' => false,
        'messages_from' => 'everyone',
        'share_read_receipts' => true,
        'share_typing' => true,
        'notify_message_email' => true,
        'notify_digest' => 'daily',
        'show_online' => true,
        'online_to' => 'everyone',
        'ai_posts' => true,
        'time_zone' => null,
        'time_zone_fixed' => false,
    ];

    protected $fillable = ['handle', 'display_name', 'email', 'password', 'bio', 'locale'];

    protected $hidden = ['legacy_password', 'password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes', 'email', 'pending_email', 'email_problem', 'email_problem_kind', 'email_problem_said', 'email_problem_at', 'time_zone', 'time_zone_fixed'];

    /** A new member starts with the site's defaults for who may message them and see them online (Admin → Connections). */
    protected static function booted(): void
    {
        // A new address starts with a clean slate.
        static::updating(function (User $user) {
            if ($user->isDirty('email')) {
                $user->forceFill(['pending_email' => null, 'email_problem' => null, 'email_problem_kind' => null, 'email_problem_said' => null, 'email_problem_at' => null]);
            }
        });
        static::creating(function (User $user) {
            $settings = app(Settings::class);
            if (! $user->isDirty('messages_from')) {
                $from = (string) $settings->get('connections.default_messages_from', 'everyone');
                $user->messages_from = in_array($from, ['everyone', 'following', 'connections', 'nobody'], true) ? $from : 'everyone';
            }
            if (! $user->isDirty('online_to') && ! $user->isDirty('show_online')) {
                $to = (string) $settings->get('connections.default_online_to', 'everyone');
                $user->online_to = in_array($to, ['everyone', 'connections', 'nobody'], true) ? $to : 'everyone';
                $user->show_online = $user->online_to === 'everyone';
            }
        });
    }

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'banner_focus' => 'integer',
            'fed_share' => 'boolean',
            'fed_bluesky_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'email_problem_at' => 'datetime',
            'suspended_at' => 'datetime',
            'signed_out_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'password' => 'hashed',
            'trust_level' => 'integer',
            'share_read_receipts' => 'boolean',
            'share_typing' => 'boolean',
            'notify_message_email' => 'boolean',
            'last_digest_at' => 'datetime',
            'notify_prefs' => 'array',
            'show_online' => 'boolean',
            'trust_locked' => 'boolean',
            'ai_posts' => 'boolean',
            'time_zone_fixed' => 'boolean',
            'awaiting_approval_at' => 'datetime',
            'early_in_at' => 'datetime',
            'followers_count' => 'integer',
            'following_count' => 'integer',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /** Both go through Mail\Owed: when the mail server says "not now", they're sent later. */
    public function sendEmailVerificationNotification()
    {
        app(Owed::class)->send($this, Owed::CONFIRM);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token)
    {
        app(Owed::class)->send($this, Owed::RESET, token: $token);
    }

    public function getRouteKeyName(): string
    {
        return 'handle';
    }

    /** @return BelongsToMany<User, $this> */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'followee_id', 'follower_id')->withPivot('id', 'accepted_at', 'created_at');
    }

    /** @return BelongsToMany<User, $this> */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'followee_id')->withPivot('id', 'accepted_at', 'created_at');
    }

    /**
     * Roles given by hand (automatic ones come from AccessResolver::rolesFor).
     *
     * @return BelongsToMany<Role, $this, Pivot>
     */
    public function assignedRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')->withPivot('id', 'expires_at', 'granted_by', 'created_at');
    }

    /** @param Builder<User> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('suspended_at')->whereNull('anonymized_at');
    }

    /**
     * New members who wait for somebody's yes. Turning one away suspends them, and that's an answer; lifting it asks again.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->active()->whereNotNull('awaiting_approval_at');
    }

    /** The same for one of them. */
    public function isWaiting(): bool
    {
        return $this->awaiting_approval_at !== null && $this->suspended_at === null && $this->anonymized_at === null;
    }

    /** Their address is confirmed and nobody still has to approve them: the same as arrived(), for one of them. */
    public function hasArrived(): bool
    {
        return $this->email_verified_at !== null && $this->awaiting_approval_at === null;
    }

    /** Until somebody approves them, only they themselves and whoever may do that know them. */
    public function showsTo(?User $viewer): bool
    {
        return $this->awaiting_approval_at === null || ($viewer !== null && ($viewer->is($this) || $viewer->can('moderate.members')));
    }

    /**
     * Members to show around: their address is confirmed, and nobody still has to approve them. With active(), nobody who's
     * suspended or has erased their account either.
     *
     * @param  Builder<User>  $query
     */
    public function scopeArrived(Builder $query): void
    {
        $query->whereNotNull('users.email_verified_at')->whereNull('users.awaiting_approval_at');
    }

    /**
     * Without the AI helper's account: it's no member, so it isn't counted or suggested.
     *
     * @param  Builder<User>  $query
     */
    public function scopePeople(Builder $query): void
    {
        $query->when(app(Setup::class)->userId(), fn (Builder $q, int $id) => $q->where('users.id', '!=', $id));
    }

    /**
     * Members of this community. People who answered from another network have a row here too (Federation\Remote::mirror), but no
     * account: they can't sign in, read a message or a notification, and their address leads nowhere. Whatever counts, suggests or
     * writes to members asks for this. Not asked on purpose: muting someone, "by:" in the search, and links to their profile.
     *
     * @param  Builder<User>  $query
     */
    public function scopeFromHere(Builder $query): void
    {
        $query->whereNull('users.fed_remote_actor_id');
    }

    /** On a row loaded with only some of its columns, null would only mean that nobody asked: so it asks, once. */
    public function isFromHere(): bool
    {
        if ($this->exists && ! array_key_exists('fed_remote_actor_id', $this->attributes)) {
            $this->attributes['fed_remote_actor_id'] = $this->original['fed_remote_actor_id'] = self::query()->whereKey($this->getKey())->value('fed_remote_actor_id');
        }

        return $this->fed_remote_actor_id === null;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** For lists of names ("Aiko and Maya"). */
    public function firstName(): string
    {
        return $this->display_name === __('forumwright::members.deleted_member') ? $this->display_name : (Str::before($this->display_name, ' ') ?: $this->display_name);
    }

    public function profileUrl(): string
    {
        return route('forumwright.profile', $this->handle);
    }

    public function bannerUrl(): ?string
    {
        return $this->banner_path ? Storage::disk('public')->url($this->banner_path) : null;
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /** Two letters for the placeholder avatar. */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->display_name)) ?: [];
        $first = mb_substr($words[0] ?? $this->handle, 0, 1);
        $second = isset($words[1]) ? mb_substr($words[1], 0, 1) : '';

        return mb_strtoupper($first.$second);
    }

    // Filament

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasVerifiedEmail() && app(AccessResolver::class)->can($this, 'admin.access');
    }

    public function getFilamentName(): string
    {
        return $this->display_name;
    }

    /** Never empty: without one, Filament would ask ui-avatars.com for it, with their initials. */
    public function getFilamentAvatarUrl(): string
    {
        return $this->avatarUrl() ?? Avatars::letters($this);
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[\SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }
}
