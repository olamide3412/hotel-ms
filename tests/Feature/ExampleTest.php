<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the home route redirects guest to login', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('login'));
});
