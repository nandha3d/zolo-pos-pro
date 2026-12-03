<?php

namespace App\Http\Controllers\Web;

use App\Domain\Finance\Services\RegisterService;
use App\Domain\Identity\Actions\ProvisionTenantUserAction;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\RoleAccess;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\QrTokenService;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Outlet\Services\WorkspaceSetupService;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use RuntimeException;

/**
 * Web screens & mutations for Outlets, Areas, Counters, Printers, Tables/QR,
 * Staff Users, Roles & Permissions Matrix, Attendance, Cash Register, and Reservations.
 */
final class WorkspaceAdminController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
        private readonly RegisterService $registers,
        private readonly ProvisionTenantUserAction $provisionUser,
        private readonly WorkspaceSetupService $workspaceSetup,
        private readonly QrTokenService $qrTokens,
    ) {}

    public function outlets(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 67, 'view');
        $companyId = $this->context->requireCompanyId();
        $activeOutletId = $this->context->requireOutletId();
        $accessibleOutletIds = $this->accessibleOutletIds($actor, $companyId);
        $scopedOutlets = $accessibleOutletIds !== [] ? $accessibleOutletIds : [0];

        return Inertia::render('Workspace/Outlets', [
            'heading' => 'Outlets',
            'activeOutletId' => $activeOutletId,
            'outlets' => DB::table('tbl_outlets')->where('company_id', $companyId)->whereIn('id', $scopedOutlets)->where('del_status', 'Live')->orderBy('id')->get(['id', 'outlet_name', 'outlet_code', 'phone', 'email', 'address', 'active_status'])->values()->all(),
            'areas' => DB::table('tbl_areas')->where('company_id', $companyId)->whereIn('outlet_id', $scopedOutlets)->where('del_status', 'Live')->orderBy('id')->get(['id', 'area_name', 'outlet_id'])->values()->all(),
            'counters' => DB::table('tbl_counters')->where('company_id', $companyId)->whereIn('outlet_id', array_map('strval', $scopedOutlets))->where('del_status', 'Live')->orderBy('id')->get(['id', 'name', 'outlet_id', 'bill_printer_id'])->values()->all(),
            'printers' => DB::table('tbl_printers')->where('company_id', $companyId)->whereIn('outlet_id', $scopedOutlets)->where('del_status', 'Live')->orderBy('id')->get(['id', 'title', 'type', 'printer_ip_address', 'printer_port', 'path', 'open_cash_drawer_when_printing_invoice'])->values()->all(),
            'canAdd' => $this->policy->accessModule($actor, 67, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 67, 'update'),
            'canManageArea' => $this->policy->accessModule($actor, 275, 'add'),
            'canManageCounter' => $this->policy->accessModule($actor, 353, 'add'),
            'canManagePrinter' => $this->policy->accessModule($actor, 35, 'add'),
        ]);
    }

    public function storeOutlet(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 67, 'add');
        $validated = $request->validate([
            'outlet_name' => ['required', 'string', 'max:100'],
            'outlet_code' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
        ]);

        $this->workspaceSetup->createOutlet($this->context->requireCompanyId(), $actor->id, $validated);

        return to_route('outlets')->with('status', 'Outlet created.');
    }

    public function updateOutlet(Request $request, int $outlet): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 67, 'update');
        abort_unless($this->rbac->canAccessOutlet($actor, $outlet), 403);
        $validated = $request->validate([
            'outlet_name' => ['required', 'string', 'max:100'],
            'outlet_code' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
            'active_status' => ['nullable', 'in:active,inactive'],
        ]);

        $this->workspaceSetup->updateOutlet($this->context->requireCompanyId(), $outlet, $actor->id, $validated);

        return to_route('outlets')->with('status', 'Outlet updated.');
    }

    public function switchOutlet(Request $request, int $outlet): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser && $this->rbac->canAccessOutlet($actor, $outlet), 403);
        if ($request->hasSession()) {
            $request->session()->put('outlet_id', $outlet);
        }

        return back()->with('status', 'Switched active outlet.');
    }

    public function storeOutletSubResource(Request $request, string $kind): RedirectResponse
    {
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if ($kind === 'area') {
            $actor = $this->authorizeModule($request, 275, 'add');
            abort_unless($this->rbac->canAccessOutlet($actor, $outletId), 403);
            $v = $request->validate(['area_name' => ['required', 'string', 'max:250']]);
            $this->workspaceSetup->createArea($companyId, $outletId, $actor->id, $v['area_name']);
        } elseif ($kind === 'counter') {
            $actor = $this->authorizeModule($request, 353, 'add');
            abort_unless($this->rbac->canAccessOutlet($actor, $outletId), 403);
            $v = $request->validate([
                'name' => ['required', 'string', 'max:55'],
                'bill_printer_id' => ['nullable', 'integer', 'min:0'],
            ]);
            $this->workspaceSetup->createCounter($companyId, $outletId, $actor->id, $v['name'], (int) ($v['bill_printer_id'] ?? 0));
        } elseif ($kind === 'printer') {
            $actor = $this->authorizeModule($request, 35, 'add');
            abort_unless($this->rbac->canAccessOutlet($actor, $outletId), 403);
            $v = $request->validate([
                'title' => ['required', 'string', 'max:250'],
                'type' => ['required', 'string', 'max:100'],
                'printer_ip_address' => ['nullable', 'string', 'max:45'],
                'printer_port' => ['nullable', 'string', 'max:20'],
                'path' => ['nullable', 'string', 'max:300'],
                'open_cash_drawer_when_printing_invoice' => ['nullable', 'in:Yes,No'],
            ]);
            $this->workspaceSetup->createPrinter($companyId, $outletId, $actor->id, $v);
        } else {
            abort(404);
        }

        return to_route('outlets')->with('status', ucfirst($kind).' saved.');
    }

    public function archiveOutletSubResource(Request $request, string $kind, int $id): RedirectResponse
    {
        $companyId = $this->context->requireCompanyId();
        $outletId = $this->context->requireOutletId();

        if ($kind === 'area') {
            $actor = $this->authorizeModule($request, 275, 'delete');
            abort_unless($this->rbac->canAccessOutlet($actor, $outletId), 403);
            $this->workspaceSetup->archiveArea($companyId, $outletId, $actor->id, $id);
        } elseif ($kind === 'counter') {
            $actor = $this->authorizeModule($request, 353, 'delete');
            abort_unless($this->rbac->canAccessOutlet($actor, $outletId), 403);
            $this->workspaceSetup->archiveCounter($companyId, $outletId, $actor->id, $id);
        } elseif ($kind === 'printer') {
            $actor = $this->authorizeModule($request, 35, 'delete');
            abort_unless($this->rbac->canAccessOutlet($actor, $outletId), 403);
            $this->workspaceSetup->archivePrinter($companyId, $outletId, $actor->id, $id);
        } else {
            abort(404);
        }

        return to_route('outlets')->with('status', ucfirst($kind).' archived.');
    }

    public function tables(Request $request): InertiaResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        abort_unless($this->policy->accessModule($actor, 280, 'view'), 403);

        $areas = DB::table('tbl_areas')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->orderBy('area_name')
            ->get(['id', 'area_name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->area_name])
            ->values()
            ->all();

        $tables = DB::table('tbl_tables as t')
            ->leftJoin('tbl_areas as a', function ($join) use ($companyId): void {
                $join->on('a.id', '=', 't.area')->where('a.company_id', '=', $companyId);
            })
            ->where('t.company_id', $companyId)
            ->where('t.outlet_id', $outletId)
            ->where('t.del_status', 'Live')
            ->orderBy('t.id')
            ->get(['t.id', 't.name', 't.sit_capacity', 't.position', 't.area', 'a.area_name'])
            ->values()
            ->all();

        return Inertia::render('Workspace/Tables', [
            'heading' => 'Floor Layout',
            'tables' => $tables,
            'areaOptions' => $areas,
            'issuedQr' => session('issued_qr_url'),
            'canAdd' => $this->policy->accessModule($actor, 280, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 280, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 280, 'delete'),
        ]);
    }

    public function storeTable(Request $request): RedirectResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        abort_unless($this->policy->accessModule($actor, 280, 'add'), 403);

        $v = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'sit_capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'area' => ['nullable', 'integer'],
            'position' => ['nullable', 'string', 'max:50'],
        ]);

        $this->workspaceSetup->createTable($companyId, $outletId, $actor->id, $v);

        return to_route('tables')->with('status', 'Table added.');
    }

    public function updateTable(Request $request, int $table): RedirectResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        abort_unless($this->policy->accessModule($actor, 280, 'update'), 403);

        $v = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'sit_capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'area' => ['nullable', 'integer'],
            'position' => ['nullable', 'string', 'max:50'],
        ]);

        $this->workspaceSetup->updateTable($companyId, $outletId, $actor->id, $table, $v);

        return to_route('tables')->with('status', 'Table updated.');
    }

    public function archiveTable(Request $request, int $table): RedirectResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        abort_unless($this->policy->accessModule($actor, 280, 'delete'), 403);

        $this->workspaceSetup->archiveTable($companyId, $outletId, $actor->id, $table);

        return to_route('tables')->with('status', 'Table archived.');
    }

    public function issueTableQr(Request $request, int $table): RedirectResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        abort_unless(
            $this->policy->accessModule($actor, 280, 'update') || $this->policy->accessModule($actor, 280, 'add'),
            403
        );

        $exists = DB::table('tbl_tables')
            ->where('id', $table)
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->exists();
        abort_unless($exists, 404);

        $token = $this->qrTokens->issue('self_order', $companyId, $outletId, $table);

        return to_route('tables')
            ->with('issued_qr_url', url('/online-order?token='.urlencode($token)))
            ->with('status', 'QR self-order token issued for table #'.$table);
    }

    public function users(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 291, 'view');
        $companyId = $this->context->requireCompanyId();

        $users = DB::table('tbl_users as u')
            ->leftJoin('tbl_roles as r', function ($join) use ($companyId): void {
                $join->on('r.id', '=', 'u.role_id')->where('r.company_id', '=', $companyId);
            })
            ->where('u.company_id', $companyId)
            ->where('u.del_status', 'Live')
            ->orderBy('u.id')
            ->get(['u.id', 'u.full_name', 'u.email_address', 'u.phone', 'u.designation', 'u.role', 'u.role_id', 'r.role_name', 'u.outlet_id', 'u.active_status', 'u.will_login'])
            ->values()
            ->all();

        $roleOptions = DB::table('tbl_roles')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('role_name')
            ->get(['id', 'role_name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->role_name])
            ->values()
            ->all();

        $outletOptions = DB::table('tbl_outlets')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('outlet_name')
            ->get(['id', 'outlet_name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->outlet_name])
            ->values()
            ->all();

        return Inertia::render('Workspace/Users', [
            'heading' => 'Staff',
            'users' => $users,
            'roleOptions' => $roleOptions,
            'outletOptions' => $outletOptions,
            'canAdd' => $this->policy->accessModule($actor, 291, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 291, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 291, 'delete'),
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
            'outlet_id' => ['nullable', 'integer'],
            'outlets' => ['nullable', 'string', 'max:100'],
            'will_login' => ['nullable', 'in:Yes,No'],
            'login_pin' => ['nullable', 'string', 'min:4', 'max:12'],
        ]);

        $targetOutletId = isset($validated['outlet_id']) ? (int) $validated['outlet_id'] : $outletId;

        try {
            $this->provisionUser->execute($actor, $companyId, $targetOutletId, $validated);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        } catch (RuntimeException $e) {
            return back()->withErrors(['user' => $e->getMessage()])->withInput();
        }

        return to_route('users')->with('status', 'Staff user created.');
    }

    public function updateUserStatus(Request $request, int $user): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 291, 'update');
        $companyId = $this->context->requireCompanyId();

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:25'],
            'phone' => ['required', 'string', 'max:50'],
            'designation' => ['required', 'string', 'max:100'],
            'active_status' => ['required', 'in:Active,Inactive'],
            'will_login' => ['required', 'in:Yes,No'],
        ]);

        abort_if($user === $actor->id && $validated['active_status'] === 'Inactive', 422, 'Cannot deactivate your own active account.');

        $updated = DB::table('tbl_users')
            ->where('id', $user)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->update([
                'full_name' => $validated['full_name'],
                'phone' => $validated['phone'],
                'designation' => $validated['designation'],
                'active_status' => $validated['active_status'],
                'will_login' => $validated['will_login'],
            ]);
        abort_if($updated === 0, 404);
        $this->rbac->recordAudit($actor->id, 'User Updated', "Staff #{$user} updated", $this->context->outletId());

        return to_route('users')->with('status', 'Staff user updated.');
    }

    public function archiveUser(Request $request, int $user): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 291, 'delete');
        abort_if($user === $actor->id, 422, 'Cannot archive your own active account.');
        $companyId = $this->context->requireCompanyId();

        DB::transaction(function () use ($companyId, $user, $actor): void {
            $updated = DB::table('tbl_users')
                ->where('id', $user)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted', 'active_status' => 'Inactive', 'will_login' => 'No']);
            abort_if($updated === 0, 404);

            DB::table('tenant_memberships')
                ->where('company_id', $companyId)
                ->where('user_id', $user)
                ->update(['state' => 'revoked', 'revoked_at' => now()]);
            $this->rbac->recordAudit($actor->id, 'User Archived', "Staff #{$user} archived", $this->context->outletId());
        });

        return to_route('users')->with('status', 'Staff user archived.');
    }

    public function roles(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 285, 'view');
        $companyId = $this->context->requireCompanyId();

        $roles = DB::table('tenant_roles')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderBy('id')
            ->get(['id', 'legacy_role_id', 'name', 'slug', 'is_system'])
            ->values()
            ->all();

        $permissions = DB::table('tenant_permissions')
            ->orderBy('legacy_parent_id')
            ->orderBy('legacy_child_id')
            ->get(['id', 'permission_key', 'module_name', 'action_name', 'legacy_parent_id', 'legacy_child_id'])
            ->values()
            ->all();

        $assignedRows = DB::table('tenant_role_permissions')
            ->where('company_id', $companyId)
            ->get(['role_id', 'permission_id']);

        $permissionsByRole = [];
        foreach ($assignedRows as $row) {
            $permissionsByRole[(int) $row->role_id][] = (int) $row->permission_id;
        }

        return Inertia::render('Workspace/Roles', [
            'heading' => 'Roles',
            'roles' => $roles,
            'permissions' => $permissions,
            'permissionsByRole' => $permissionsByRole,
            'actorPermissionIds' => $this->rbac->userPermissionIds($actor),
            'canAdd' => $this->policy->accessModule($actor, 285, 'add'),
            'canEdit' => $this->policy->accessModule($actor, 285, 'update'),
            'canDelete' => $this->policy->accessModule($actor, 285, 'delete'),
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 285, 'add');
        $companyId = $this->context->requireCompanyId();

        $v = $request->validate([
            'role_name' => ['required', 'string', 'max:250'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer'],
        ]);

        $requestedIds = $this->filterGrantCeiling($actor, $v['permission_ids'] ?? []);
        abort_if($requestedIds === null, 403, 'Cannot assign permissions outside grant ceiling.');

        DB::transaction(function () use ($v, $companyId, $actor, $requestedIds): void {
            $legacyRole = Role::query()->create([
                'role_name' => $v['role_name'],
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);
            $tenantRoleId = (int) DB::table('tenant_roles')->insertGetId([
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

            $this->syncTenantAndLegacyPermissions($companyId, $legacyRole->id, $tenantRoleId, $requestedIds);
            $this->rbac->recordAudit($actor->id, 'Role Created', $v['role_name'], $this->context->outletId());
        });

        return to_route('roles.index')->with('status', 'Role created.');
    }

    public function updateRole(Request $request, int $role): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 285, 'update');
        $companyId = $this->context->requireCompanyId();

        $tenantRole = DB::table('tenant_roles')
            ->where('id', $role)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->first();
        abort_if($tenantRole === null, 404);

        $v = $request->validate([
            'role_name' => ['required', 'string', 'max:250'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer'],
        ]);

        $requestedIds = $this->filterGrantCeiling($actor, $v['permission_ids'] ?? []);
        abort_if($requestedIds === null, 403, 'Cannot assign permissions outside grant ceiling.');

        DB::transaction(function () use ($v, $companyId, $tenantRole, $actor, $requestedIds): void {
            DB::table('tenant_roles')
                ->where('id', $tenantRole->id)
                ->update(['name' => $v['role_name'], 'updated_at' => now()]);

            if ($tenantRole->legacy_role_id !== null) {
                DB::table('tbl_roles')
                    ->where('id', (int) $tenantRole->legacy_role_id)
                    ->where('company_id', $companyId)
                    ->update(['role_name' => $v['role_name']]);
            }

            $this->syncTenantAndLegacyPermissions(
                $companyId,
                (int) ($tenantRole->legacy_role_id ?? 0),
                (int) $tenantRole->id,
                $requestedIds
            );
            $this->rbac->recordAudit($actor->id, 'Role Updated', $v['role_name'], $this->context->outletId());
        });

        return to_route('roles.index')->with('status', 'Role updated.');
    }

    public function archiveRole(Request $request, int $role): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 285, 'delete');
        $companyId = $this->context->requireCompanyId();

        $tenantRole = DB::table('tenant_roles')
            ->where('id', $role)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->first();
        abort_if($tenantRole === null || $tenantRole->is_system, 403);

        DB::transaction(function () use ($companyId, $tenantRole, $actor): void {
            DB::table('tenant_roles')->where('id', $tenantRole->id)->update(['del_status' => 'Deleted', 'updated_at' => now()]);
            if ($tenantRole->legacy_role_id !== null) {
                DB::table('tbl_roles')->where('id', (int) $tenantRole->legacy_role_id)->where('company_id', $companyId)->update(['del_status' => 'Deleted']);
            }
            $this->rbac->recordAudit($actor->id, 'Role Archived', (string) $tenantRole->name, $this->context->outletId());
        });

        return to_route('roles.index')->with('status', 'Role archived.');
    }

    public function attendance(Request $request): InertiaResponse
    {
        $actor = $this->authorizeModule($request, 310, 'view');
        $companyId = $this->context->requireCompanyId();

        $records = DB::table('tbl_attendance as a')
            ->leftJoin('tbl_users as u', 'u.id', '=', 'a.employee_id')
            ->where('a.company_id', $companyId)
            ->where('a.del_status', 'Live')
            ->orderByDesc('a.id')
            ->limit(150)
            ->get(['a.id', 'a.reference_no', 'a.date', 'a.in_time', 'a.out_time', 'a.is_closed', 'a.note', 'u.full_name as employee_name'])
            ->values()
            ->all();

        $employees = DB::table('tbl_users')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->where('active_status', 'Active')
            ->orderBy('full_name')
            ->get(['id', 'full_name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->full_name])
            ->values()
            ->all();

        return Inertia::render('Workspace/Attendance', [
            'heading' => 'Attendance',
            'records' => $records,
            'employeeOptions' => $employees,
            'canPunch' => $this->policy->accessModule($actor, 310, 'check_in'),
            'canAddManual' => $this->policy->accessModule($actor, 310, 'add'),
            'canDelete' => $this->policy->accessModule($actor, 310, 'delete'),
        ]);
    }

    public function punchAttendance(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 310, 'check_in');
        $companyId = $this->context->requireCompanyId();
        $v = $request->validate([
            'action' => ['required', 'in:check_in,check_out'],
            'employee_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $employeeId = (int) ($v['employee_id'] ?? $actor->id);
        abort_unless(
            DB::table('tbl_users')->where('id', $employeeId)->where('company_id', $companyId)->where('del_status', 'Live')->exists(),
            422
        );
        $today = now()->format('Y-m-d');

        if ($v['action'] === 'check_in') {
            DB::table('tbl_attendance')->insert([
                'reference_no' => 'ATT-'.now()->format('YmdHis'),
                'employee_id' => $employeeId,
                'date' => $today,
                'in_time' => now()->format('H:i:s'),
                'note' => (string) ($v['note'] ?? ''),
                'user_id' => $actor->id,
                'company_id' => $companyId,
                'del_status' => 'Live',
                'is_closed' => 2,
            ]);

            return to_route('attendance.index')->with('status', 'Checked in successfully.');
        }

        $open = DB::table('tbl_attendance')->where('company_id', $companyId)->where('employee_id', $employeeId)->where('date', $today)->where('is_closed', 2)->orderByDesc('id')->first();
        if ($open !== null) {
            DB::table('tbl_attendance')->where('id', $open->id)->update(['out_time' => now()->format('H:i:s'), 'is_closed' => 1]);
        }

        return to_route('attendance.index')->with('status', 'Checked out successfully.');
    }

    public function archiveAttendance(Request $request, int $attendance): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 310, 'delete');
        $companyId = $this->context->requireCompanyId();

        $updated = DB::table('tbl_attendance')
            ->where('id', $attendance)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->update(['del_status' => 'Deleted']);
        abort_if($updated === 0, 404);
        $this->rbac->recordAudit($actor->id, 'Attendance Archived', "Record #{$attendance}", $this->context->outletId());

        return to_route('attendance.index')->with('status', 'Attendance entry archived.');
    }

    public function register(Request $request): InertiaResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);

        $counters = DB::table('tbl_counters')
            ->where('company_id', $companyId)
            ->where('outlet_id', (string) $outletId)
            ->where('del_status', 'Live')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name])
            ->values()
            ->all();

        $denominations = DB::table('tbl_denominations')
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->orderByDesc('amount')
            ->get(['id', 'amount', 'description'])
            ->values()
            ->all();

        $history = DB::table('tbl_register')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->orderByDesc('id')
            ->limit(25)
            ->get(['id', 'opening_balance', 'closing_balance', 'opening_balance_date_time', 'closing_balance_date_time', 'register_status', 'sale_paid_amount', 'total_expense'])
            ->values()
            ->all();

        return Inertia::render('Workspace/Register', [
            'heading' => 'Cash Register',
            'summary' => $this->registers->getRegisterSummary($companyId, $outletId, $actor->id),
            'activeRegister' => DB::table('tbl_register')->where('company_id', $companyId)->where('outlet_id', $outletId)->where('register_status', 1)->orderByDesc('id')->first(),
            'counterOptions' => $counters,
            'denominations' => $denominations,
            'history' => $history,
            'currency' => (string) (DB::table('tbl_companies')->where('id', $companyId)->value('currency') ?? '$'),
        ]);
    }

    public function openRegister(Request $request): RedirectResponse
    {
        $actor = $this->authorizeModule($request, 73, 'pos_1');
        $v = $request->validate(['counter_id' => ['required', 'integer', 'min:1'], 'opening_balance' => ['required', 'numeric', 'min:0']]);
        try {
            $this->registers->openRegister($this->context->requireCompanyId(), $this->context->requireOutletId(), $actor->id, (int) $v['counter_id'], (string) $v['opening_balance']);
        } catch (RuntimeException $exception) {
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
        } catch (RuntimeException $exception) {
            return to_route('register')->withErrors(['register' => $exception->getMessage()]);
        }

        return to_route('register')->with('status', 'Register closed.');
    }

    public function reservations(Request $request): InertiaResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        $this->authorizeReservationAccess($actor);

        return Inertia::render('Workspace/Reservations', [
            'heading' => 'Reservations',
            'reservations' => DB::table('tbl_reservations')
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->orderByDesc('id')
                ->limit(150)
                ->get(['id', 'name', 'phone', 'email', 'number_of_guest', 'reservation_date', 'reservation_time', 'special_request', 'status'])
                ->values()
                ->all(),
            'canEdit' => $this->policy->accessModule($actor, 368, 'all_setting_reservation_order') || $this->policy->accessModule($actor, 73, 'pos_1'),
        ]);
    }

    public function storeReservation(Request $request): RedirectResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        $this->authorizeReservationAccess($actor);

        $v = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'number_of_guest' => ['required', 'integer', 'min:1'],
            'reservation_date' => ['required', 'date'],
            'reservation_time' => ['required', 'string', 'max:55'],
            'special_request' => ['nullable', 'string', 'max:300'],
        ]);

        $this->workspaceSetup->createReservation($companyId, $outletId, $actor->id, $v);

        return to_route('reservations.index')->with('status', 'Reservation created.');
    }

    public function updateReservationStatus(Request $request, int $reservation): RedirectResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        $this->authorizeReservationAccess($actor);

        $v = $request->validate([
            'status' => ['required', 'in:Confirmed,Seated,Completed,Cancelled'],
        ]);

        $this->workspaceSetup->updateReservationStatus($companyId, $outletId, $actor->id, $reservation, $v['status']);

        return to_route('reservations.index')->with('status', 'Reservation status updated.');
    }

    public function archiveReservation(Request $request, int $reservation): RedirectResponse
    {
        [$companyId, $outletId, $actor] = $this->authorizeOutlet($request);
        $this->authorizeReservationAccess($actor);

        $this->workspaceSetup->archiveReservation($companyId, $outletId, $actor->id, $reservation);

        return to_route('reservations.index')->with('status', 'Reservation archived.');
    }

    /**
     * @param  array<int, int|string>  $requestedIds
     * @return list<int>|null
     */
    private function filterGrantCeiling(ZoloUser $actor, array $requestedIds): ?array
    {
        $allowed = $this->rbac->userPermissionIds($actor);
        $normalized = array_values(array_unique(array_map('intval', $requestedIds)));
        foreach ($normalized as $id) {
            if (! in_array($id, $allowed, true)) {
                return null;
            }
        }

        return $normalized;
    }

    /**
     * @param  list<int>  $permissionIds
     */
    private function syncTenantAndLegacyPermissions(int $companyId, int $legacyRoleId, int $tenantRoleId, array $permissionIds): void
    {
        DB::table('tenant_role_permissions')
            ->where('company_id', $companyId)
            ->where('role_id', $tenantRoleId)
            ->delete();

        foreach ($permissionIds as $permId) {
            DB::table('tenant_role_permissions')->insertOrIgnore([
                'company_id' => $companyId,
                'role_id' => $tenantRoleId,
                'permission_id' => $permId,
                'created_at' => now(),
            ]);
        }

        if ($legacyRoleId > 0) {
            RoleAccess::query()->where('role_id', $legacyRoleId)->delete();
            $legacyPairs = DB::table('tenant_permissions')
                ->whereIn('id', $permissionIds)
                ->whereNotNull('legacy_parent_id')
                ->whereNotNull('legacy_child_id')
                ->get(['legacy_parent_id', 'legacy_child_id']);

            foreach ($legacyPairs as $pair) {
                RoleAccess::query()->create([
                    'role_id' => $legacyRoleId,
                    'access_parent_id' => (int) $pair->legacy_parent_id,
                    'access_child_id' => (int) $pair->legacy_child_id,
                    'del_status' => 'Live',
                ]);
            }
        }
    }

    private function authorizeReservationAccess(ZoloUser $actor): void
    {
        abort_unless(
            $this->policy->accessModule($actor, 368, 'all_setting_reservation_order')
            || $this->policy->accessModule($actor, 73, 'pos_1'),
            403
        );
    }

    /**
     * @return array<int, int>
     */
    private function accessibleOutletIds(ZoloUser $actor, int $companyId): array
    {
        return DB::table('tenant_membership_outlets as tmo')
            ->join('tenant_memberships as tm', function ($join): void {
                $join->on('tm.id', '=', 'tmo.membership_id')
                    ->on('tm.company_id', '=', 'tmo.company_id');
            })
            ->where('tm.company_id', $companyId)
            ->where('tm.user_id', $actor->id)
            ->where('tm.state', 'active')
            ->whereNull('tm.revoked_at')
            ->pluck('tmo.outlet_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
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
