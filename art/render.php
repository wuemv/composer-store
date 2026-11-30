<?php

/**
 * Renders art/banner.html into the README banners (dark and light) and GitHub's social preview,
 * with headless Chrome: `php art/render.php`. Set CHROME to the browser when it is not found.
 * The fonts come from Google Fonts, so this needs the network.
 */

// phpcs:disable PSR1.Files.SideEffects -- a script: it declares its helpers and runs

declare(strict_types=1);

exit(renderBanners());

function renderBanners(): int
{
    $images = [
        ['file' => 'banner-dark.png', 'theme' => 'dark', 'width' => 1280, 'height' => 512, 'scale' => 2],
        ['file' => 'banner-light.png', 'theme' => 'light', 'width' => 1280, 'height' => 512, 'scale' => 2],
        // GitHub's social preview: 1280 × 640, under 1 MB. Settings → General → Social preview.
        ['file' => 'social-preview.png', 'theme' => 'dark', 'width' => 1280, 'height' => 640, 'scale' => 1],
    ];

    $chrome = getenv('CHROME');
    $chrome = is_string($chrome) && $chrome !== '' ? $chrome : findChrome();

    if ($chrome === null) {
        fwrite(STDERR, "Chrome not found. Set CHROME to its path.\n");

        return 1;
    }

    $page = 'file://' . (DIRECTORY_SEPARATOR === '\\' ? '/' : '') . str_replace('\\', '/', __DIR__) . '/banner.html';
    // A profile of its own, so the user's Chrome is never touched.
    $profile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'composer-store-render-' . getmypid();

    try {
        foreach ($images as $image) {
            $output = __DIR__ . DIRECTORY_SEPARATOR . $image['file'];

            $process = proc_open([
                $chrome,
                '--headless',
                '--disable-gpu',
                '--hide-scrollbars',
                '--no-first-run',
                '--no-default-browser-check',
                '--user-data-dir=' . $profile,
                '--force-device-scale-factor=' . $image['scale'],
                '--window-size=' . $image['width'] . ',' . $image['height'],
                // Time for the fonts to load before the screenshot.
                '--virtual-time-budget=15000',
                '--screenshot=' . $output,
                $page . '#' . $image['theme'],
            ], [1 => ['file', 'php://stderr', 'w'], 2 => ['file', 'php://stderr', 'w']], $pipes);

            if (!is_resource($process) || proc_close($process) !== 0 || !is_file($output)) {
                fwrite(STDERR, "Chrome could not render art/{$image['file']}.\n");

                return 1;
            }

            echo "art/{$image['file']}\n";
        }
    } finally {
        removeTree($profile);
    }

    return 0;
}

function findChrome(): ?string
{
    $candidates = [
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        '/Applications/Chromium.app/Contents/MacOS/Chromium',
        'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    ];

    $path = getenv('PATH');

    foreach (explode(PATH_SEPARATOR, is_string($path) ? $path : '') as $directory) {
        foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'] as $name) {
            $candidates[] = $directory . DIRECTORY_SEPARATOR . $name;
        }
    }

    foreach ($candidates as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }
    }

    return null;
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);

        return;
    }

    if (!is_dir($path)) {
        return;
    }

    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . DIRECTORY_SEPARATOR . $entry);
        }
    }

    rmdir($path);
}
