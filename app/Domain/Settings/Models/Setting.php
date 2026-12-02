<?php

namespace App\Domain\Settings\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $site_name
 * @property string|null $footer
 * @property string|null $system_logo
 * @property int|null $company_id
 * @property string|null $del_status
 */
class Setting extends Model
{
    use HasTenantScope;

    protected $table = 'tbl_settings';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];
}
