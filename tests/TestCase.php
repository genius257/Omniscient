<?php

namespace Tests;

use App\Support\EnvironmentFile;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Every test gets a temporary environment file, so no test can change the real .env file.
     * Tests with a database start from a finished first-run setup; setup tests call markSetupIncomplete().
     * Responses do not need a Vite build; assertInertia() still checks that page components exist.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->useTemporaryEnvironmentFile();

        if (isset(class_uses_recursive(static::class)[RefreshDatabase::class])) {
            $this->app->make(Settings::class)->markSetupComplete();
        }
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Start from a fresh install whose first-run setup is not finished.
     */
    protected function markSetupIncomplete(): void
    {
        $this->app->make(Settings::class)->forget('setup_completed_at');
    }

    /**
     * Bind EnvironmentFile to a temporary file with the given contents and return its path.
     */
    protected function useTemporaryEnvironmentFile(string $contents = ''): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'omniscient-env-');
        file_put_contents($path, $contents);

        $this->app->instance(EnvironmentFile::class, new EnvironmentFile($path));

        $this->beforeApplicationDestroyed(function () use ($path): void {
            if (is_file($path)) {
                unlink($path);
            }
        });

        return $path;
    }
}
