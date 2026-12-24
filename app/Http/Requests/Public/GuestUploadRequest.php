<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class GuestUploadRequest extends FormRequest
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
            'photo' => ['required', 'file', 'max:15360'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'template_id' => ['nullable', 'integer'],
            'caption' => ['nullable', 'string', 'max:280'],
        ];
    }
}
