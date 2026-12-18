<?php

/*
| Ray, dd() and dump() are for local debugging only. Ray is a dev dependency, so production installs (composer install
| --no-dev) do not have ray() at all: a call left in the code would fail there. These tests stop one reaching master.
| The pre-commit hook in .githooks runs the same check before a commit is made.
*/

arch('classes do not call debugging functions')
    ->expect(['ray', 'rd', 'dd', 'dump', 'var_dump'])
    ->not->toBeUsed();

test('routes, config, views, migrations and seeders do not call debugging functions', function () {
    $pattern = file_get_contents(base_path('.githooks/debug-call-pattern.txt'));
    $offending = [];

    foreach (['bootstrap', 'config', 'database', 'resources/views', 'routes'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/bootstrap/cache/')) {
                continue;
            }
            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match('/'.trim($pattern).'/', $line)) {
                    $offending[] = str_replace(base_path().'/', '', $file->getPathname()).':'.($number + 1);
                }
            }
        }
    }

    expect($offending)->toBe([]);
});

test('the debug call pattern finds the calls it should and ignores look-alikes', function (string $line, bool $isDebugCall) {
    $pattern = trim(file_get_contents(base_path('.githooks/debug-call-pattern.txt')));

    expect((bool) preg_match('/'.$pattern.'/', $line))->toBe($isDebugCall);
})->with([
    'ray()' => ['ray($user);', true],
    'ray() after an operator' => ['$x = ray()->pause();', true],
    'a method named ray' => ['$this->ray($user);', true],
    'Ray facade' => ['Ray::send($user);', true],
    'dd()' => ['    dd($request->all());', true],
    'dump()' => ['dump($shift);', true],
    'Blade @dd' => ['@dd($shifts)', true],
    'Blade @dump' => ['@dump($shifts)', true],
    'array()' => ['$values = array(1, 2);', false],
    'a collection\'s dump()' => ['$users->dump();', false],
    'a static dump method' => ['Schema::dump();', false],
    'a variable named $ray' => ['$ray = 1;', false],
    'a word ending in dd' => ['$this->add($item);', false],
]);
