<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('fails for an email address no account uses', function () {
    $this->artisan('omniscient:reset-password', ['email' => 'nobody@example.com'])
        ->expectsOutputToContain('No account uses that email address.')
        ->assertFailed();
});

test('sets the password typed twice', function () {
    $user = User::factory()->create(['email' => 'admin@example.com']);

    $this->artisan('omniscient:reset-password', ['email' => 'admin@example.com'])
        ->expectsQuestion('New password', 'new-password')
        ->expectsQuestion('Confirm the new password', 'new-password')
        ->expectsOutputToContain('The password for admin@example.com has been changed.')
        ->assertSuccessful();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('finds the account when the email address is typed in another case', function () {
    $user = User::factory()->create(['email' => 'admin@example.com']);

    $this->artisan('omniscient:reset-password', ['email' => 'Admin@Example.com'])
        ->expectsQuestion('New password', 'new-password')
        ->expectsQuestion('Confirm the new password', 'new-password')
        ->assertSuccessful();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('keeps the old password when the new one is rejected', function (string $password, string $confirmation, string $error) {
    $user = User::factory()->create(['email' => 'admin@example.com']);

    $this->artisan('omniscient:reset-password', ['email' => 'admin@example.com'])
        ->expectsQuestion('New password', $password)
        ->expectsQuestion('Confirm the new password', $confirmation)
        ->expectsOutputToContain($error)
        ->assertFailed();

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
})->with([
    'confirmation does not match' => ['new-password', 'other-password', 'The password field confirmation does not match.'],
    'too short' => ['short', 'short', 'The password field must be at least 8 characters.'],
]);

test('generates and prints a new password', function () {
    $user = User::factory()->create(['email' => 'admin@example.com']);

    $exitCode = Artisan::call('omniscient:reset-password', ['email' => 'admin@example.com', '--generate' => true]);

    expect($exitCode)->toBe(0);
    $printed = str(Artisan::output())->after('New password: ')->trim()->toString();
    expect($printed)->toHaveLength(20);
    expect(Hash::check($printed, $user->refresh()->password))->toBeTrue();
});
