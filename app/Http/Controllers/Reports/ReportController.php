<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Exports\Services\DocumentExportService;
use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Reports\Services\ReportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly DocumentExportService $exports,
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
    ) {}

    public function show(Request $request, string $reportKey): mixed
    {
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        if (! $this->rbac->canAccessOutlet($user, $outletId)) {
            return response()->json(['message' => 'Outlet access denied.'], 403);
        }

        if (! $this->rbac->hasPermission($user, 'Report', 'view') && ! $user->isAdmin()) {
            return response()->json(['message' => 'Report permission denied.'], 403);
        }

        $result = $this->reports->generate($reportKey, $companyId, $outletId, $request->query());

        $format = strtolower((string) $request->query('export', 'json'));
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
            $paper = (string) $request->query('paper', 'a4');
            $rtl = (bool) $request->boolean('rtl', false);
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
