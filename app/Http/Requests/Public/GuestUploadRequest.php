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
            'crop_mode' => ['nullable', 'in:cover,contain'],
            'crop_zoom' => ['nullable', 'numeric', 'min:1', 'max:3'],
            'crop_offset_x' => ['nullable', 'numeric', 'min:-1', 'max:1'],
            'crop_offset_y' => ['nullable', 'numeric', 'min:-1', 'max:1'],
            'crop_rotate' => ['nullable', 'numeric', 'min:-180', 'max:180'],
            'crop_filter' => ['nullable', 'in:none,warm,bw,vintage,bright'],
        ];
    }
}
