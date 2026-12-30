<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class HeartbeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'hostname'               => ['nullable', 'string', 'max:255'],
            'app_version'            => ['nullable', 'string', 'max:50'],
            'applied_config_version' => ['nullable', 'integer', 'min:0'],
            'status'                 => ['nullable', 'string', 'max:50'],
            'pending_local_files'    => ['nullable', 'integer', 'min:0'],
            'awaiting_result_files'  => ['nullable', 'integer', 'min:0'],
            'available_disk_bytes'   => ['nullable', 'integer', 'min:0'],
            'folders_accessible'     => ['nullable', 'boolean'],
            'uptime_seconds'         => ['nullable', 'integer', 'min:0'],
            'recent_errors'          => ['nullable', 'array'],
        ];
    }
}
