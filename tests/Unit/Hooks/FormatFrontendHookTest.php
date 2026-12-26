<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

const UNFORMATTED_TYPESCRIPT = 'const a = {b:"c"}';

/**
 * Write an unformatted file, run the Claude Code frontend format hook on it,
 * and return the resulting contents. The file is always removed.
 */
function runFormatFrontendHook(string $directory, string $fileName): string
{
    $projectDir = dirname(__DIR__, 3);
    $filePath = $directory.DIRECTORY_SEPARATOR.$fileName;
    file_put_contents($filePath, UNFORMATTED_TYPESCRIPT);

    try {
        $process = new Process([PHP_BINARY, $projectDir.'/.claude/hooks/format-frontend.php'], env: ['CLAUDE_PROJECT_DIR' => $projectDir]);
        $process->setInput((string) json_encode(['tool_input' => ['file_path' => $filePath]]));
        $process->mustRun();

        return (string) file_get_contents($filePath);
    } finally {
        (new Filesystem)->delete($filePath);
    }
}

beforeEach(function () {
    if (! is_file(dirname(__DIR__, 3).'/node_modules/vite-plus/bin/vp')) {
        $this->markTestSkipped('Run npm install first.');
    }
});

it('formats an edited frontend file', function (string $suffix) {
    expect(runFormatFrontendHook(__DIR__, Str::random(16).$suffix))->toBe("const a = { b: 'c' };\n");
})->with(['plain name' => '.ts', 'bracketed name' => '[id].ts']);

it('leaves files excluded in vite.config.ts alone', function () {
    $directory = dirname(__DIR__, 3).'/resources/js/components/ui';

    expect(runFormatFrontendHook($directory, Str::random(16).'.ts'))->toBe(UNFORMATTED_TYPESCRIPT);
});

it('leaves files outside the project alone', function () {
    expect(runFormatFrontendHook(sys_get_temp_dir(), Str::random(16).'.ts'))->toBe(UNFORMATTED_TYPESCRIPT);
});
