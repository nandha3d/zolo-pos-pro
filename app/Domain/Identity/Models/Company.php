<?php

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $business_name
 * @property string|null $short_name
 * @property string|null $website
 * @property string|null $date_format
 * @property string|null $zone_name
 * @property string|null $currency
 * @property string|null $currency_position
 * @property string|null $precision
 * @property int|null $default_customer
 * @property int|null $default_waiter
 * @property int|null $default_payment
 * @property string|null $payment_settings
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $invoice_footer
 * @property string|null $print_format_invoice
 * @property string|null $collect_tax
 * @property string|null $tax_title
 * @property string|null $tax_registration_no
 * @property string|null $tax_is_gst
 * @property string|null $state_code
 * @property string|null $tax_setting
 * @property string|null $tax_string
 * @property int $tax_type
 * @property string|null $decimals_separator
 * @property string|null $thousands_separator
 * @property int|null $is_rounding_enable
 * @property string $is_loyalty_enable
 * @property int $minimum_point_to_redeem
 * @property float|null $loyalty_rate
 * @property string|null $smtp_details
 * @property string|null $sms_details
 * @property string|null $email_settings
 * @property string|null $white_label
 * @property string|null $website_white_label
 * @property string|null $languge_manifesto
 * @property string|null $language_manifesto
 * @property string|null $whatsapp_settings
 * @property string|null $whatsapp_app_key
 * @property string|null $whatsapp_authkey
 * @property string|null $google_client_secret_key
 * @property string|null $facebook_app_secret
 * @property int $is_active
 * @property string|null $is_block_all_user
 * @property string|null $del_status
 * @property int $apply_on_delivery_charge
 * @property string|null $service_type
 * @property string|null $service_amount
 * @property string|null $delivery_type
 * @property string|null $delivery_amount
 * @property string|null $take_away_service_charge
 * @property int $pre_or_post_payment
 */
class Company extends Model
{
    protected $table = 'tbl_companies';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = [
        'payment_settings',
        'smtp_details',
        'sms_details',
        'email_settings',
        'whatsapp_settings',
        'whatsapp_app_key',
        'whatsapp_authkey',
        'facebook_app_secret',
        'google_client_secret_key',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'tax_type' => 'integer',
            'is_active' => 'integer',
            'is_rounding_enable' => 'integer',
            'minimum_point_to_redeem' => 'integer',
            'loyalty_rate' => 'float',
            'plan_id' => 'integer',
            'monthly_cost' => 'float',
            'default_customer' => 'integer',
            'default_waiter' => 'integer',
            'default_payment' => 'integer',
            'apply_on_delivery_charge' => 'integer',
            'pre_or_post_payment' => 'integer',
        ];
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('del_status', 'Live');
    }

    public function decimalPrecision(): int
    {
        $p = (int) ($this->precision ?? 2);

        return max(0, min(4, $p));
    }
}
