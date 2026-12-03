<?php

namespace Database\Seeders;

use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\TenantBackfillService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeds a 50-item Indian restaurant catalog, categories, kitchens, areas,
 * dining tables, waiters/chefs, modifiers, ingredients, opening purchases,
 * INR denominations, and sample orders for all live companies without touching
 * test fixtures unless explicitly invoked.
 */
final class IndianSampleRestaurantSeeder extends Seeder
{
    /**
     * @var list<array{cat: string, code: string, name: string, alt: string, price: int|float, veg: string, bev: string, type: int, ing: string}>
     */
    private const MENU_ITEMS = [
        // Chaat & Starters (6)
        ['cat' => 'Chaat & Starters', 'code' => 'IND-001', 'name' => 'Pani Puri Platter (8 Pcs)', 'alt' => 'Golgappa', 'price' => 90, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Basmati Flour & Atta'],
        ['cat' => 'Chaat & Starters', 'code' => 'IND-002', 'name' => 'Samosa Chaat', 'alt' => 'Punjabi Samosa', 'price' => 110, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Fresh Tomatoes & Onions'],
        ['cat' => 'Chaat & Starters', 'code' => 'IND-003', 'name' => 'Aloo Tikki Chole', 'alt' => 'Delhi Tikki', 'price' => 130, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Pure Desi Ghee'],
        ['cat' => 'Chaat & Starters', 'code' => 'IND-004', 'name' => 'Paneer Tikka', 'alt' => 'Tandoori Paneer', 'price' => 260, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Malai Paneer'],
        ['cat' => 'Chaat & Starters', 'code' => 'IND-005', 'name' => 'Crispy Corn Pepper', 'alt' => 'Salt & Pepper Corn', 'price' => 180, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Garam Masala Blend'],
        ['cat' => 'Chaat & Starters', 'code' => 'IND-006', 'name' => 'Hara Bhara Kabab', 'alt' => 'Spinach Cutlet', 'price' => 210, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Malai Paneer'],

        // Tandoor & Kebabs (5)
        ['cat' => 'Tandoor & Kebabs', 'code' => 'IND-007', 'name' => 'Murgh Malai Tikka', 'alt' => 'Creamy Chicken Tikka', 'price' => 310, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Boneless Chicken Breast'],
        ['cat' => 'Tandoor & Kebabs', 'code' => 'IND-008', 'name' => 'Tandoori Chicken (Half)', 'alt' => 'Smoked Chicken', 'price' => 290, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Boneless Chicken Breast'],
        ['cat' => 'Tandoor & Kebabs', 'code' => 'IND-009', 'name' => 'Tandoori Chicken (Full)', 'alt' => 'Smoked Chicken Full', 'price' => 540, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Boneless Chicken Breast'],
        ['cat' => 'Tandoor & Kebabs', 'code' => 'IND-010', 'name' => 'Mutton Seekh Kebab', 'alt' => 'Spiced Skewers', 'price' => 380, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Fresh Mutton Cuts'],
        ['cat' => 'Tandoor & Kebabs', 'code' => 'IND-011', 'name' => 'Tandoori Malai Broccoli', 'alt' => 'Charred Broccoli', 'price' => 240, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Amul Fresh Cream'],

        // North Indian Curries (7)
        ['cat' => 'North Indian Curries', 'code' => 'IND-012', 'name' => 'Paneer Butter Masala', 'alt' => 'Paneer Makhani', 'price' => 280, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Malai Paneer'],
        ['cat' => 'North Indian Curries', 'code' => 'IND-013', 'name' => 'Dal Makhani', 'alt' => 'Slow Black Lentils', 'price' => 240, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Urad & Toor Dal'],
        ['cat' => 'North Indian Curries', 'code' => 'IND-014', 'name' => 'Kadai Paneer', 'alt' => 'Spiced Cottage Cheese', 'price' => 270, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Malai Paneer'],
        ['cat' => 'North Indian Curries', 'code' => 'IND-015', 'name' => 'Palak Paneer', 'alt' => 'Spinach Paneer', 'price' => 260, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Malai Paneer'],
        ['cat' => 'North Indian Curries', 'code' => 'IND-016', 'name' => 'Old Delhi Butter Chicken', 'alt' => 'Murgh Makhani', 'price' => 340, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Boneless Chicken Breast'],
        ['cat' => 'North Indian Curries', 'code' => 'IND-017', 'name' => 'Kashmiri Mutton Rogan Josh', 'alt' => 'Rogan Josh', 'price' => 420, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Fresh Mutton Cuts'],
        ['cat' => 'North Indian Curries', 'code' => 'IND-018', 'name' => 'Pindi Chana Masala', 'alt' => 'Amritsari Chole', 'price' => 210, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Fresh Tomatoes & Onions'],

        // Biryani & Rice (6)
        ['cat' => 'Biryani & Rice', 'code' => 'IND-019', 'name' => 'Hyderabadi Chicken Dum Biryani', 'alt' => 'Kachchi Chicken Biryani', 'price' => 330, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Aged Basmati Rice'],
        ['cat' => 'Biryani & Rice', 'code' => 'IND-020', 'name' => 'Lucknowi Mutton Biryani', 'alt' => 'Awadhi Dum Biryani', 'price' => 430, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Aged Basmati Rice'],
        ['cat' => 'Biryani & Rice', 'code' => 'IND-021', 'name' => 'Subz Veg Dum Biryani', 'alt' => 'Vegetable Biryani', 'price' => 250, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Aged Basmati Rice'],
        ['cat' => 'Biryani & Rice', 'code' => 'IND-022', 'name' => 'Paneer Tikka Biryani', 'alt' => 'Smoked Paneer Biryani', 'price' => 290, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Aged Basmati Rice'],
        ['cat' => 'Biryani & Rice', 'code' => 'IND-023', 'name' => 'Jeera Basmati Rice', 'alt' => 'Cumin Rice', 'price' => 160, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Aged Basmati Rice'],
        ['cat' => 'Biryani & Rice', 'code' => 'IND-024', 'name' => 'Tempered Curd Rice', 'alt' => 'Thayir Sadam', 'price' => 150, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Farm Fresh Milk & Curd'],

        // Indian Breads (5)
        ['cat' => 'Indian Breads', 'code' => 'IND-025', 'name' => 'Butter Naan', 'alt' => 'Makhan Naan', 'price' => 65, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Basmati Flour & Atta'],
        ['cat' => 'Indian Breads', 'code' => 'IND-026', 'name' => 'Garlic Coriander Naan', 'alt' => 'Lasooni Naan', 'price' => 80, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Basmati Flour & Atta'],
        ['cat' => 'Indian Breads', 'code' => 'IND-027', 'name' => 'Tandoori Wheat Roti', 'alt' => 'Phulka', 'price' => 45, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Basmati Flour & Atta'],
        ['cat' => 'Indian Breads', 'code' => 'IND-028', 'name' => 'Flaky Lachha Paratha', 'alt' => 'Layered Paratha', 'price' => 75, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Pure Desi Ghee'],
        ['cat' => 'Indian Breads', 'code' => 'IND-029', 'name' => 'Amritsari Aloo Kulcha', 'alt' => 'Stuffed Kulcha', 'price' => 95, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Basmati Flour & Atta'],

        // South Indian Tiffins (6)
        ['cat' => 'South Indian Tiffins', 'code' => 'IND-030', 'name' => 'Crispy Masala Dosa', 'alt' => 'Mysore Dosa', 'price' => 140, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Dosa Batter Mix'],
        ['cat' => 'South Indian Tiffins', 'code' => 'IND-031', 'name' => 'Ghee Roast Paper Dosa', 'alt' => 'Neyyi Roast', 'price' => 170, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Pure Desi Ghee'],
        ['cat' => 'South Indian Tiffins', 'code' => 'IND-032', 'name' => 'Mallige Idli & Vada Plate', 'alt' => 'Idli Vada', 'price' => 110, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Dosa Batter Mix'],
        ['cat' => 'South Indian Tiffins', 'code' => 'IND-033', 'name' => 'Medu Vada (2 Pcs)', 'alt' => 'Uzhunnu Vada', 'price' => 95, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Urad & Toor Dal'],
        ['cat' => 'South Indian Tiffins', 'code' => 'IND-034', 'name' => 'Onion Chilli Uttapam', 'alt' => 'Uthappam', 'price' => 145, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Dosa Batter Mix'],
        ['cat' => 'South Indian Tiffins', 'code' => 'IND-035', 'name' => 'Ghee Pongal & Chutney', 'alt' => 'Ven Pongal', 'price' => 130, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Pure Desi Ghee'],

        // Thalis & Combos (5)
        ['cat' => 'Thalis & Combos', 'code' => 'IND-036', 'name' => 'Maharaja Veg Thali Combo', 'alt' => 'Special Veg Meal', 'price' => 320, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 2, 'ing' => 'Malai Paneer'],
        ['cat' => 'Thalis & Combos', 'code' => 'IND-037', 'name' => 'Royal Chicken Thali Combo', 'alt' => 'Non-Veg Meal', 'price' => 390, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 2, 'ing' => 'Boneless Chicken Breast'],
        ['cat' => 'Thalis & Combos', 'code' => 'IND-038', 'name' => 'South Indian Tiffin Combo', 'alt' => 'Mini Tiffin', 'price' => 220, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 2, 'ing' => 'Dosa Batter Mix'],
        ['cat' => 'Thalis & Combos', 'code' => 'IND-039', 'name' => 'Biryani + Kebab Feast Combo', 'alt' => 'Family Combo', 'price' => 499, 'veg' => 'Veg No', 'bev' => 'Beverage No', 'type' => 2, 'ing' => 'Aged Basmati Rice'],
        ['cat' => 'Thalis & Combos', 'code' => 'IND-040', 'name' => 'Chai & Samosa Evening Combo', 'alt' => 'Snacks Combo', 'price' => 149, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 2, 'ing' => 'Assam CTC Tea Leaves'],

        // Beverages & Chai (6)
        ['cat' => 'Beverages & Chai', 'code' => 'IND-041', 'name' => 'Kulhad Masala Chai', 'alt' => 'Ginger Cardamom Tea', 'price' => 50, 'veg' => 'Veg Yes', 'bev' => 'Beverage Yes', 'type' => 1, 'ing' => 'Assam CTC Tea Leaves'],
        ['cat' => 'Beverages & Chai', 'code' => 'IND-042', 'name' => 'Madras Filter Coffee', 'alt' => 'Degree Kaapi', 'price' => 65, 'veg' => 'Veg Yes', 'bev' => 'Beverage Yes', 'type' => 1, 'ing' => 'Chikmagalur Coffee Roast'],
        ['cat' => 'Beverages & Chai', 'code' => 'IND-043', 'name' => 'Alphonso Mango Lassi', 'alt' => 'Aam Lassi', 'price' => 120, 'veg' => 'Veg Yes', 'bev' => 'Beverage Yes', 'type' => 1, 'ing' => 'Alphonso Mango Pulp'],
        ['cat' => 'Beverages & Chai', 'code' => 'IND-044', 'name' => 'Amritsari Sweet Lassi', 'alt' => 'Peda Lassi', 'price' => 100, 'veg' => 'Veg Yes', 'bev' => 'Beverage Yes', 'type' => 1, 'ing' => 'Farm Fresh Milk & Curd'],
        ['cat' => 'Beverages & Chai', 'code' => 'IND-045', 'name' => 'Fresh Mint Lime Soda', 'alt' => 'Nimbu Shikanji', 'price' => 80, 'veg' => 'Veg Yes', 'bev' => 'Beverage Yes', 'type' => 1, 'ing' => 'Fresh Lemon & Mint'],
        ['cat' => 'Beverages & Chai', 'code' => 'IND-046', 'name' => 'Chilled Badam Rose Milk', 'alt' => 'Gulab Milk', 'price' => 110, 'veg' => 'Veg Yes', 'bev' => 'Beverage Yes', 'type' => 1, 'ing' => 'Farm Fresh Milk & Curd'],

        // Desserts & Sweets (4)
        ['cat' => 'Desserts & Sweets', 'code' => 'IND-047', 'name' => 'Hot Gulab Jamun (2 Pcs)', 'alt' => 'Khoya Jamun', 'price' => 95, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Pure Desi Ghee'],
        ['cat' => 'Desserts & Sweets', 'code' => 'IND-048', 'name' => 'Kesar Pistachio Rasmalai', 'alt' => 'Bengali Rasmalai', 'price' => 135, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Farm Fresh Milk & Curd'],
        ['cat' => 'Desserts & Sweets', 'code' => 'IND-049', 'name' => 'Slow-Cooked Gajar Halwa', 'alt' => 'Winter Halwa', 'price' => 140, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Pure Desi Ghee'],
        ['cat' => 'Desserts & Sweets', 'code' => 'IND-050', 'name' => 'Matka Kulfi Falooda', 'alt' => 'Malai Kulfi', 'price' => 155, 'veg' => 'Veg Yes', 'bev' => 'Beverage No', 'type' => 1, 'ing' => 'Farm Fresh Milk & Curd'],
    ];

    public function run(): void
    {
        $passwords = app(LegacyPasswordAdapter::class);
        $backfill = app(TenantBackfillService::class);

        $companies = DB::table('tbl_companies')
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get(['id', 'business_name', 'phone']);

        foreach ($companies as $company) {
            $companyId = (int) $company->id;
            $this->seedCompany($companyId, (string) $company->business_name, $passwords, $backfill);
        }
    }

    private function seedCompany(
        int $companyId,
        string $companyName,
        LegacyPasswordAdapter $passwords,
        TenantBackfillService $backfill,
    ): void {
        $adminUserId = (int) (DB::table('tbl_users')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->value('id') ?? 1);

        // Ensure Company 4 (and every live company) has at least 2 active outlets so Outlet Switcher works immediately
        $outlets = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get();

        if ($outlets->count() < 2) {
            $secondOutletId = (int) DB::table('tbl_outlets')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'outlet_name' => $companyName.' Indiranagar Express',
                'outlet_code' => 'IND-B2',
                'phone' => '+918041202200',
                'email' => "indiranagar.c{$companyId}@zolopos.test",
                'address' => '100 Feet Road, Indiranagar, Bengaluru',
                'company_id' => $companyId,
                'active_status' => 'active',
                'status' => 'active',
                'del_status' => 'Live',
            ]);

            $membershipIds = DB::table('tenant_memberships')
                ->where('company_id', $companyId)
                ->where('state', 'active')
                ->whereNull('revoked_at')
                ->pluck('id');
            foreach ($membershipIds as $mId) {
                DB::table('tenant_membership_outlets')->insertOrIgnore([
                    'company_id' => $companyId,
                    'membership_id' => (int) $mId,
                    'outlet_id' => $secondOutletId,
                    'created_at' => now(),
                ]);
            }

            $outlets = DB::table('tbl_outlets')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->orderBy('id')
                ->get();
        }

        $primaryOutletId = (int) $outlets->first()->id;

        // Ensure Waiters & Chef staff exist for company outlets
        $outletListCsv = $outlets->pluck('id')->implode(',');
        $staffSpecs = [
            ['name' => 'Aarav Sharma', 'email' => "waiter1.c{$companyId}@zolopos.test", 'phone' => '+919845011101', 'designation' => 'Waiter', 'role' => 'User'],
            ['name' => 'Priya Nair', 'email' => "waiter2.c{$companyId}@zolopos.test", 'phone' => '+919845011102', 'designation' => 'Waiter', 'role' => 'User'],
            ['name' => 'Rohan Deshmukh', 'email' => "waiter3.c{$companyId}@zolopos.test", 'phone' => '+919845011103', 'designation' => 'Waiter', 'role' => 'User'],
            ['name' => 'ChefVikram Iyer', 'email' => "chef1.c{$companyId}@zolopos.test", 'phone' => '+919845011104', 'designation' => 'Chef', 'role' => 'User'],
        ];
        $waiterIds = [];
        foreach ($staffSpecs as $spec) {
            $existingUser = DB::table('tbl_users')->where('email_address', $spec['email'])->first(['id']);
            if ($existingUser === null) {
                $uid = (int) DB::table('tbl_users')->insertGetId([
                    'full_name' => $spec['name'],
                    'phone' => $spec['phone'],
                    'email_address' => $spec['email'],
                    'password' => $passwords->hashPassword('StaffPass123!'),
                    'password_algo' => 'argon2id',
                    'designation' => $spec['designation'],
                    'will_login' => 'Yes',
                    'role' => $spec['role'],
                    'outlet_id' => $primaryOutletId,
                    'outlets' => $outletListCsv,
                    'company_id' => $companyId,
                    'active_status' => 'Active',
                    'del_status' => 'Live',
                ]);
                $backfill->provisionUserMembership(
                    $companyId,
                    $uid,
                    null,
                    $outlets->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                    false,
                    false,
                    'active',
                );
            } else {
                $uid = (int) $existingUser->id;
            }
            if ($spec['designation'] === 'Waiter') {
                $waiterIds[] = $uid;
            }
        }

        // Payment Methods & INR Denominations & Direct Delivery Partners
        $paymentMethods = ['Cash', 'UPI / QR', 'Credit / Debit Card', 'Bank Transfer', 'Loyalty Wallet'];
        $cashPaymentId = 1;
        foreach ($paymentMethods as $idx => $pmName) {
            $pm = DB::table('tbl_payment_methods')
                ->where('company_id', $companyId)
                ->where('name', $pmName)
                ->where('del_status', 'Live')
                ->first(['id']);
            if ($pm === null) {
                $pmId = (int) DB::table('tbl_payment_methods')->insertGetId([
                    'name' => $pmName,
                    'description' => $pmName.' Settlement',
                    'user_id' => $adminUserId,
                    'company_id' => $companyId,
                    'order_by' => $idx + 1,
                    'del_status' => 'Live',
                ]);
            } else {
                $pmId = (int) $pm->id;
            }
            if ($pmName === 'Cash') {
                $cashPaymentId = $pmId;
            }
        }

        foreach ([10, 20, 50, 100, 200, 500] as $note) {
            $exists = DB::table('tbl_denominations')
                ->where('company_id', $companyId)
                ->where('amount', $note)
                ->where('del_status', 'Live')
                ->exists();
            if (! $exists) {
                DB::table('tbl_denominations')->insert([
                    'amount' => $note,
                    'description' => "INR ₹{$note} Note",
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            }
        }

        foreach (['Direct Home Delivery', 'Self Pickup Express'] as $dpName) {
            if (! DB::table('tbl_delivery_partners')->where('company_id', $companyId)->where('name', $dpName)->where('del_status', 'Live')->exists()) {
                DB::table('tbl_delivery_partners')->insert([
                    'name' => $dpName,
                    'description' => $dpName,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            }
        }

        // Units, Ingredient Categories, and Ingredients
        $unitIds = [];
        foreach (['kg' => 'Kilogram', 'g' => 'Gram', 'L' => 'Litre', 'pcs' => 'Pieces', 'pkt' => 'Packet'] as $uName => $uDesc) {
            $u = DB::table('tbl_units')->where('company_id', $companyId)->where('unit_name', $uName)->where('del_status', 'Live')->first(['id']);
            $unitIds[$uName] = $u !== null
                ? (int) $u->id
                : (int) DB::table('tbl_units')->insertGetId([
                    'unit_name' => $uName,
                    'description' => $uDesc,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
        }

        $ingCat = DB::table('tbl_ingredient_categories')->where('company_id', $companyId)->where('category_name', 'Indian Kitchen Pantry')->where('del_status', 'Live')->first(['id']);
        $ingCatId = $ingCat !== null
            ? (int) $ingCat->id
            : (int) DB::table('tbl_ingredient_categories')->insertGetId([
                'category_name' => 'Indian Kitchen Pantry',
                'description' => 'Grains, dairy, meats, spices & beverage essentials',
                'user_id' => $adminUserId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

        $ingredientsSpec = [
            ['code' => 'ING-001', 'name' => 'Aged Basmati Rice', 'cost' => 115, 'alert' => 15, 'unit' => 'kg'],
            ['code' => 'ING-002', 'name' => 'Malai Paneer', 'cost' => 360, 'alert' => 10, 'unit' => 'kg'],
            ['code' => 'ING-003', 'name' => 'Boneless Chicken Breast', 'cost' => 280, 'alert' => 12, 'unit' => 'kg'],
            ['code' => 'ING-004', 'name' => 'Fresh Mutton Cuts', 'cost' => 760, 'alert' => 8, 'unit' => 'kg'],
            ['code' => 'ING-005', 'name' => 'Basmati Flour & Atta', 'cost' => 54, 'alert' => 20, 'unit' => 'kg'],
            ['code' => 'ING-006', 'name' => 'Pure Desi Ghee', 'cost' => 640, 'alert' => 10, 'unit' => 'L'],
            ['code' => 'ING-007', 'name' => 'Fresh Tomatoes & Onions', 'cost' => 45, 'alert' => 25, 'unit' => 'kg'],
            ['code' => 'ING-008', 'name' => 'Urad & Toor Dal', 'cost' => 145, 'alert' => 12, 'unit' => 'kg'],
            ['code' => 'ING-009', 'name' => 'Amul Fresh Cream', 'cost' => 230, 'alert' => 8, 'unit' => 'L'],
            ['code' => 'ING-010', 'name' => 'Garam Masala Blend', 'cost' => 520, 'alert' => 6, 'unit' => 'kg'],
            ['code' => 'ING-011', 'name' => 'Dosa Batter Mix', 'cost' => 75, 'alert' => 18, 'unit' => 'kg'],
            ['code' => 'ING-012', 'name' => 'Assam CTC Tea Leaves', 'cost' => 420, 'alert' => 5, 'unit' => 'kg'],
            ['code' => 'ING-013', 'name' => 'Chikmagalur Coffee Roast', 'cost' => 580, 'alert' => 5, 'unit' => 'kg'],
            ['code' => 'ING-014', 'name' => 'Farm Fresh Milk & Curd', 'cost' => 64, 'alert' => 20, 'unit' => 'L'],
            ['code' => 'ING-015', 'name' => 'Alphonso Mango Pulp', 'cost' => 195, 'alert' => 8, 'unit' => 'kg'],
            ['code' => 'ING-016', 'name' => 'Fresh Lemon & Mint', 'cost' => 90, 'alert' => 10, 'unit' => 'kg'],
        ];
        $ingredientMap = [];
        foreach ($ingredientsSpec as $ing) {
            $existing = DB::table('tbl_ingredients')
                ->where('company_id', $companyId)
                ->where('code', $ing['code'])
                ->where('del_status', 'Live')
                ->first(['id']);
            $ingId = $existing !== null
                ? (int) $existing->id
                : (int) DB::table('tbl_ingredients')->insertGetId([
                    'code' => $ing['code'],
                    'name' => $ing['name'],
                    'category_id' => $ingCatId,
                    'purchase_price' => $ing['cost'],
                    'alert_quantity' => $ing['alert'],
                    'unit_id' => $unitIds[$ing['unit']],
                    'purchase_unit_id' => $unitIds[$ing['unit']],
                    'conversion_rate' => 1,
                    'consumption_unit_cost' => $ing['cost'],
                    'user_id' => $adminUserId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            $ingredientMap[$ing['name']] = ['id' => $ingId, 'cost' => $ing['cost']];
        }

        // Modifiers
        $modifierIds = [];
        foreach ([
            ['Extra Desi Ghee Tadka', 35],
            ['Extra Butter Cube', 25],
            ['Extra Mozzarella / Cheese', 45],
            ['Jain Prep (No Onion / Garlic)', 0],
            ['Less Spicy (Mild)', 0],
            ['Extra Boondi Raita', 40],
        ] as [$modName, $modPrice]) {
            $mod = DB::table('tbl_modifiers')->where('company_id', $companyId)->where('name', $modName)->where('del_status', 'Live')->first(['id']);
            $modifierIds[] = $mod !== null
                ? (int) $mod->id
                : (int) DB::table('tbl_modifiers')->insertGetId([
                    'name' => $modName,
                    'price' => $modPrice,
                    'description' => $modName,
                    'tax_information' => json_encode([], JSON_THROW_ON_ERROR),
                    'user_id' => $adminUserId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
        }

        // Categories (9 rich groups covering all 50 items)
        $categoriesOrder = [
            'Chaat & Starters',
            'Tandoor & Kebabs',
            'North Indian Curries',
            'Biryani & Rice',
            'Indian Breads',
            'South Indian Tiffins',
            'Thalis & Combos',
            'Beverages & Chai',
            'Desserts & Sweets',
        ];
        $categoryIds = [];
        foreach ($categoriesOrder as $idx => $catName) {
            $cat = DB::table('tbl_food_menu_categories')
                ->where('company_id', $companyId)
                ->where('category_name', $catName)
                ->where('del_status', 'Live')
                ->first(['id']);
            $categoryIds[$catName] = $cat !== null
                ? (int) $cat->id
                : (int) DB::table('tbl_food_menu_categories')->insertGetId([
                    'category_name' => $catName,
                    'description' => $catName,
                    'user_id' => $adminUserId,
                    'company_id' => $companyId,
                    'order_by' => $idx + 1,
                    'del_status' => 'Live',
                ]);
        }

        // 50 Food Menus + Recipes + Modifiers
        $gstJson = json_encode([
            ['tax_field_id' => 1, 'tax_field_company_id' => $companyId, 'tax_field_name' => 'CGST', 'tax_field_percentage' => '2.5'],
            ['tax_field_id' => 2, 'tax_field_company_id' => $companyId, 'tax_field_name' => 'SGST', 'tax_field_percentage' => '2.5'],
        ], JSON_THROW_ON_ERROR);

        $menuIds = [];
        foreach (self::MENU_ITEMS as $item) {
            $existingMenu = DB::table('tbl_food_menus')
                ->where('company_id', $companyId)
                ->where('code', $item['code'])
                ->where('del_status', 'Live')
                ->first(['id']);

            if ($existingMenu !== null) {
                $menuId = (int) $existingMenu->id;
            } else {
                $menuId = (int) DB::table('tbl_food_menus')->insertGetId([
                    'code' => $item['code'],
                    'name' => $item['name'],
                    'alternative_name' => $item['alt'],
                    'category_id' => $categoryIds[$item['cat']],
                    'description' => "{$item['name']} ({$item['alt']})",
                    'sale_price' => $item['price'],
                    'sale_price_take_away' => $item['price'],
                    'sale_price_delivery' => $item['price'] + 20,
                    'total_cost' => round($item['price'] * 0.32, 2),
                    'loyalty_point' => (int) floor($item['price'] / 50),
                    'veg_item' => $item['veg'],
                    'beverage_item' => $item['bev'],
                    'bar_item' => 'Bar No',
                    'product_type' => $item['type'],
                    'tax_information' => $gstJson,
                    'tax_string' => 'CGST:SGST:',
                    'user_id' => $adminUserId,
                    'company_id' => $companyId,
                    'show_online' => 'Yes',
                    'del_status' => 'Live',
                ]);

                $ingMeta = $ingredientMap[$item['ing']];
                DB::table('tbl_food_menus_ingredients')->insert([
                    'ingredient_id' => $ingMeta['id'],
                    'consumption' => 0.15,
                    'food_menu_id' => $menuId,
                    'user_id' => $adminUserId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                    'cost' => round($ingMeta['cost'] * 0.15, 2),
                    'total' => round($ingMeta['cost'] * 0.15, 2),
                ]);

                foreach (array_slice($modifierIds, 0, 3) as $modId) {
                    DB::table('tbl_food_menus_modifiers')->insert([
                        'modifier_id' => $modId,
                        'food_menu_id' => $menuId,
                        'user_id' => $adminUserId,
                        'company_id' => $companyId,
                        'del_status' => 'Live',
                    ]);
                }
            }
            $menuIds[] = $menuId;
        }

        // Suppliers & Customers (Indian names & GST/phone)
        $supplierIds = [];
        foreach ([
            ['Metro Cash & Carry India', 'Rajesh Kumar', '+919880112201', 'info@metroindia.test', 'Yeshwanthpur, Bengaluru'],
            ['Nandini Dairy & Fresh Produce', 'Suresh Gowda', '+919880112202', 'orders@nandinifresh.test', 'Koramangala, Bengaluru'],
            ['Everest Spice Traders', 'Meena Patel', '+919880112203', 'supply@everestspices.test', 'KR Market, Bengaluru'],
        ] as [$sName, $sContact, $sPhone, $sEmail, $sAddr]) {
            $s = DB::table('tbl_suppliers')->where('company_id', $companyId)->where('name', $sName)->where('del_status', 'Live')->first(['id']);
            $supplierIds[] = $s !== null
                ? (int) $s->id
                : (int) DB::table('tbl_suppliers')->insertGetId([
                    'name' => $sName,
                    'contact_person' => $sContact,
                    'phone' => $sPhone,
                    'email' => $sEmail,
                    'address' => $sAddr,
                    'description' => 'Verified Indian wholesale vendor',
                    'user_id' => $adminUserId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
        }

        $customerIds = [];
        foreach ([
            ['Ananya Krishnan', '+919900112211', 'ananya.k@customer.test', 'HSR Layout, Bengaluru'],
            ['Vikramaditya Rao', '+919900112212', 'vikram.rao@customer.test', 'Indiranagar, Bengaluru'],
            ['Sneha Kulkarni', '+919900112213', 'sneha.k@customer.test', 'Jayanagar, Bengaluru'],
            ['Karthik Subramanian', '+919900112214', 'karthik.s@customer.test', 'Whitefield, Bengaluru'],
        ] as [$cName, $cPhone, $cEmail, $cAddr]) {
            $c = DB::table('tbl_customers')->where('company_id', $companyId)->where('phone', $cPhone)->where('del_status', 'Live')->first(['id']);
            $customerIds[] = $c !== null
                ? (int) $c->id
                : (int) DB::table('tbl_customers')->insertGetId([
                    'name' => $cName,
                    'phone' => $cPhone,
                    'email' => $cEmail,
                    'address' => $cAddr,
                    'company_id' => $companyId,
                    'user_id' => $adminUserId,
                    'del_status' => 'Live',
                ]);
        }

        // Expense Category
        $expCat = DB::table('tbl_expense_items')->where('company_id', $companyId)->where('name', 'Kitchen Gas & Utilities')->where('del_status', 'Live')->first(['id']);
        $expCatId = $expCat !== null
            ? (int) $expCat->id
            : (int) DB::table('tbl_expense_items')->insertGetId([
                'name' => 'Kitchen Gas & Utilities',
                'description' => 'Commercial LPG cylinders & utilities',
                'company_id' => $companyId,
                'user_id' => $adminUserId,
                'del_status' => 'Live',
            ]);

        // Per-Outlet setup: Counters, Printers, Kitchens, Areas, Tables, Opening Stock, and Sample INR Sales
        $menuIdCsv = implode(',', $menuIds);
        foreach ($outlets as $oIdx => $outlet) {
            $outletId = (int) $outlet->id;

            DB::table('tbl_outlets')->where('id', $outletId)->update([
                'food_menus' => $menuIdCsv,
                'has_kitchen' => 'Yes',
            ]);

            if (! DB::table('tbl_printers')->where('outlet_id', $outletId)->where('del_status', 'Live')->exists()) {
                $billPrinterId = (int) DB::table('tbl_printers')->insertGetId([
                    'title' => 'Front Counter 80mm Thermal',
                    'type' => 'network',
                    'profile_' => 'default',
                    'characters_per_line' => 48,
                    'printer_ip_address' => '192.168.1.50',
                    'printer_port' => '9100',
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'print_format' => '80mm',
                    'open_cash_drawer_when_printing_invoice' => 'Yes',
                    'del_status' => 'Live',
                ]);
                $kitchenPrinterId = (int) DB::table('tbl_printers')->insertGetId([
                    'title' => 'Indian Kitchen KOT Printer',
                    'type' => 'network',
                    'profile_' => 'default',
                    'characters_per_line' => 48,
                    'printer_ip_address' => '192.168.1.51',
                    'printer_port' => '9100',
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'print_format' => '80mm',
                    'open_cash_drawer_when_printing_invoice' => 'No',
                    'del_status' => 'Live',
                ]);
            } else {
                $billPrinterId = (int) DB::table('tbl_printers')->where('outlet_id', $outletId)->where('del_status', 'Live')->value('id');
                $kitchenPrinterId = $billPrinterId;
            }

            if (! DB::table('tbl_counters')->where('outlet_id', (string) $outletId)->where('del_status', 'Live')->exists()) {
                DB::table('tbl_counters')->insert([
                    [
                        'name' => 'Counter 1 (Main Desk)',
                        'outlet_id' => (string) $outletId,
                        'bill_printer_id' => $billPrinterId,
                        'user_id' => $adminUserId,
                        'company_id' => $companyId,
                        'del_status' => 'Live',
                    ],
                    [
                        'name' => 'Counter 2 (Express Parcel)',
                        'outlet_id' => (string) $outletId,
                        'bill_printer_id' => $billPrinterId,
                        'user_id' => $adminUserId,
                        'company_id' => $companyId,
                        'del_status' => 'Live',
                    ],
                ]);
            }

            // Kitchen Stations & Category Mapping
            if (! DB::table('tbl_kitchens')->where('outlet_id', $outletId)->where('del_status', 'Live')->exists()) {
                $mainKitchenId = (int) DB::table('tbl_kitchens')->insertGetId([
                    'name' => 'Main Indian Curry & Biryani Kitchen',
                    'printer_id' => $kitchenPrinterId,
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]);
                $tandoorKitchenId = (int) DB::table('tbl_kitchens')->insertGetId([
                    'name' => 'Tandoor, Kebab & Breads Station',
                    'printer_id' => $kitchenPrinterId,
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]);
                $chaiBarKitchenId = (int) DB::table('tbl_kitchens')->insertGetId([
                    'name' => 'Chai, Lassi & Dessert Counter',
                    'printer_id' => $kitchenPrinterId,
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]);

                $kitchenMap = [
                    'Chaat & Starters' => $mainKitchenId,
                    'Tandoor & Kebabs' => $tandoorKitchenId,
                    'North Indian Curries' => $mainKitchenId,
                    'Biryani & Rice' => $mainKitchenId,
                    'Indian Breads' => $tandoorKitchenId,
                    'South Indian Tiffins' => $mainKitchenId,
                    'Thalis & Combos' => $mainKitchenId,
                    'Beverages & Chai' => $chaiBarKitchenId,
                    'Desserts & Sweets' => $chaiBarKitchenId,
                ];
                foreach ($kitchenMap as $catName => $kId) {
                    DB::table('tbl_kitchen_categories')->insert([
                        'kitchen_id' => $kId,
                        'cat_id' => $categoryIds[$catName],
                        'via_printer' => $kitchenPrinterId,
                        'outlet_id' => $outletId,
                        'del_status' => 'Live',
                    ]);
                }
            }

            // Dining Areas & 10 Floor Tables
            if (! DB::table('tbl_areas')->where('outlet_id', $outletId)->where('del_status', 'Live')->exists()) {
                $mainAreaId = (int) DB::table('tbl_areas')->insertGetId([
                    'area_name' => 'Main Dining Hall',
                    'description' => 'Ground floor air-conditioned dining',
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]);
                $loungeAreaId = (int) DB::table('tbl_areas')->insertGetId([
                    'area_name' => 'Family AC Lounge',
                    'description' => 'Group tables & family seating',
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]);
                $patioAreaId = (int) DB::table('tbl_areas')->insertGetId([
                    'area_name' => 'Courtyard Chai Patio',
                    'description' => 'Open outdoor café seating',
                    'company_id' => $companyId,
                    'outlet_id' => $outletId,
                    'del_status' => 'Live',
                ]);

                foreach (range(1, 10) as $tNum) {
                    $areaId = $tNum <= 4 ? $mainAreaId : ($tNum <= 7 ? $loungeAreaId : $patioAreaId);
                    $cap = $tNum <= 2 ? 2 : ($tNum <= 7 ? 4 : 6);
                    DB::table('tbl_tables')->insert([
                        'area' => $areaId,
                        'name' => 'Table T'.str_pad((string) $tNum, 2, '0', STR_PAD_LEFT),
                        'sit_capacity' => (string) $cap,
                        'position' => "Zone {$areaId}-{$tNum}",
                        'description' => "{$cap} Seater",
                        'user_id' => $adminUserId,
                        'outlet_id' => $outletId,
                        'company_id' => $companyId,
                        'del_status' => 'Live',
                        'is_setting' => 1,
                    ]);
                }
            }

            // Opening Stock Purchase (seed once per outlet)
            $purchaseRef = "PO-IND-{$companyId}-{$outletId}";
            if (! DB::table('tbl_purchase')->where('outlet_id', $outletId)->where('reference_no', $purchaseRef)->exists()) {
                $today = now()->format('Y-m-d');
                $purchaseId = (int) DB::table('tbl_purchase')->insertGetId([
                    'reference_no' => $purchaseRef,
                    'supplier_id' => $supplierIds[0],
                    'date' => $today,
                    'subtotal' => 24500.00,
                    'other' => 0,
                    'grand_total' => 24500.00,
                    'paid' => 18000.00,
                    'due' => 6500.00,
                    'note' => 'Initial Indian pantry & spice stock',
                    'user_id' => $adminUserId,
                    'outlet_id' => $outletId,
                    'payment_id' => $cashPaymentId,
                    'del_status' => 'Live',
                ]);

                foreach ($ingredientsSpec as $ingIdx => $ing) {
                    $meta = $ingredientMap[$ing['name']];
                    // Make 2 ingredients deliberately below alert_quantity so Low Stock Alerts renders cleanly
                    $qty = $ingIdx < 2 ? max(2, $ing['alert'] - 5) : $ing['alert'] + 25;
                    DB::table('tbl_purchase_ingredients')->insert([
                        'ingredient_id' => $meta['id'],
                        'unit_price' => $meta['cost'],
                        'cost_per_unit' => $meta['cost'],
                        'quantity_amount' => $qty,
                        'total' => round($meta['cost'] * $qty, 2),
                        'purchase_id' => $purchaseId,
                        'outlet_id' => $outletId,
                        'del_status' => 'Live',
                    ]);
                }

                // Sample Expense
                DB::table('tbl_expenses')->insert([
                    'date' => $today,
                    'amount' => 3200.00,
                    'category_id' => $expCatId,
                    'employee_id' => $adminUserId,
                    'note' => 'Commercial LPG Refill (2 Cylinders)',
                    'user_id' => $adminUserId,
                    'outlet_id' => $outletId,
                    'payment_id' => $cashPaymentId,
                    'del_status' => 'Live',
                ]);
            }

            // Sample INR Sales across Dine In / Take Away / Delivery (seed once per outlet)
            $sampleMarker = "INV-IND-{$outletId}-001";
            if (! DB::table('tbl_sales')->where('outlet_id', $outletId)->where('sale_no', $sampleMarker)->exists()) {
                $firstTableId = (int) (DB::table('tbl_tables')->where('outlet_id', $outletId)->value('id') ?? 1);
                $waiterId = $waiterIds[0];
                $salesTemplates = [
                    ['no' => $sampleMarker, 'type' => 1, 'daysAgo' => 0, 'cust' => $customerIds[0], 'due' => 0.00, 'menus' => [[11, 2], [24, 4], [40, 2]]], // Paneer Butter Masala + Butter Naan + Chai
                    ['no' => "INV-IND-{$outletId}-002", 'type' => 2, 'daysAgo' => 0, 'cust' => $customerIds[1], 'due' => 0.00, 'menus' => [[18, 2], [3, 1], [42, 2]]], // Hyderabadi Biryani + Paneer Tikka + Mango Lassi
                    ['no' => "INV-IND-{$outletId}-003", 'type' => 3, 'daysAgo' => 1, 'cust' => $customerIds[2], 'due' => 350.00, 'menus' => [[29, 3], [31, 2], [41, 3]]], // Masala Dosa + Idli Vada + Filter Coffee
                    ['no' => "INV-IND-{$outletId}-004", 'type' => 1, 'daysAgo' => 3, 'cust' => $customerIds[3], 'due' => 0.00, 'menus' => [[15, 2], [25, 4], [46, 2]]], // Butter Chicken + Garlic Naan + Gulab Jamun
                ];

                if ($oIdx > 0) {
                    // Differentiate second outlet insight totals clearly!
                    array_pop($salesTemplates);
                }

                foreach ($salesTemplates as $tpl) {
                    $saleDate = now()->subDays($tpl['daysAgo'])->format('Y-m-d');
                    $subTotal = 0.0;
                    $lines = [];
                    $totalQty = 0;

                    foreach ($tpl['menus'] as [$menuIdx, $qty]) {
                        $spec = self::MENU_ITEMS[$menuIdx];
                        $mId = $menuIds[$menuIdx];
                        $lineAmt = $spec['price'] * $qty;
                        $subTotal += $lineAmt;
                        $totalQty += $qty;
                        $lines[] = ['menu_id' => $mId, 'name' => $spec['name'], 'price' => $spec['price'], 'qty' => $qty];
                    }

                    $vat = round($subTotal * 0.05, 2);
                    $payable = round($subTotal + $vat, 2);
                    $paid = max(0.0, round($payable - $tpl['due'], 2));

                    $saleId = (int) DB::table('tbl_sales')->insertGetId([
                        'customer_id' => (string) $tpl['cust'],
                        'sale_no' => $tpl['no'],
                        'total_items' => $totalQty,
                        'sub_total' => $subTotal,
                        'paid_amount' => $paid,
                        'due_amount' => $tpl['due'],
                        'disc' => '0',
                        'disc_actual' => 0.00,
                        'vat' => $vat,
                        'total_payable' => $payable,
                        'payment_method_id' => $cashPaymentId,
                        'close_time' => '19:45:00',
                        'table_id' => $firstTableId,
                        'total_item_discount_amount' => 0.00,
                        'sub_total_with_discount' => $subTotal,
                        'sub_total_discount_amount' => 0.00,
                        'total_discount_amount' => 0.00,
                        'sub_total_discount_value' => '0',
                        'sub_total_discount_type' => 'fixed',
                        'sale_date' => $saleDate,
                        'order_time' => '19:15:00',
                        'user_id' => $adminUserId,
                        'waiter_id' => $waiterId,
                        'outlet_id' => $outletId,
                        'company_id' => $companyId,
                        'order_status' => 3,
                        'order_type' => $tpl['type'],
                        'del_status' => 'Live',
                    ]);

                    foreach ($lines as $ln) {
                        DB::table('tbl_sales_details')->insert([
                            'food_menu_id' => $ln['menu_id'],
                            'menu_name' => $ln['name'],
                            'qty' => $ln['qty'],
                            'menu_price_without_discount' => $ln['price'],
                            'menu_price_with_discount' => $ln['price'],
                            'menu_unit_price' => $ln['price'],
                            'menu_vat_percentage' => 5.0,
                            'menu_taxes' => $gstJson,
                            'discount_type' => 'fixed',
                            'menu_discount_value' => '0',
                            'discount_amount' => 0,
                            'cooking_status' => 'Done',
                            'cooking_start_time' => '19:18:00',
                            'cooking_done_time' => '19:35:00',
                            'previous_id' => 0,
                            'order_status' => 3,
                            'sales_id' => $saleId,
                            'user_id' => $adminUserId,
                            'outlet_id' => $outletId,
                            'del_status' => 'Live',
                        ]);
                    }

                    if ($paid > 0) {
                        DB::table('tbl_sale_payments')->insert([
                            'payment_id' => $cashPaymentId,
                            'payment_name' => 'Cash',
                            'amount' => $paid,
                            'sale_id' => $saleId,
                            'user_id' => $adminUserId,
                            'outlet_id' => $outletId,
                            'del_status' => 'Live',
                        ]);
                    }
                }
            }
        }
    }
}
