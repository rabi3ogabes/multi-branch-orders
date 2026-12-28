<?php

namespace App\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Device;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $password
 * @property UserType $type
 * @property int|null $company_id
 * @property string $locale
 * @property bool $is_active
 * @property CarbonImmutable|null $phone_verified_at
 * @property CarbonImmutable|null $last_login_at
 * @property-read Company|null $company
 */
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name', 'phone', 'email', 'password', 'type', 'company_id', 'locale', 'is_active',
        'phone_verified_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'phone_verified_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'password' => 'hashed',
            'type' => UserType::class,
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active
            && $this->type === UserType::Staff
            && $this->hasAnyRole(Role::panelRoles());
    }

    public function isHqAdmin(): bool
    {
        return $this->hasRole(Role::HqAdmin->value);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Brands this user manages.
     *
     * @return BelongsToMany<Brand, $this>
     */
    public function managedBrands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class)->withTimestamps();
    }

    /**
     * Branches this user works at, with their role there.
     *
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withPivot('role')->withTimestamps();
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * The phones this driver gets delivery offers on, last used first.
     *
     * @return HasMany<Device, $this>
     */
    public function driverPhones(): HasMany
    {
        return $this->devices()
            ->where('app', ClientApp::Driver->value)
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id');
    }
}
