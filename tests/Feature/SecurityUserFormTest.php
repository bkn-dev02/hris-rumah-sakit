<?php

use Illuminate\Support\ViewErrorBag;

test('security user form renders for creation without an existing user', function () {
    $html = view('security::users._form', [
        'roles' => collect(),
        'errors' => new ViewErrorBag(),
    ])->render();

    expect($html)
        ->toContain('name="date_of_birth"')
        ->toContain('name="password"');
});
