<?php

namespace Modules\Identity\Http\Requests\Access;

use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Identity\Support\Access;

class MemberUpdateRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('membership'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(Access $access): array
    {
        return [
            'role' => ['required', 'string', Rule::in($access->assignableRoles($this->user()))],
        ];
    }
}
