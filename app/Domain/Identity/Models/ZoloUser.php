<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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

    public function isSuperAdmin(): bool
    {
        return $this->role === 'Super Admin' || $this->designation === 'Super Admin';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'Admin' || $this->isSuperAdmin();
    }

    /**
     * @return array<int, int>
     */
    public function assignedOutletIds(): array
    {
        $ids = array_map('intval', explode(',', (string) $this->outlets));
        if ($this->outlet_id !== null && $this->outlet_id > 0) {
            $ids[] = $this->outlet_id;
        }

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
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
