<?php

namespace Modules\Identity\Http\Requests\Tenants;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class TenantUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required_without:suspended', 'string', 'max:255'],
            'suspended' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
