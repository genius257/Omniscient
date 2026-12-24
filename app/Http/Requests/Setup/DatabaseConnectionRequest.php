<?php

namespace App\Http\Requests\Setup;

use App\Services\Database\DatabaseConfigurator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DatabaseConnectionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'driver' => ['required', Rule::in(DatabaseConfigurator::DRIVERS)],
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array{driver: string, host: string, port: int, database: string, username: string, password: string}
     */
    public function connection(): array
    {
        return [
            'driver' => $this->string('driver')->toString(),
            'host' => $this->string('host')->trim()->toString(),
            'port' => $this->integer('port'),
            'database' => $this->string('database')->trim()->toString(),
            'username' => $this->string('username')->trim()->toString(),
            'password' => $this->string('password')->toString(),
        ];
    }
}
