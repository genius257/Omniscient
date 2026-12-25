<?php

use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('turns sync off without touching the minimum role', function () {
    $admin = User::factory()->admin()->create();
    $library = Library::factory()->create(['sync_enabled' => true, 'minimum_role' => MinimumRole::User]);

    $response = $this->actingAs($admin)
        ->from(route('admin.servers.index'))
        ->patch(route('admin.libraries.update', $library), ['sync_enabled' => false]);

    $response->assertRedirectToRoute('admin.servers.index')->assertSessionHas('status', 'library-updated');
    $library->refresh();
    expect($library->sync_enabled)->toBeFalse()
        ->and($library->minimum_role)->toBe(MinimumRole::User);
});

test('changes the minimum role without touching sync', function () {
    $admin = User::factory()->admin()->create();
    $library = Library::factory()->create(['sync_enabled' => false, 'minimum_role' => MinimumRole::Guest]);

    $response = $this->actingAs($admin)
        ->from(route('admin.servers.index'))
        ->patch(route('admin.libraries.update', $library), ['minimum_role' => 'admin']);

    $response->assertSessionHas('status', 'library-updated');
    $library->refresh();
    expect($library->minimum_role)->toBe(MinimumRole::Admin)
        ->and($library->sync_enabled)->toBeFalse();
});

test('needs at least one setting', function () {
    $admin = User::factory()->admin()->create();
    $library = Library::factory()->create();

    $response = $this->actingAs($admin)
        ->from(route('admin.servers.index'))
        ->patch(route('admin.libraries.update', $library), []);

    $response->assertSessionHasErrors([
        'sync_enabled' => 'Choose a setting to change.',
        'minimum_role' => 'Choose a setting to change.',
    ]);
});

test('rejects an unknown minimum role', function () {
    $admin = User::factory()->admin()->create();
    $library = Library::factory()->create(['minimum_role' => MinimumRole::Guest]);

    $response = $this->actingAs($admin)
        ->from(route('admin.servers.index'))
        ->patch(route('admin.libraries.update', $library), ['minimum_role' => 'owner']);

    $response->assertSessionHasErrors('minimum_role');
    expect($library->fresh()?->minimum_role)->toBe(MinimumRole::Guest);
});
