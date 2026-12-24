<?php

namespace App\Http\Requests;

use App\Enums\RegistrationMode;
use App\Services\Tmdb\TmdbKeyVerifier;
use App\Support\Settings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Install-wide preferences, edited in the last setup step and on the admin settings page.
 */
class PreferencesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'timezone' => ['required', 'string', 'timezone:all'],
            'guest_browsing' => ['required', 'boolean'],
            'registration_mode' => ['required', Rule::enum(RegistrationMode::class)],
            'tmdb_api_key' => ['nullable', 'string', 'max:500'],
            'clear_tmdb_api_key' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(TmdbKeyVerifier $verifier): array
    {
        return [
            function (Validator $validator) use ($verifier): void {
                $key = $this->string('tmdb_api_key')->trim()->toString();

                if ($validator->errors()->isNotEmpty() || $key === '' || $this->boolean('clear_tmdb_api_key')) {
                    return;
                }

                $error = $verifier->verify($key);

                if ($error !== null) {
                    $validator->errors()->add('tmdb_api_key', $error);
                }
            },
        ];
    }

    public function persist(Settings $settings): void
    {
        $settings->setTimezone($this->string('timezone')->toString());
        $settings->setGuestBrowsing($this->boolean('guest_browsing'));
        $settings->setRegistrationMode($this->enum('registration_mode', RegistrationMode::class) ?? RegistrationMode::Invite);

        $key = $this->string('tmdb_api_key')->trim()->toString();

        if ($this->boolean('clear_tmdb_api_key')) {
            $settings->setTmdbApiKey(null);
        } elseif ($key !== '') {
            $settings->setTmdbApiKey($key);
        }
    }

    /**
     * Props for the preferences form. The TMDB key itself is never sent to the browser.
     *
     * @return array{timezone: string, timezones: list<string>, guestBrowsing: bool, registrationMode: string, registrationModes: list<string>, hasTmdbApiKey: bool}
     */
    public static function formProps(Settings $settings): array
    {
        return [
            'timezone' => $settings->timezone(),
            'timezones' => timezone_identifiers_list(),
            'guestBrowsing' => $settings->guestBrowsing(),
            'registrationMode' => $settings->registrationMode()->value,
            'registrationModes' => array_map(fn (RegistrationMode $mode): string => $mode->value, RegistrationMode::cases()),
            'hasTmdbApiKey' => $settings->tmdbApiKey() !== null,
        ];
    }
}
