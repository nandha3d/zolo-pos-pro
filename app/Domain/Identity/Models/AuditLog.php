<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $event_title
 * @property string|null $date_time
 * @property string|null $details
 * @property string|null $date
 * @property string|null $del_status
 * @property int|null $outlet_id
 */
class AuditLog extends Model
{
    protected $table = 'tbl_audit_logs';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];
}
