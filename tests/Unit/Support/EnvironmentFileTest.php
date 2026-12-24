<?php

use App\Support\EnvironmentFile;

beforeEach(function () {
    $this->path = (string) tempnam(sys_get_temp_dir(), 'omniscient-env-');
});

afterEach(function () {
    if (is_file($this->path)) {
        unlink($this->path);
    }
});

test('updates an existing key in place and keeps every other line', function () {
    file_put_contents($this->path, "APP_NAME=Omniscient\n# Database\nDB_HOST=old.example.test\nDB_PORT=3306\n");

    (new EnvironmentFile($this->path))->set(['DB_HOST' => 'db.example.test']);

    expect(file_get_contents($this->path))->toBe("APP_NAME=Omniscient\n# Database\nDB_HOST=db.example.test\nDB_PORT=3306\n");
});

test('appends keys that are not in the file yet', function () {
    file_put_contents($this->path, 'APP_NAME=Omniscient');

    (new EnvironmentFile($this->path))->set(['DB_HOST' => 'db.example.test', 'DB_PORT' => '5432']);

    expect(file_get_contents($this->path))->toBe("APP_NAME=Omniscient\nDB_HOST=db.example.test\nDB_PORT=5432\n");
});

test('creates the file when it does not exist', function () {
    unlink($this->path);

    (new EnvironmentFile($this->path))->set(['DB_HOST' => 'db.example.test']);

    expect(file_get_contents($this->path))->toBe("DB_HOST=db.example.test\n");
});

test('quotes values so they read back unchanged', function (string $value, string $existingLine) {
    file_put_contents($this->path, "APP_NAME=Omniscient\n{$existingLine}DB_PORT=5432\n");
    $file = new EnvironmentFile($this->path);

    $file->set(['DB_PASSWORD' => $value]);

    expect($file->get('DB_PASSWORD'))->toBe($value);
    expect($file->get('APP_NAME'))->toBe('Omniscient');
    expect($file->get('DB_PORT'))->toBe('5432');
})->with([
    'plain' => 'secret',
    'empty' => '',
    'spaces' => 'correct horse battery staple',
    'leading and trailing spaces' => '  padded  ',
    'single quote' => "it's",
    'double quote' => 'say "hi"',
    'both quotes' => 'it\'s "quoted"',
    'dollar sign' => 'pa$$word',
    'variable syntax' => '${APP_NAME}',
    'regular expression replacement syntax' => '$1 and \\0',
    'backslashes' => 'C:\\path\\to',
    'single quote and backslash' => 'it\'s C:\\path',
    'hash' => 'pass#word',
    'equals sign' => 'a=b',
])->with([
    'replacing a key' => "DB_PASSWORD=old\n",
    'adding a key' => '',
]);

test('refuses a value that would not read back unchanged and leaves the file as it was', function () {
    file_put_contents($this->path, "APP_NAME=Omniscient\nDB_PASSWORD=old\n");

    expect(fn () => (new EnvironmentFile($this->path))->set(['DB_PASSWORD' => "it's \${APP_NAME}"]))
        ->toThrow(RuntimeException::class, 'The value for DB_PASSWORD cannot be stored in the environment file.');
    expect(file_get_contents($this->path))->toBe("APP_NAME=Omniscient\nDB_PASSWORD=old\n");
});
