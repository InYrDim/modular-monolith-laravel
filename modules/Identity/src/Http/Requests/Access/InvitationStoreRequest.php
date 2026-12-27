<?php

namespace Modules\Identity\Http\Requests\Access;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Identity\Models\Membership;
use Modules\Identity\Support\Access;
use Modules\Identity\Support\TenantContext;

class InvitationStoreRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The answer never tells whether an address has an account. It only refuses
     * members, whom the sender can see in the list anyway. Members who have not
     * verified their email may not own the address, so its owner can be invited.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(Access $access, TenantContext $tenants): array
    {
        return [
            'email' => [
                'bail', 'required', 'string', 'email', 'max:255',
                function (string $attribute, string $value, Closure $fail) use ($tenants): void {
                    $isMember = Membership::query()
                        ->where('tenant_id', $tenants->id())
                        ->whereHas('user', fn (Builder $query) => $query
                            ->where('email', Str::lower($value))
                            ->whereNotNull('email_verified_at'))
                        ->exists();

                    if ($isMember) {
                        $fail(__('This person already has access. Change their role in the list instead.'));
                    }
                },
            ],
            'role' => ['required', 'string', Rule::in($access->assignableRoles($this->user()))],
        ];
    }
}
