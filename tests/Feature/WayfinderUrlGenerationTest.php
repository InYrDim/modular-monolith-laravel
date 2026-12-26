<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

test('generated frontend routes do not contain the origin of the machine that built them', function () {
    $files = new Filesystem;
    $output = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wayfinder-'.Str::random(16);

    try {
        // Vite starts this command as its own process, and the provider recognizes it by its command line.
        (new Process(
            [PHP_BINARY, 'artisan', 'wayfinder:generate', '--with-form', '--path='.$output],
            base_path(),
            ['APP_URL' => 'http://build-host.test:8123'],
        ))->mustRun();

        $filesWithBuildOrigin = collect($files->allFiles($output))
            ->filter(fn (SplFileInfo $file): bool => str_contains($files->get($file->getPathname()), 'build-host.test'))
            ->map(fn (SplFileInfo $file): string => $file->getFilename());

        expect($files->get($output.'/routes/login/index.ts'))->toContain("url: '/login'")
            ->and($filesWithBuildOrigin)->toBeEmpty();
    } finally {
        $files->deleteDirectory($output);
    }
});
