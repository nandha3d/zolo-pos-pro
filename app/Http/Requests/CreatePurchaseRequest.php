<?php

namespace App\Http\Requests;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use Illuminate\Foundation\Http\FormRequest;

final class CreatePurchaseRequest extends FormRequest
{
    public function authorize(TenantResourcePolicy $policy): bool
    {
        $actor = $this->user();

        return $actor instanceof ZoloUser && $policy->accessModule($actor, 106, 'add');
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'min:1'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'paid' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'other' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'note' => ['nullable', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1', 'max:250'],
            'items.*' => ['required', 'array:ingredient_id,unit_price,quantity_amount'],
            'items.*.ingredient_id' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,6', 'min:0'],
            'items.*.quantity_amount' => ['required', 'numeric', 'decimal:0,6', 'min:0.001'],
        ] + ($this->is('api/*') ? [] : [
            'client_operation_id' => ['required', 'uuid'],
            'payment_id' => ['nullable', 'integer', 'min:1'],
        ]);
    }
}
