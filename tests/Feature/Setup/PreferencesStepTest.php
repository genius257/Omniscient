<?php

use App\Enums\RegistrationMode;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->markSetupIncomplete();
});

test('preferences step redirects guests to the login page', function () {
    User::factory()->admin()->create();

    $response = $this->get(route('setup.preferences'));

    $response->assertRedirect(route('login'));
});

test('preferences step returns 403 for users who are not admins', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('setup.preferences'));

    $response->assertForbidden();
});

test('preferences step shows the defaults of a new install', function (string $defaultTimezone, string $expectedTimezone) {
    config(['omniscient.default_timezone' => $defaultTimezone]);
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get(route('setup.preferences'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('setup/preferences')
        ->where('timezone', $expectedTimezone)
        ->where('guestBrowsing', false)
        ->where('registrationMode', 'invite')
        ->where('registrationModes', ['open', 'invite', 'closed'])
        ->where('hasTmdbApiKey', false),
    );
})->with([
    'time zone from TZ' => ['Europe/Copenhagen', 'Europe/Copenhagen'],
    'unknown TZ falls back to UTC' => ['Mars/Olympus_Mons', 'UTC'],
]);

test('saving preferences finishes setup', function () {
    Http::preventStrayRequests();
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->put(route('setup.preferences.update'), [
        'timezone' => 'Europe/Copenhagen',
        'guest_browsing' => true,
        'registration_mode' => 'open',
        'tmdb_api_key' => '',
    ]);

    $response->assertRedirectToRoute('home');
    $settings = app(Settings::class);
    expect($settings->setupCompleted())->toBeTrue();
    expect($settings->timezone())->toBe('Europe/Copenhagen');
    expect($settings->guestBrowsing())->toBeTrue();
    expect($settings->registrationMode())->toBe(RegistrationMode::Open);
    expect($settings->tmdbApiKey())->toBeNull();
    $this->get(route('setup.show'))->assertNotFound();
});

test('preferences are validated before setup finishes', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->put(route('setup.preferences.update'), [
        'timezone' => 'Mars/Olympus_Mons',
        'guest_browsing' => 'sometimes',
        'registration_mode' => 'everyone',
    ]);

    $response->assertSessionHasErrors(['timezone', 'guest_browsing', 'registration_mode']);
    expect(app(Settings::class)->setupCompleted())->toBeFalse();
});

test('a TMDB key that TMDB rejects keeps setup unfinished', function () {
    Http::preventStrayRequests();
    Http::fake(['api.themoviedb.org/3/configuration*' => Http::response(['status_code' => 7], 401)]);
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->put(route('setup.preferences.update'), [
        'timezone' => 'UTC',
        'guest_browsing' => false,
        'registration_mode' => 'invite',
        'tmdb_api_key' => 'rejected-key',
    ]);

    $response->assertSessionHasErrors(['tmdb_api_key' => 'TMDB did not accept this API key.']);
    expect(app(Settings::class)->setupCompleted())->toBeFalse();
    expect(app(Settings::class)->tmdbApiKey())->toBeNull();
});
