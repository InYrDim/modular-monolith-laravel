<?php

namespace Modules\Identity\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Identity\Concerns\PasswordValidationRules;

class PasswordSetRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Only a user without a password may set one without typing the current one.
     */
    public function authorize(): bool
    {
        return ! $this->user()->hasPassword();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => $this->passwordRules(),
        ];
    }
}
