<?php

/**
 * PostToolUse hook for Edit|Write|MultiEdit.
 *
 * Runs the Vite+ formatter on the non-PHP file Claude just changed, so
 * `npm run check` does not fail in CI. The ignore patterns in vite.config.ts
 * still apply. Failures are reported but never block the session.
 */
$payload = json_decode(stream_get_contents(STDIN), true) ?: [];
$filePath = $payload['tool_input']['file_path'] ?? null;

if (! is_string($filePath) || preg_match('/\.(tsx?|jsx?|mjs|cjs|css|jsonc?|md|ya?ml|html)$/i', $filePath) !== 1) {
    exit(0);
}

$projectDir = realpath(getenv('CLAUDE_PROJECT_DIR') ?: getcwd());
$realPath = realpath($filePath);

if ($projectDir === false || $realPath === false || ! str_starts_with($realPath, $projectDir.DIRECTORY_SEPARATOR)) {
    exit(0);
}

if (! is_file($projectDir.'/node_modules/vite-plus/bin/vp')) {
    exit(0);
}

chdir($projectDir);
$relativePath = str_replace('\\', '/', substr($realPath, strlen($projectDir) + 1));

exec('node node_modules/vite-plus/bin/vp fmt --no-error-on-unmatched-pattern '.escapeshellarg($relativePath).' 2>&1', $output, $exitCode);

if ($exitCode !== 0) {
    fwrite(STDERR, "Vite+ could not format {$relativePath}:\n".implode("\n", $output)."\n");
}

exit(0);
