<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\DatabaseConnectionRequest;
use App\Models\User;
use App\Services\Database\DatabaseConfigurator;
use App\Services\Database\DatabaseConnectionFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setup step 1: keep the current database (SQLite by default) or switch to another server.
 */
class DatabaseController extends Controller
{
    public function __construct(private readonly DatabaseConfigurator $configurator) {}

    public function edit(Request $request): Response|RedirectResponse
    {
        if (User::adminExists()) {
            return to_route('setup.preferences');
        }

        return Inertia::render('setup/database', [
            'current' => $this->configurator->current(),
            'drivers' => DatabaseConfigurator::DRIVERS,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function test(DatabaseConnectionRequest $request): RedirectResponse
    {
        abort_if(User::adminExists(), 403);

        $this->attempt(fn () => $this->configurator->test($request->connection()));

        return back()->with('status', 'connection-ok');
    }

    public function update(DatabaseConnectionRequest $request): RedirectResponse
    {
        abort_if(User::adminExists() || $this->configurator->managedByEnvironment(), 403);

        $this->attempt(fn () => $this->configurator->apply($request->connection()));

        return to_route('setup.admin');
    }

    /**
     * @param  callable(): void  $action
     */
    private function attempt(callable $action): void
    {
        try {
            $action();
        } catch (DatabaseConnectionFailed $exception) {
            throw ValidationException::withMessages([
                'connection' => __('Could not use this database: :message', ['message' => $exception->getMessage()]),
            ]);
        }
    }
}
