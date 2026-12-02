<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Billing\Services\EntitlementService;
use App\Domain\Exports\Services\DocumentExportService;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Reports\ReportRegistry;
use App\Domain\Reports\Services\ReportService;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use RuntimeException;

final class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly DocumentExportService $exports,
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
        private readonly ReportRegistry $registry,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): InertiaResponse|RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof ZoloUser, 403);
        $reports = $this->registry->visible($actor);
        abort_if($reports === [], 403);

        $key = $request->query('report_key');
        if ($key !== null) {
            abort_unless(is_string($key) && isset(ReportRegistry::REPORTS[$key]), 404);
            abort_unless(isset($reports[$key]), 403);

            return to_route('reports.show', ['reportKey' => $key] + $request->only('date', 'start_date', 'end_date'));
        }

        $options = [];
        foreach ($reports as $reportKey => $definition) {
            $options[] = [
                'key' => $reportKey,
                'label' => (string) $definition[0],
                'filterType' => (string) $definition[2],
            ];
        }

        return Inertia::render('Reports/Index', [
            'heading' => 'Report Explorer',
            'reportOptions' => $options,
        ]);
    }

    public function show(ReportRequest $request, string $reportKey): InertiaResponse|JsonResponse|Response
    {
        $filters = $request->validated();
        $companyId = $this->context->requireCompanyId();
        $format = $filters['export'] ?? 'json';
        $isExport = $format !== 'json';
        abort_if($request->routeIs('reports.export') && ! $isExport, 422, 'Select an export format.');

        if ($isExport) {
            try {
                $this->entitlements->assertFeatureEnabled($companyId, 'export_reporting', 'export_reporting');
            } catch (RuntimeException $exception) {
                abort(in_array($exception->getCode(), [402, 403, 404], true) ? $exception->getCode() : 403, $exception->getMessage());
            }
        }

        $result = $this->reports->generate($reportKey, $companyId, $this->context->requireOutletId(), $filters);
        if ($format === 'json' && ! $request->is('api/*')) {
            $page = LengthAwarePaginator::resolveCurrentPage();
            $rows = new LengthAwarePaginator(array_slice($result['rows'], ($page - 1) * 50, 50), count($result['rows']), 50, $page, [
                'path' => $request->url(),
            ]);
            $rows->appends($filters);

            return Inertia::render('Reports/Show', [
                'reportKey' => $reportKey,
                'report' => [
                    'title' => $result['title'],
                    'headers' => $result['headers'],
                    'summary' => $result['summary'],
                ],
                'filterType' => ReportRegistry::REPORTS[$reportKey][2],
                'filters' => $filters,
                'rows' => array_values($rows->items()),
                'links' => $rows->linkCollection()->all(),
                'canExport' => $this->entitlements->hasFeature($companyId, 'export_reporting'),
            ]);
        }
        if ($format === 'csv') {
            $csv = $this->exports->exportCsv($result['headers'], $result['rows']);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$reportKey}.csv\"",
            ]);
        }

        if ($format === 'xlsx') {
            $xlsx = $this->exports->exportXlsx($result['headers'], $result['rows']);

            return response($xlsx, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$reportKey}.xlsx\"",
            ]);
        }

        if ($format === 'pdf') {
            $paper = $filters['paper'] ?? 'a4';
            $rtl = $request->boolean('rtl', false);
            $pdf = $this->exports->exportTablePdf($result['title'], $result['headers'], $result['rows'], $paper, $rtl);

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "inline; filename=\"{$reportKey}.pdf\"",
            ]);
        }

        return response()->json(['data' => $result]);
    }

    public function invoicePdf(Request $request, int $saleId): Response|JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        if (! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->json(['message' => 'Outlet access denied.'], 403);
        }

        $sale = DB::table('tbl_sales')
            ->where('id', $saleId)
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId)
            ->where('del_status', 'Live')
            ->first();

        if ($sale === null) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        $items = DB::table('tbl_sales_details')
            ->where('sales_id', $saleId)
            ->where('del_status', 'Live')
            ->select('menu_name', 'qty', 'menu_unit_price', 'menu_price_with_discount')
            ->get();

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                $item->menu_name,
                $item->qty,
                number_format((float) $item->menu_unit_price, 2),
                number_format((float) $item->menu_price_with_discount * (float) $item->qty, 2),
            ];
        }

        $paper = (string) $request->query('paper', '80mm');
        $rtl = (bool) $request->boolean('rtl', false);
        $title = $rtl ? "فاتورة رقم #{$sale->sale_no}" : "Invoice #{$sale->sale_no}";
        $pdf = $this->exports->exportTablePdf($title, ['Item', 'Qty', 'Price', 'Total'], $rows, $paper, $rtl);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"invoice-{$sale->sale_no}.pdf\"",
        ]);
    }

    public function generateQr(Request $request): Response
    {
        $data = $request->validate([
            'payload' => ['required', 'string', 'max:2000'],
            'format' => ['nullable', 'in:svg,png'],
        ]);

        $format = strtolower((string) ($data['format'] ?? 'svg'));
        if ($format === 'png') {
            $png = $this->exports->renderQrPng($data['payload']);

            return response($png, 200, ['Content-Type' => 'image/png']);
        }

        $svg = $this->exports->renderQrSvg($data['payload']);

        return response($svg, 200, ['Content-Type' => 'image/svg+xml']);
    }
}
