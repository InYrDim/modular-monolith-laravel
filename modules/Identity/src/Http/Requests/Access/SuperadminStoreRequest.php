<?php

namespace Modules\Identity\Http\Requests\Access;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Modules\Identity\Models\User;

class SuperadminStoreRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => [
                'bail', 'required', 'string', 'email', 'max:255',
                function (string $attribute, string $value, Closure $fail): void {
                    if (User::query()->where('email', Str::lower($value))->where('is_superadmin', true)->exists()) {
                        $fail(__('This person is already a superadmin.'));
                    }
                },
            ],
        ];
    }
}
