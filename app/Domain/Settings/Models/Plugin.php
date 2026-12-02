<?php

namespace App\Domain\Settings\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $name
 * @property int|null $product_id
 * @property string|null $details
 * @property string|null $bestoro
 * @property string|null $active_status
 * @property string|null $installation_date
 * @property string|null $version
 * @property int|null $company_id
 * @property string|null $del_status
 */
class Plugin extends Model
{
    use HasTenantScope;

    protected $table = 'tbl_plugins';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];
}
