<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the health check responds while first-run setup is unfinished', function () {
    $this->markSetupIncomplete();

    $response = $this->get('/up');

    $response->assertOk();
});
