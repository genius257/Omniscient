<?php

namespace App\Http\Requests\Admin;

use App\Support\Settings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How often incremental syncs run and when the nightly full sync starts (install time zone).
 */
class UpdateSyncScheduleRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'interval_minutes' => ['required', 'integer', Rule::in(Settings::SYNC_INTERVALS)],
            'full_sync_time' => ['required', 'string', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'interval_minutes.*' => __('Choose one of the listed intervals.'),
            'full_sync_time.*' => __('Enter a time as HH:MM, for example 03:00.'),
        ];
    }
}
