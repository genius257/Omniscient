<?php

namespace App\Console\Commands;

use App\Services\Catalog\Demo\DemoCatalog;
use Illuminate\Console\Command;

/**
 * Fills the database with a fictional catalog so pages can be built, screenshotted and measured without a
 * Plex server. Local and testing environments only, unless forced.
 */
class DemoCatalogCommand extends Command
{
    protected $signature = 'omniscient:demo-catalog
        {--movies=300 : Movies across both demo servers (about 10% are on both)}
        {--shows=24 : TV shows (1-6 seasons of 6-12 episodes)}
        {--artists=40 : Music artists (1-5 albums of 8-14 tracks)}
        {--fresh : Delete the demo servers and everything indexed from them first}
        {--force : Run outside the local and testing environments}';

    protected $description = 'Fill the database with a fictional demo catalog (never contacts a server)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->laravel->environment(['local', 'testing'])) {
            $this->components->error('The demo catalog is for local development. Use --force to add it anyway.');

            return self::FAILURE;
        }

        $sizes = [];

        foreach (['movies', 'shows', 'artists'] as $option) {
            $value = filter_var($this->option($option), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

            if ($value === false) {
                $this->components->error("--{$option} must be a whole number.");

                return self::FAILURE;
            }

            $sizes[$option] = $value;
        }

        if (DemoCatalog::exists()) {
            if (! $this->option('fresh')) {
                $this->components->error('A demo catalog exists already. Use --fresh to replace it.');

                return self::FAILURE;
            }

            $this->components->task('Deleting the old demo catalog', fn () => DemoCatalog::delete());
        }

        $started = microtime(true);
        $counts = (new DemoCatalog)->build($sizes['movies'], $sizes['shows'], $sizes['artists'], fn (string $message) => $this->components->info($message));

        $this->components->twoColumnDetail('Items', number_format($counts['media_items']));
        $this->components->twoColumnDetail('Versions', number_format($counts['media_versions']));
        $this->components->twoColumnDetail('Streams', number_format($counts['media_streams']));
        $this->components->twoColumnDetail('Time', round(microtime(true) - $started, 1).' s');
        $this->components->info('Demo catalog ready on "Demo Server" and "Attic Server".');

        return self::SUCCESS;
    }
}
