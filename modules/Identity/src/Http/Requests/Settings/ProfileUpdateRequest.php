<?php

namespace Modules\Identity\Http\Requests\Settings;

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Modules\Identity\Concerns\PasswordValidationRules;
use Modules\Identity\Concerns\ProfileValidationRules;

class ProfileUpdateRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (config('fortify.lowercase_usernames') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = $this->profileRules($this->user()->id);

        if ($this->changesEmail() && $this->user()->hasPassword()) {
            $rules['current_password'] = $this->currentPasswordRules();
        }

        return $rules;
    }

    /**
     * Ask users without a password to confirm it is them before the email changes.
     */
    protected function passedValidation(): void
    {
        if (! $this->changesEmail() || $this->user()->hasPassword()) {
            return;
        }

        $redirect = app(RequirePassword::class)->handle($this, fn (): null => null);

        if ($redirect !== null) {
            throw new HttpResponseException($redirect);
        }
    }

    /**
     * Whoever controls the email can reset the password, so changing it needs more than a session.
     *
     * Capitals do not count, like on the profile page, which asks for the password.
     */
    public function changesEmail(): bool
    {
        $email = $this->input('email');

        return ! is_string($email) || Str::lower($email) !== Str::lower($this->user()->email);
    }
}
