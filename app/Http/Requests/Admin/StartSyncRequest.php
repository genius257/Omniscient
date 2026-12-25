<?php

namespace App\Http\Requests\Admin;

use App\Enums\SyncKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * "Sync now" for one library or all of them; `full` asks for a full sync instead of an incremental one.
 */
class StartSyncRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'full' => ['sometimes', 'boolean'],
        ];
    }

    public function kind(): SyncKind
    {
        return $this->boolean('full') ? SyncKind::Full : SyncKind::Incremental;
    }
}
