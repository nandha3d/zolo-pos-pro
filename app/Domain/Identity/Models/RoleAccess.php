<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $role_id
 * @property int|null $access_parent_id
 * @property int|null $access_child_id
 * @property string|null $del_status
 */
class RoleAccess extends Model
{
    protected $table = 'tbl_role_access';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'role_id' => 'integer',
            'access_parent_id' => 'integer',
            'access_child_id' => 'integer',
        ];
    }
}
