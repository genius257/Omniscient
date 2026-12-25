<?php

namespace App\Support;

use App\Enums\RegistrationMode;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * Typed access to Omniscient's runtime settings (the settings table).
 *
 * Values are loaded once per instance; writes go through this class so the cache stays current.
 */
class Settings
{
    /**
     * @var array<string, string|null>|null
     */
    private ?array $values = null;

    public function get(string $key): ?string
    {
        return $this->all()[$key] ?? null;
    }

    public function set(string $key, ?string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        $this->values = [...$this->all(), $key => $value];
    }

    public function forget(string $key): void
    {
        Setting::query()->whereKey($key)->delete();

        $values = $this->all();
        unset($values[$key]);
        $this->values = $values;
    }

    public function setupCompleted(): bool
    {
        return $this->get('setup_completed_at') !== null;
    }

    public function markSetupComplete(): void
    {
        $this->set('setup_completed_at', Date::now()->toIso8601String());
    }

    public function guestBrowsing(): bool
    {
        return $this->get('guest_browsing') === '1';
    }

    public function setGuestBrowsing(bool $enabled): void
    {
        $this->set('guest_browsing', $enabled ? '1' : '0');
    }

    public function registrationMode(): RegistrationMode
    {
        return RegistrationMode::tryFrom($this->get('registration_mode') ?? '') ?? RegistrationMode::Invite;
    }

    public function setRegistrationMode(RegistrationMode $mode): void
    {
        $this->set('registration_mode', $mode->value);
    }

    public function tmdbApiKey(): ?string
    {
        $encrypted = $this->get('tmdb_api_key');

        return $encrypted === null ? null : Crypt::decryptString($encrypted);
    }

    public function setTmdbApiKey(?string $key): void
    {
        $this->set('tmdb_api_key', $key === null || $key === '' ? null : Crypt::encryptString($key));
    }

    /**
     * The install's time zone, used for date-based rules such as "aired before today".
     */
    public function timezone(): string
    {
        $timezone = $this->get('timezone') ?? config()->string('omniscient.default_timezone', 'UTC');

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'UTC';
    }

    public function setTimezone(string $timezone): void
    {
        $this->set('timezone', $timezone);
    }

    /**
     * This install's stable Plex client identifier (the X-Plex-Client-Identifier header), created on first use.
     */
    public function plexClientIdentifier(): string
    {
        $identifier = $this->get('plex_client_identifier');

        if ($identifier === null) {
            $identifier = (string) Str::uuid();
            $this->set('plex_client_identifier', $identifier);
        }

        return $identifier;
    }

    /**
     * @return array<string, string|null>
     */
    private function all(): array
    {
        if ($this->values === null) {
            $this->values = [];

            foreach (Setting::query()->get(['key', 'value']) as $setting) {
                $this->values[$setting->key] = $setting->value;
            }
        }

        return $this->values;
    }
}
