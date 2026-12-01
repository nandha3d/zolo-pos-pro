<?php

namespace App\Domain\Outlet\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $outlet_id
 * @property string|null $area_name
 * @property string|null $description
 * @property int|null $company_id
 * @property string|null $del_status
 */
class Area extends Model
{
    use HasTenantScope;

    protected $table = 'tbl_areas';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];
}
