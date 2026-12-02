<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $module_name
 * @property string|null $function_name
 * @property string|null $label_name
 * @property int $parent_id
 * @property int|null $main_module_id
 * @property string|null $del_status
 */
class AccessPermission extends Model
{
    protected $table = 'tbl_access';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];
}
