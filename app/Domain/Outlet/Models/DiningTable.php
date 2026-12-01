<?php

namespace App\Domain\Outlet\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $area
 * @property string|null $name
 * @property string|null $sit_capacity
 * @property string|null $position
 * @property string|null $description
 * @property int|null $user_id
 * @property int|null $outlet_id
 * @property int|null $company_id
 * @property string|null $del_status
 * @property string|null $table_type
 */
class DiningTable extends Model
{
    use HasTenantScope;

    protected $table = 'tbl_tables';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];
}
