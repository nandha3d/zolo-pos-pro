<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Finance\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Handles bulk Excel/CSV import and export using PhpSpreadsheet with strict
 * MIME verification, row/size caps, and spreadsheet formula-injection neutralization.
 */
final class ExcelImportService
{
    /** @var array<int, string> */
    private const array ALLOWED_MIMES = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'text/csv',
        'text/plain',
        'application/csv',
        'application/zip',
    ];

    /**
     * @return array{imported: int, errors: array<int, string>}
     */
    public function importIngredients(UploadedFile $file, int $companyId, int $userId): array
    {
        $rows = $this->readValidatedRows($file);

        return DB::transaction(function () use ($rows, $companyId, $userId): array {
            $imported = 0;
            $errors = [];

            foreach ($rows as $idx => $row) {
                if ($idx === 0) {
                    continue;
                }
                $name = trim((string) ($row[0] ?? ''));
                $code = trim((string) ($row[1] ?? ''));
                $price = $row[2] ?? 0;
                if ($name === '') {
                    $errors[] = "Row {$idx}: missing ingredient name.";

                    continue;
                }
                if (! is_numeric($price)) {
                    $errors[] = "Row {$idx}: invalid purchase price.";

                    continue;
                }

                DB::table('tbl_ingredients')->insert([
                    'code' => $code !== '' ? $code : 'ING-IMP-'.$idx,
                    'name' => substr($name, 0, 50),
                    'purchase_price' => (float) $price,
                    'alert_quantity' => is_numeric($row[3] ?? null) ? (float) $row[3] : 5.0,
                    'unit_id' => 3,
                    'purchase_unit_id' => 3,
                    'conversion_rate' => 1.0,
                    'consumption_unit_cost' => (float) $price,
                    'user_id' => $userId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
                $imported++;
            }

            return ['imported' => $imported, 'errors' => $errors];
        });
    }

    /**
     * Imports Food Menu items from CSV/XLSX (Code, Name, Sale Price, Category Name) scoped to company.
     *
     * @return array{imported: int, errors: array<int, string>}
     */
    public function importFoodMenus(UploadedFile $file, int $companyId, int $userId): array
    {
        $rows = $this->readValidatedRows($file);

        return DB::transaction(function () use ($rows, $companyId, $userId): array {
            $defaultCatId = (int) (DB::table('tbl_food_menu_categories')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->orderBy('id')
                ->value('id') ?? 0);

            if ($defaultCatId <= 0) {
                $defaultCatId = (int) DB::table('tbl_food_menu_categories')->insertGetId([
                    'category_name' => 'General',
                    'description' => 'Imported category',
                    'order_by' => 0,
                    'user_id' => $userId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
            }

            $categoriesByName = DB::table('tbl_food_menu_categories')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->pluck('id', 'category_name')
                ->all();

            $imported = 0;
            $errors = [];

            foreach ($rows as $idx => $row) {
                if ($idx === 0) {
                    continue;
                }
                $code = trim((string) ($row[0] ?? ''));
                $name = trim((string) ($row[1] ?? ''));
                $priceRaw = $row[2] ?? '0';
                $categoryName = trim((string) ($row[3] ?? ''));

                if ($name === '') {
                    $errors[] = "Row {$idx}: missing menu name.";

                    continue;
                }
                if (! is_numeric($priceRaw) || (float) $priceRaw < 0) {
                    $errors[] = "Row {$idx}: invalid price.";

                    continue;
                }

                $price = Money::normalize((string) $priceRaw, 2);
                $catId = ($categoryName !== '' && isset($categoriesByName[$categoryName]))
                    ? (int) $categoriesByName[$categoryName]
                    : $defaultCatId;

                DB::table('tbl_food_menus')->insert([
                    'code' => $code !== '' ? substr($code, 0, 50) : 'MNU-IMP-'.$idx,
                    'name' => substr($name, 0, 250),
                    'category_id' => $catId,
                    'sale_price' => $price,
                    'sale_price_take_away' => $price,
                    'sale_price_delivery' => $price,
                    'product_type' => 1,
                    'veg_item' => 'Veg No',
                    'beverage_item' => 'Beverage No',
                    'user_id' => $userId,
                    'company_id' => $companyId,
                    'del_status' => 'Live',
                ]);
                $imported++;
            }

            return ['imported' => $imported, 'errors' => $errors];
        });
    }

    /**
     * Neutralizes CSV/Excel formula injection (=, +, -, @, tab, CR) on cell values.
     */
    public function escapeFormulaCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        if (in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function buildCsvString(array $headers, array $rows): string
    {
        $spreadsheet = $this->buildSpreadsheet($headers, $rows);
        $writer = new Csv($spreadsheet);
        ob_start();
        $writer->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function buildXlsxBinary(array $headers, array $rows): string
    {
        $spreadsheet = $this->buildSpreadsheet($headers, $rows);
        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function buildSpreadsheet(array $headers, array $rows): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($headers as $cIdx => $h) {
            $sheet->setCellValue([$cIdx + 1, 1], $this->escapeFormulaCell($h));
        }

        foreach ($rows as $rIdx => $row) {
            foreach (array_values($row) as $cIdx => $val) {
                $sheet->setCellValue([$cIdx + 1, $rIdx + 2], is_numeric($val) ? $val : $this->escapeFormulaCell($val));
            }
        }

        return $spreadsheet;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function readValidatedRows(UploadedFile $file): array
    {
        $maxBytes = (int) config('zolo.max_upload_bytes', 5 * 1024 * 1024);
        if ((int) $file->getSize() > $maxBytes) {
            throw ValidationException::withMessages(['file' => ['Uploaded spreadsheet exceeds maximum allowed size.']]);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'csv'], true)) {
            throw ValidationException::withMessages(['file' => ['Only .xlsx and .csv spreadsheets are permitted.']]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $realMime = (string) $finfo->file($file->getRealPath());
        if (! in_array($realMime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages(['file' => ["Rejected invalid file MIME type: {$realMime}"]]);
        }

        $spreadsheet = IOFactory::load($file->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray();
        $maxRows = (int) config('zolo.max_excel_import_rows', 5000);
        if (count($rows) > $maxRows) {
            throw ValidationException::withMessages(['file' => ["Spreadsheet exceeds maximum {$maxRows} rows."]]);
        }

        return $rows;
    }
}
