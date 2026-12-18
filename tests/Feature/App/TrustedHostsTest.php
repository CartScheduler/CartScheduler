<?php

use Illuminate\Http\Request;

/**
 * Trusted hosts are not checked in local development or in tests, so these run as production.
 */
function asProduction(Closure $callback): void
{
    config(['app.url' => 'https://cart.example.test']);
    app()->detectEnvironment(fn () => 'production');

    try {
        $callback();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
        Request::setTrustedHosts([]);
    }
}

test('requests for another host are refused, so links cannot be built from it', function () {
    asProduction(fn () => $this->get('https://attacker.test/up')->assertBadRequest());
});

test('requests for the site and its subdomains are answered', function (string $url) {
    asProduction(fn () => $this->get($url)->assertOk());
})->with([
    'the site' => ['https://cart.example.test/up'],
    'a subdomain' => ['https://www.cart.example.test/up'],
]);

test('any host is answered in tests and local development', function () {
    $this->get('https://attacker.test/up')->assertOk();
});
