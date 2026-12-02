<?php

namespace App\Http\Requests;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Reports\ReportRegistry;
use Illuminate\Foundation\Http\FormRequest;

final class ReportRequest extends FormRequest
{
    public function authorize(ReportRegistry $registry): bool
    {
        $key = $this->route('reportKey');
        abort_unless(is_string($key) && isset(ReportRegistry::REPORTS[$key]), 404);
        $actor = $this->user();

        return $actor instanceof ZoloUser && $registry->allows($actor, $key);
    }

    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', ...($this->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'export' => ['nullable', 'in:json,csv,xlsx,pdf'],
            'paper' => ['nullable', 'in:a4,letter,56mm,58mm,80mm,112mm'],
            'rtl' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $format = $this->query('export');
        if (is_string($format)) {
            $this->merge(['export' => strtolower($format)]);
        }
    }
}
