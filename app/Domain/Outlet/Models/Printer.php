<?php

namespace App\Domain\Outlet\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $path
 * @property string|null $title
 * @property string|null $type
 * @property string|null $profile_
 * @property int|null $characters_per_line
 * @property string|null $printer_ip_address
 * @property string|null $printer_port
 * @property int|null $company_id
 * @property int|null $outlet_id
 * @property string|null $printing_choice
 * @property string|null $print_format
 * @property string|null $del_status
 */
class Printer extends Model
{
    use HasTenantScope;

    protected $table = 'tbl_printers';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];
}
