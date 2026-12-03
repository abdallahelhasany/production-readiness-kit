<?php

namespace Elhasany\ReadinessKit\Http;

use Illuminate\Foundation\Http\FormRequest;

final class HealthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['deep' => ['sometimes', 'boolean']];
    }
}
