<?php

namespace App\Http\Controllers\Identity;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UserController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly LegacyPasswordAdapter $passwords,
        private readonly RbacService $rbac,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 291, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $users = ZoloUser::query()
            ->forCompany((int) $this->tenantContext->companyId())
            ->live()
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $users]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 291, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:25'],
            'phone' => ['required', 'string', 'max:50'],
            'email_address' => ['required', 'email', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'designation' => ['required', 'string', 'max:100'],
            'will_login' => ['required', 'in:Yes,No'],
            'role_id' => ['nullable', 'integer'],
            'outlet_id' => ['required', 'integer'],
            'outlets' => ['nullable', 'string', 'max:100'],
            'login_pin' => ['nullable', 'string', 'min:4', 'max:12'],
        ]);

        if (! $this->rbac->canAccessOutlet($actor, (int) $validated['outlet_id'])) {
            return response()->json(['message' => 'Cross-outlet assignment denied.'], 403);
        }

        $companyId = (int) $this->tenantContext->companyId();
        $exists = ZoloUser::query()
            ->withoutGlobalScope('tenant_company')
            ->where('email_address', $validated['email_address'])
            ->where('del_status', 'Live')
            ->exists();
        if ($exists) {
            return response()->json(['message' => 'Email already exists.'], 422);
        }

        $user = ZoloUser::query()->create([
            'full_name' => $validated['full_name'],
            'phone' => $validated['phone'],
            'email_address' => $validated['email_address'],
            'password' => $this->passwords->hashPassword($validated['password']),
            'password_algo' => 'argon2id',
            'designation' => $validated['designation'],
            'will_login' => $validated['will_login'],
            'role' => 'User',
            'role_id' => $validated['role_id'] ?? null,
            'outlet_id' => (int) $validated['outlet_id'],
            'outlets' => $validated['outlets'] ?? (string) $validated['outlet_id'],
            'company_id' => $companyId,
            'active_status' => 'Active',
            'del_status' => 'Live',
            'login_pin_hash' => isset($validated['login_pin']) ? $this->passwords->hashPin($validated['login_pin']) : null,
            'created_id' => $actor->id,
        ]);

        return response()->json(['data' => $user], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var ZoloUser|null $target */
        $target = ZoloUser::query()->withoutGlobalScope('tenant_company')->live()->find($id);
        if ($target === null) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 291, 'update', $target)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'full_name' => ['sometimes', 'string', 'max:25'],
            'phone' => ['sometimes', 'string', 'max:50'],
            'designation' => ['sometimes', 'string', 'max:100'],
            'will_login' => ['sometimes', 'in:Yes,No'],
            'role_id' => ['nullable', 'integer'],
            'outlets' => ['nullable', 'string', 'max:100'],
        ]);

        $target->fill($validated);
        $target->save();

        return response()->json(['data' => $target]);
    }

    public function setActiveStatus(Request $request, int $id, string $status): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var ZoloUser|null $target */
        $target = ZoloUser::query()->withoutGlobalScope('tenant_company')->live()->find($id);
        if ($target === null) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        $action = $status === 'Active' ? 'activate' : 'deactivate';
        if (! $this->policy->accessModule($actor, 291, $action, $target)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $target->active_status = $status;
        $target->save();

        return response()->json(['data' => $target]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var ZoloUser|null $target */
        $target = ZoloUser::query()->withoutGlobalScope('tenant_company')->live()->find($id);
        if ($target === null) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 291, 'delete', $target)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $target->del_status = 'Deleted';
        $target->save();

        return response()->json(['message' => 'User deleted.']);
    }
}
