<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class StartGuestSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'guest_name' => ['required', 'string', 'min:1', 'max:120'],
            'access_pin' => ['nullable', 'string', 'max:20'],
            'consent' => ['nullable', 'boolean'],
        ];
    }
}
