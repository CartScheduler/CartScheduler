<?php

use App\Providers\AppServiceProvider;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\URL;

/**
 * Reads a config file as it would be read with these environment values, then puts the values back.
 *
 * @param  array<string, string|null>  $environment
 * @return array<string, mixed>
 */
function configWith(string $file, array $environment): array
{
    $repository = Env::getRepository();
    $original = array_map(fn (string $name) => $repository->get($name), array_combine(array_keys($environment), array_keys($environment)));

    try {
        foreach ($environment as $name => $value) {
            $value === null ? $repository->clear($name) : $repository->set($name, $value);
        }

        return require config_path($file);
    } finally {
        foreach ($original as $name => $value) {
            $value === null ? $repository->clear($name) : $repository->set($name, $value);
        }
    }
}

test('FORCE_HTTPS turns on HTTPS links and the secure session cookie', function () {
    expect(configWith('app.php', ['FORCE_HTTPS' => 'true'])['is_https'])->toBeTrue()
        ->and(configWith('session.php', ['FORCE_HTTPS' => 'true', 'SESSION_SECURE_COOKIE' => null])['secure'])->toBeTrue();
});

test('without FORCE_HTTPS neither is forced', function () {
    expect(configWith('app.php', ['FORCE_HTTPS' => 'false'])['is_https'])->toBeFalse()
        ->and(configWith('session.php', ['FORCE_HTTPS' => 'false', 'SESSION_SECURE_COOKIE' => null])['secure'])->toBeFalse()
        ->and(configWith('app.php', ['FORCE_HTTPS' => null])['is_https'])->toBeFalse();
});

test('SESSION_SECURE_COOKIE overrides FORCE_HTTPS for the session cookie', function () {
    expect(configWith('session.php', ['FORCE_HTTPS' => 'true', 'SESSION_SECURE_COOKIE' => 'false'])['secure'])->toBeFalse();
});

test('links use https when HTTPS is forced', function () {
    config(['app.url' => 'http://cart.example.test', 'app.is_https' => true]);
    URL::useOrigin('http://cart.example.test');

    (new AppServiceProvider(app()))->boot();

    expect(url('/login'))->toBe('https://cart.example.test/login');
});
