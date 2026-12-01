<?php

namespace App\Domain\Outlet\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $outlet_name
 * @property string|null $outlet_code
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property int|null $default_waiter
 * @property int|null $company_id
 * @property string|null $has_kitchen
 * @property string|null $active_status
 * @property string|null $del_status
 * @property bool $is_zatca_enable
 * @property array<string, mixed>|null $zatca_outlet
 * @property array<string, mixed>|null $zatca_token
 */
class Outlet extends Model
{
    use HasTenantScope;

    protected $table = 'tbl_outlets';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['zatca_token'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'company_id' => 'integer',
            'default_waiter' => 'integer',
            'is_zatca_enable' => 'boolean',
            'zatca_outlet' => 'array',
            'zatca_token' => 'array',
        ];
    }
}
