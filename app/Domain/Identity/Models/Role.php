<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $role_name
 * @property string|null $del_status
 * @property int|null $company_id
 */
class Role extends Model
{
    use HasTenantScope;

    protected $table = 'tbl_roles';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'company_id' => 'integer',
        ];
    }

    /**
     * @return HasMany<RoleAccess, $this>
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(RoleAccess::class, 'role_id', 'id')->where('del_status', 'Live');
    }
}
