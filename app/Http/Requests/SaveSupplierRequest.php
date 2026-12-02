<?php

namespace App\Http\Requests;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Policies\TenantResourcePolicy;
use Illuminate\Foundation\Http\FormRequest;

final class SaveSupplierRequest extends FormRequest
{
    public function authorize(TenantResourcePolicy $policy): bool
    {
        $actor = $this->user();

        return $actor instanceof ZoloUser
            && $policy->accessModule($actor, 244, $this->route('supplier') === null ? 'add' : 'update');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'contact_person' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
