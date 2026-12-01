<?php

namespace App\Domain\Outlet\Models;

use App\Domain\Identity\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $name
 * @property string|null $outlet_id
 * @property int|null $invoice_printer_id
 * @property int $bill_printer_id
 * @property string|null $description
 * @property string|null $added_date
 * @property int|null $user_id
 * @property int|null $company_id
 * @property string|null $del_status
 */
class Counter extends Model
{
    use HasTenantScope;

    protected $table = 'tbl_counters';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];
}
