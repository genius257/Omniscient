<?php

use App\Enums\RegistrationMode;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

test('settings page shows the current settings without the TMDB key', function () {
    $settings = app(Settings::class);
    $settings->setTimezone('Europe/Copenhagen');
    $settings->setGuestBrowsing(true);
    $settings->setRegistrationMode(RegistrationMode::Closed);
    $settings->setTmdbApiKey('stored0tmdb0key0value');
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get(route('admin.settings.edit'));

    $response->assertOk()
        ->assertDontSee('stored0tmdb0key0value', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/settings')
            ->where('timezone', 'Europe/Copenhagen')
            ->where('guestBrowsing', true)
            ->where('registrationMode', 'closed')
            ->where('hasTmdbApiKey', true),
        );
});

test('saving settings updates them', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->from(route('admin.settings.edit'))
        ->put(route('admin.settings.update'), [
            'timezone' => 'America/New_York',
            'guest_browsing' => true,
            'registration_mode' => 'open',
        ]);

    $response->assertRedirectToRoute('admin.settings.edit')->assertSessionHas('status', 'settings-saved');
    $settings = app(Settings::class);
    expect($settings->timezone())->toBe('America/New_York');
    expect($settings->guestBrowsing())->toBeTrue();
    expect($settings->registrationMode())->toBe(RegistrationMode::Open);
});

test('saving a TMDB key that TMDB accepts stores it encrypted', function () {
    Http::fake(['api.themoviedb.org/3/configuration*' => Http::response(['images' => []])]);
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->put(route('admin.settings.update'), [
        'timezone' => 'UTC',
        'guest_browsing' => false,
        'registration_mode' => 'invite',
        'tmdb_api_key' => ' valid0tmdb0key ',
    ]);

    $response->assertSessionHasNoErrors();
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.themoviedb.org/3/configuration?api_key=valid0tmdb0key');
    expect(app(Settings::class)->tmdbApiKey())->toBe('valid0tmdb0key');
    expect(Setting::query()->findOrFail('tmdb_api_key')->value)->not->toContain('valid0tmdb0key');
});

test('a TMDB key that cannot be verified is not saved', function (Closure $tmdb, string $message) {
    Http::fake(['api.themoviedb.org/3/configuration*' => $tmdb]);
    app(Settings::class)->setTmdbApiKey('previous0key');
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->put(route('admin.settings.update'), [
        'timezone' => 'Europe/Copenhagen',
        'guest_browsing' => true,
        'registration_mode' => 'open',
        'tmdb_api_key' => 'new0key',
    ]);

    $response->assertSessionHasErrors(['tmdb_api_key' => $message]);
    $settings = app(Settings::class);
    expect($settings->tmdbApiKey())->toBe('previous0key');
    expect($settings->timezone())->toBe('UTC');
    expect($settings->registrationMode())->toBe(RegistrationMode::Invite);
})->with([
    'rejected by TMDB' => [
        fn () => fn () => Http::response(['status_code' => 7, 'status_message' => 'Invalid API key'], 401),
        'TMDB did not accept this API key.',
    ],
    'TMDB unreachable' => [
        fn () => fn () => Http::failedConnection(),
        'TMDB could not be reached. Check the network connection and try again.',
    ],
]);

test('saving without a new TMDB key keeps the stored key', function () {
    app(Settings::class)->setTmdbApiKey('stored0key');
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->put(route('admin.settings.update'), [
        'timezone' => 'UTC',
        'guest_browsing' => false,
        'registration_mode' => 'invite',
        'tmdb_api_key' => '',
    ]);

    $response->assertSessionHasNoErrors();
    Http::assertNothingSent();
    expect(app(Settings::class)->tmdbApiKey())->toBe('stored0key');
});

test('clearing the TMDB key removes it without contacting TMDB', function () {
    app(Settings::class)->setTmdbApiKey('stored0key');
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->put(route('admin.settings.update'), [
        'timezone' => 'UTC',
        'guest_browsing' => false,
        'registration_mode' => 'invite',
        'tmdb_api_key' => 'ignored0key',
        'clear_tmdb_api_key' => true,
    ]);

    $response->assertSessionHasNoErrors();
    Http::assertNothingSent();
    expect(app(Settings::class)->tmdbApiKey())->toBeNull();
});
