<?php

namespace App\Domain\Settings\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $plan_name
 * @property string|null $payment_type
 * @property string|null $link_for_paypal
 * @property string|null $link_for_stripe
 * @property float|null $monthly_cost
 * @property float|null $price_for_month2
 * @property string|null $number_of_maximum_users
 * @property string|null $number_of_maximum_outlets
 * @property string|null $number_of_maximum_invoices
 * @property string|null $trail_days
 * @property string|null $free_trial_status
 * @property string|null $is_recommended
 * @property string|null $description
 * @property string|null $price_interval
 * @property string|null $del_status
 */
class PricingPlan extends Model
{
    protected $table = 'tbl_pricing_plans';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where('del_status', 'Live');
    }
}
