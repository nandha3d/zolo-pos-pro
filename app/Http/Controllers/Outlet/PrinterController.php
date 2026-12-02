<?php

namespace App\Http\Controllers\Outlet;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Outlet\Models\Printer;
use App\Domain\Outlet\Services\WorkspaceSetupService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PrinterController extends Controller
{
    public function __construct(
        private readonly TenantResourcePolicy $policy,
        private readonly TenantContext $tenantContext,
        private readonly RbacService $rbac,
        private readonly WorkspaceSetupService $workspaceSetup,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 35, 'view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = Printer::query()->live();
        if ($this->tenantContext->outletId() !== null) {
            $query->where('outlet_id', $this->tenantContext->outletId());
        }

        return response()->json(['data' => $query->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        if (! $this->policy->accessModule($actor, 35, 'add')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'type' => ['required', 'string', 'max:100'],
            'characters_per_line' => ['required', 'integer', 'min:20', 'max:80'],
            'printer_ip_address' => ['nullable', 'ip'],
            'printer_port' => ['nullable', 'string', 'max:20'],
            'path' => ['nullable', 'string', 'max:300'],
            'outlet_id' => ['required', 'integer'],
            'printing_choice' => ['required', 'string', 'max:100'],
            'print_format' => ['required', 'in:58mm,80mm,A4'],
        ]);

        if (! $this->rbac->canAccessOutlet($actor, (int) $validated['outlet_id'])) {
            return response()->json(['message' => 'Outlet access denied.'], 403);
        }

        $this->workspaceSetup->validatePrinterNetworkTarget(
            trim((string) ($validated['printer_ip_address'] ?? '')),
            trim((string) ($validated['path'] ?? ''))
        );

        $printer = Printer::query()->create(array_merge($validated, [
            'company_id' => (int) $this->tenantContext->companyId(),
            'del_status' => 'Live',
        ]));

        return response()->json(['data' => $printer], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var ZoloUser $actor */
        $actor = $request->user();
        /** @var Printer|null $printer */
        $printer = Printer::query()->live()->find($id);
        if ($printer === null) {
            return response()->json(['message' => 'Printer not found.'], 404);
        }

        if (! $this->policy->accessModule($actor, 35, 'delete', $printer)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $printer->del_status = 'Deleted';
        $printer->save();

        return response()->json(['message' => 'Printer deleted.']);
    }
}
