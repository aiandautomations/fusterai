<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $actorLevel = User::ROLE_HIERARCHY[$this->user()->role] ?? 0;

        // An actor can only invite users with a role up to (and including) their own level.
        $allowedRoles = collect(User::ROLE_HIERARCHY)
            ->filter(fn (int $level) => $level <= $actorLevel)
            ->keys()
            ->all();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role' => ['required', Rule::in($allowedRoles)],
        ];
    }
}
