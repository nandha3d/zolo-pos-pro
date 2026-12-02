<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string|null $full_name
 * @property string|null $phone
 * @property string|null $email_address
 * @property string|null $password
 * @property string $password_algo
 * @property string|null $password_rehashed_at
 * @property string|null $designation
 * @property string|null $will_login
 * @property string|null $role
 * @property int|null $outlet_id
 * @property string|null $outlets
 * @property string|null $kitchens
 * @property int|null $company_id
 * @property string|null $language
 * @property string|null $last_login
 * @property int|null $created_id
 * @property string|null $active_status
 * @property string|null $del_status
 * @property string|null $question
 * @property string|null $answer
 * @property string|null $login_pin
 * @property string|null $login_pin_hash
 * @property bool $must_reset_password
 * @property int|null $role_id
 */
class ZoloUser extends Authenticatable
{
    use HasApiTokens;
    use HasTenantScope;
    use Notifiable;

    protected $table = 'tbl_users';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = [
        'password',
        'login_pin',
        'login_pin_hash',
        'remember_token',
        'answer',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'outlet_id' => 'integer',
            'company_id' => 'integer',
            'role_id' => 'integer',
            'created_id' => 'integer',
            'must_reset_password' => 'boolean',
        ];
    }

    public function getEmailForPasswordReset(): string
    {
        return (string) $this->email_address;
    }

    /**
     * Legacy Super Admin string privilege escalation is permanently disabled.
     * Platform operators live in platform_users under the separate platform guard.
     */
    public function isSuperAdmin(): bool
    {
        return false;
    }

    public function isAdmin(): bool
    {
        if ($this->company_id === null || $this->company_id <= 0) {
            return false;
        }

        $membership = DB::table('tenant_memberships as tm')
            ->leftJoin('tenant_roles as tr', function ($join): void {
                $join->on('tr.id', '=', 'tm.role_id')
                    ->on('tr.company_id', '=', 'tm.company_id');
            })
            ->where('tm.company_id', $this->company_id)
            ->where('tm.user_id', $this->id)
            ->where('tm.state', 'active')
            ->whereNull('tm.revoked_at')
            ->first(['tm.is_owner', 'tr.slug']);

        if ($membership === null) {
            return false;
        }

        return (bool) $membership->is_owner || (string) ($membership->slug ?? '') === 'company_admin';
    }

    /**
     * @return array<int, int>
     */
    public function assignedOutletIds(): array
    {
        if ($this->company_id === null || $this->company_id <= 0) {
            return [];
        }

        return DB::table('tenant_membership_outlets as tmo')
            ->join('tenant_memberships as tm', function ($join): void {
                $join->on('tm.id', '=', 'tmo.membership_id')
                    ->on('tm.company_id', '=', 'tmo.company_id');
            })
            ->where('tm.company_id', $this->company_id)
            ->where('tm.user_id', $this->id)
            ->where('tm.state', 'active')
            ->whereNull('tm.revoked_at')
            ->pluck('tmo.outlet_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function roleDefinition(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id', 'id');
    }
}
