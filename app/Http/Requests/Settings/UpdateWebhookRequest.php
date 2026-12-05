<?php

namespace App\Http\Requests\Settings;

class UpdateWebhookRequest extends StoreWebhookRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('webhook'));
    }

    public function after(): array
    {
        return [];
    }
}
