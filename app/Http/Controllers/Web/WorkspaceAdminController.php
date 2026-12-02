<?php

namespace App\Http\Controllers\Web;

use App\Domain\Billing\Services\EntitlementService;
use App\Domain\Finance\Services\RegisterService;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Repositories\AuthIdentityRepository;
use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantBackfillService;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Web screens & mutations for Outlets, Areas, Counters, Printers, Tables/QR,
 * Staff Users, Roles, Attendance, Cash Register, and Reservations.
 */
final class WorkspaceAdminController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
        private readonly RegisterService $registers,
        private readonly LegacyPasswordAdapter $passwords,
        private readonly AuthIdentityRepository $identities,
        private readonly TenantBackfillService $backfill,
        private readonly EntitlementService $entitlements,
        private readonly QrTokenService $qrTokens,
    ) {}

    public function outlets(Request $request): View
    {
        $actor = $this->authorizeModule($request, 67, 'view');
        $companyId = $this->context->requireCompanyId();

        return view('outlets.index', [
            'outlets' => DB::table('tbl_outlets')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('id')->get(['id', 'outlet_name', 'outlet_code', 'phone', 'active_status']),
            'areas' => DB::table('tbl_areas')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('id')->get(['id', 'area_name', 'outlet_id']),
            'counters' => DB::table('tbl_counters')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('id')->get(['id', 'name', 'outlet_id']),
            'printers' => DB::table('tbl_printers')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('id')->get(['id', 'title', 'type', 'printer_ip_address']),
            'canAdd' => $this->policy->accessModule($actor, 67, 'add'),
        ]);
    }

    public function storeOutletSubResource(Request $request, string $kind): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 67, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if ($kind === 'area') {
            $v = $request->validate(['area_name' => ['required', 'string', 'max:250']]);
            DB::table('tbl_areas')->insert(['area_name' => $v['area_name'], 'outlet_id' => $outletId, 'company_id' => $companyId, 'del_status' => 'Live']);
        } elseif ($kind === 'counter') {
            $v = $request->validate(['name' => ['required', 'string', 'max:55']]);
            DB::table('tbl_counters')->insert(['name' => $v['name'], 'outlet_id' => (string) $outletId, 'bill_printer_id' => 0, 'user_id' => $actor->id, 'company_id' => $companyId, 'del_status' => 'Live']);
        } elseif ($kind === 'printer') {
            $v = $request->validate(['title' => ['required', 'string', 'max:250'], 'type' => ['required', 'string', 'max:100'], 'printer_ip_address' => ['nullable', 'string', 'max:20']]);
            DB::table('tbl_printers')->insert([
                'title' => $v['title'],
                'type' => $v['type'],
                'printer_ip_address' => (string) ($v['printer_ip_address'] ?? ''),
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'open_cash_drawer_when_printing_invoice' => 'No',
                'del_status' => 'Live',
            ]);
        } else {
            abort(404);
        }

        $this->rbac->recordAudit($actor->id, 'Outlet Setup Added', "Added {$kind}", $outletId);

        return to_route('outlets')->with('status', ucfirst($kind).' saved.');
    }

    public function tables(Request $request): View
    {
        [$companyId, $outletId] = $this->authorizeOutlet($request);

        return view('tables.designer', [
            'tables' => DB::table('tbl_tables')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')->orderBy('id')->get(['id', 'name', 'sit_capacity', 'position', 'area']),
            'areas' => DB::table('tbl_areas')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('del_status', 'Live')->pluck('area_name', 'id')->all(),
            'issuedQr' => session('issued_qr_url'),
        ]);
    }

    public function storeTable(Request $request): RedirectResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);

        $v = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'sit_capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'area' => ['nullable', 'integer'],
        ]);

        DB::table('tbl_tables')->insert([
            'name' => $v['name'],
            'sit_capacity' => (string) $v['sit_capacity'],
            'area' => isset($v['area']) ? (int) $v['area'] : null,
            'position' => 'Center',
            'user_id' => $actor->id,
            'outlet_id' => $outletId,
            'company_id' => $companyId,
            'del_status' => 'Live',
        ]);

        return to_route('tables')->with('status', 'Table added.');
    }

    public function issueTableQr(Request $request, int $table): RedirectResponse
    {
        [$companyId, $outletId] = $this->authorizeOutlet($request);

        $exists = DB::table('tbl_tables')
            ->where('id', $table)
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->exists();
        abort_unless($exists, 404);

        $token = $this->qrTokens->issue('self_order', $companyId, $outletId, $table);

        return to_route('tables')
            ->with('issued_qr_url', url('/api/v1/public/self-order/'.$token))
            ->with('status', 'QR self-order token issued for table #'.$table);
    }

    public function users(Request $request): View
    {
        $actor = $this->authorizeModule($request, 291, 'view');
        $companyId = $this->context->requireCompanyId();

        return view('users.index', [
            'users' => DB::table('tbl_users')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('id')->get(['id', 'full_name', 'email_address', 'designation', 'role', 'active_status']),
            'roles' => DB::table('tbl_roles')->where('company_id', $companyId)->where('del_status', 'Live')->pluck('role_name', 'id')->all(),
            'outlets' => DB::table('tbl_outlets')->where('company_id', $companyId)->where('del_status', 'Live')->pluck('outlet_name', 'id')->all(),
            'canAdd' => $this->policy->accessModule($actor, 291, 'add'),
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 291, 'add');
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:25'],
            'phone' => ['required', 'string', 'max:50'],
            'email_address' => ['required', 'email', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'designation' => ['required', 'string', 'max:100'],
            'role_id' => ['nullable', 'integer'],
        ]);

        if ($this->identities->findActiveByEmail($validated['email_address']) !== null) {
            return back()->withErrors(['email_address' => 'Email already exists.'])->withInput();
        }

        $roleId = isset($validated['role_id']) ? (int) $validated['role_id'] : null;
        $this->entitlements->runWithQuotaSlot($companyId, 'users', function () use ($validated, $companyId, $outletId, $roleId, $actor): void {
            $user = ZoloUser::query()->create([
                'full_name' => $validated['full_name'],
                'phone' => $validated['phone'],
                'email_address' => strtolower(trim($validated['email_address'])),
                'password' => $this->passwords->hashPassword($validated['password']),
                'password_algo' => 'argon2id',
                'designation' => $validated['designation'],
                'will_login' => 'Yes',
                'role' => 'User',
                'role_id' => $roleId,
                'outlet_id' => $outletId,
                'outlets' => (string) $outletId,
                'company_id' => $companyId,
                'active_status' => 'Active',
                'del_status' => 'Live',
                'created_id' => $actor->id,
            ]);
            $this->backfill->provisionUserMembership($companyId, $user->id, $roleId, [$outletId], false, false, 'active');
        });

        return to_route('users')->with('status', 'Staff user created.');
    }

    public function roles(Request $request): View
    {
        $actor = $this->authorizeModule($request, 285, 'view');
        $companyId = $this->context->requireCompanyId();

        return view('roles.index', [
            'roles' => DB::table('tenant_roles')->where('company_id', $companyId)->where('del_status', 'Live')->orderBy('id')->get(['id', 'name', 'slug', 'is_system']),
            'permissions' => DB::table('tenant_permissions')->orderBy('legacy_parent_id')->limit(100)->get(['id', 'permission_key', 'module_name', 'action_name']),
            'canAdd' => $this->policy->accessModule($actor, 285, 'add'),
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 285, 'add');
        $companyId = $this->context->requireCompanyId();

        $v = $request->validate(['role_name' => ['required', 'string', 'max:250']]);
        DB::transaction(function () use ($v, $companyId, $actor): void {
            $legacyRole = Role::query()->create([
                'role_name' => $v['role_name'],
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);
            DB::table('tenant_roles')->insert([
                'company_id' => $companyId,
                'legacy_role_id' => $legacyRole->id,
                'name' => $v['role_name'],
                'slug' => substr(Str::slug($v['role_name'], '_').'_'.$legacyRole->id, 0, 120),
                'is_system' => false,
                'grant_ceiling_version' => 1,
                'del_status' => 'Live',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->rbac->recordAudit($actor->id, 'Role Created', $v['role_name'], $this->context->outletId());
        });

        return to_route('roles.index')->with('status', 'Role created.');
    }

    public function attendance(Request $request): View
    {
        $actor = $this->authorizeModule($request, 310, 'view');
        $companyId = $this->context->requireCompanyId();

        $records = DB::table('tbl_attendance as a')
            ->leftJoin('tbl_users as u', 'u.id', '=', 'a.employee_id')
            ->where('a.company_id', $companyId)
            ->where('a.del_status', 'Live')
            ->orderByDesc('a.id')
            ->limit(100)
            ->get(['a.id', 'a.reference_no', 'a.date', 'a.in_time', 'a.out_time', 'a.is_closed', 'u.full_name as employee_name']);

        return view('attendance.index', [
            'records' => $records,
            'canPunch' => $this->policy->accessModule($actor, 310, 'check_in'),
        ]);
    }

    public function punchAttendance(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 310, 'check_in');
        $companyId = $this->context->requireCompanyId();
        $v = $request->validate(['action' => ['required', 'in:check_in,check_out']]);
        $today = now()->format('Y-m-d');

        if ($v['action'] === 'check_in') {
            DB::table('tbl_attendance')->insert([
                'reference_no' => 'ATT-'.now()->format('YmdHis'),
                'employee_id' => $actor->id,
                'date' => $today,
                'in_time' => now()->format('H:i:s'),
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
                'is_closed' => 2,
            ]);

            return to_route('attendance.index')->with('status', 'Checked in successfully.');
        }

        $open = DB::table('tbl_attendance')->where('company_id', $companyId)->where('employee_id', $actor->id)->where('date', $today)->where('is_closed', 2)->orderByDesc('id')->first();
        if ($open !== null) {
            DB::table('tbl_attendance')->where('id', $open->id)->update(['out_time' => now()->format('H:i:s'), 'is_closed' => 1]);
        }

        return to_route('attendance.index')->with('status', 'Checked out successfully.');
    }

    public function register(Request $request): View
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);

        return view('register.index', [
            'summary' => $this->registers->getRegisterSummary($companyId, $outletId, $actor->id),
            'activeRegister' => DB::table('tbl_register')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('register_status', 1)->orderByDesc('id')->first(),
            'counters' => DB::table('tbl_counters')->where('company_id', $companyId)->where('outlet_id', (string) $outletId)->where('del_status', 'Live')->pluck('name', 'id')->all(),
        ]);
    }

    public function openRegister(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 73, 'pos_1');
        $v = $request->validate(['counter_id' => ['required', 'integer', 'min:1'], 'opening_balance' => ['required', 'numeric', 'min:0']]);
        try {
            $this->registers->openRegister($this->context->requireCompanyId(), $this->context->requireOutletId(), $actor->id, (int) $v['counter_id'], (string) $v['opening_balance']);
        } catch (\RuntimeException $exception) {
            return to_route('register')->withErrors(['register' => $exception->getMessage()]);
        }

        return to_route('register')->with('status', 'Register opened.');
    }

    public function closeRegister(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 73, 'pos_21');
        $v = $request->validate(['closing_balance' => ['nullable', 'numeric', 'min:0']]);
        try {
            $this->registers->closeRegister($this->context->requireCompanyId(), $this->context->requireOutletId(), $actor->id, isset($v['closing_balance']) ? (string) $v['closing_balance'] : null);
        } catch (\RuntimeException $exception) {
            return to_route('register')->withErrors(['register' => $exception->getMessage()]);
        }

        return to_route('register')->with('status', 'Register closed.');
    }

    public function reservations(Request $request): View
    {
        [$companyId, $outletId] = $this->authorizeOutlet($request);

        return view('reservations.index', [
            'reservations' => DB::table('tbl_reservations')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'name', 'phone', 'number_of_guest', 'reservation_date', 'reservation_time', 'status']),
        ]);
    }

    public function storeReservation(Request $request): RedirectResponse
    {
        [$companyId, $outletId] = $this->authorizeOutlet($request);

        $v = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'phone' => ['required', 'string', 'max:50'],
            'number_of_guest' => ['required', 'integer', 'min:1'],
            'reservation_date' => ['required', 'date'],
            'reservation_time' => ['required', 'string', 'max:55'],
        ]);

        DB::table('tbl_reservations')->insert(array_merge($v, [
            'company_id' => $companyId,
            'outlet_id' => $outletId,
            'status' => 'Confirmed',
            'del_status' => 'Live',
        ]));

        return to_route('reservations.index')->with('status', 'Reservation created.');
    }

    /**
     * @return array{0: int, 1: int, 2: ZoloUser}
     */
    private function authorizeOutlet(Request $request): array
    {
        $actor = $request->user();
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();
        abort_unless($actor instanceof ZoloUser && $this->rbac->canAccessOutlet($actor, $outletId), 403);

        return [$companyId, $outletId, $actor];
    }

    private function authorizeModule(Request $request, int $moduleId, string $action): ZoloUser
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->policy->accessModule($actor, $moduleId, $action), 403);

        return $actor;
    }
}
