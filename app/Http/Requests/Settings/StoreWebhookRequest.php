<?php

namespace App\Http\Requests\Settings;

use App\Domains\Webhook\Models\Webhook;
use App\Support\SsrfGuard;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Webhook::class);
    }

    public function rules(): array
    {
        return [
            'url' => ['bail', 'required', 'string', 'max:2048', 'url:http,https', function (string $attribute, mixed $value, Closure $fail) {
                // An unchanged URL on update is not looked up again, so a webhook whose host has
                // stopped resolving can still be disabled. Delivery re-checks it before every send.
                if ($this->route('webhook')?->url === $value) {
                    return;
                }

                try {
                    SsrfGuard::validate($value);
                } catch (\InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'distinct', Rule::in(array_keys(Webhook::EVENTS))],
            'active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $count = Webhook::where('workspace_id', $this->user()->workspace_id)->count();

                if ($count >= Webhook::MAX_PER_WORKSPACE) {
                    $validator->errors()->add('url', 'A workspace can have at most '.Webhook::MAX_PER_WORKSPACE.' webhooks.');
                }
            },
        ];
    }
}
