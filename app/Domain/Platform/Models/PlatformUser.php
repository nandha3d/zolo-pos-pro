<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Isolated platform control-plane operator identity (`platform_users`).
 * Completely separate from tenant `tbl_users` / `ZoloUser`.
 *
 * @property int $id
 * @property string $public_id
 * @property string $email
 * @property string $full_name
 * @property string $password
 * @property string $status
 * @property bool $mfa_enforced
 * @property int $failed_attempts
 * @property Carbon|null $locked_until
 * @property int $session_version
 * @property Carbon|null $last_login_at
 * @property string|null $last_login_ip
 */
class PlatformUser extends Authenticatable
{
    use HasFactory;
    use Notifiable;

    protected $table = 'platform_users';

    protected $fillable = [
        'public_id',
        'email',
        'full_name',
        'password',
        'status',
        'mfa_enforced',
        'failed_attempts',
        'locked_until',
        'session_version',
        'last_login_at',
        'last_login_ip',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mfa_enforced' => 'boolean',
            'failed_attempts' => 'integer',
            'locked_until' => 'datetime',
            'session_version' => 'integer',
            'last_login_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
