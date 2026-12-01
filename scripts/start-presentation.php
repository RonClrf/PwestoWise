<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}

chdir(dirname(__DIR__));
if (! is_file('public/build/manifest.json') || is_file('public/hot')) {
    fwrite(STDERR, "Build the frontend with npm run build and stop the Vite development server before presenting.\n");
    exit(1);
}

// These settings only apply to the server started by this command.
putenv('APP_ENV=production');
putenv('APP_DEBUG=false');
putenv('APP_URL=http://127.0.0.1:8000');
putenv('APP_CONFIG_CACHE=bootstrap/cache/presentation-'.bin2hex(random_bytes(8)).'.php');

passthru(escapeshellarg(PHP_BINARY).' artisan serve --host=127.0.0.1 --port=8000 --tries=1 --no-reload', $exitCode);
exit($exitCode);
