<?php

declare(strict_types=1);

namespace Concilio {
    // CLI-only upload fixture; real requests continue to use PHP's upload check.
    function is_uploaded_file(string $path): bool
    {
        return PHP_SAPI === 'cli' && isset($GLOBALS['sirecUploadFixture']) && $path === $GLOBALS['sirecUploadFixture'] || \is_uploaded_file($path);
    }
}

namespace {
    if (PHP_SAPI !== 'cli') {
        exit(1);
    }
    require_once dirname(__DIR__).'/vendor/autoload.php';
    $fixture = dirname(__DIR__).'/storage/alpha-'.bin2hex(random_bytes(12)).'.png';
    $image = imagecreatetruecolor(2, 2);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagesetpixel($image, 1, 1, imagecolorallocatealpha($image, 220, 30, 40, 0));
    imagepng($image, $fixture);
    imagedestroy($image);
    $GLOBALS['sirecUploadFixture'] = $fixture;
    $stored = null;
    $verify = static function (bool $condition, string $label): void {
        if (function_exists('check')) {
            check($condition, $label);
            return;
        }
        if (!$condition) {
            throw new RuntimeException($label);
        }echo 'OK '.$label."\n";
    };
    try {
        $stored = Concilio\Upload::store(['tmp_name' => $fixture,'size' => filesize($fixture),'error' => UPLOAD_ERR_OK], true);
        $output = imagecreatefrompng(\Concilio\Storage::path($stored));
        $transparent = imagecolorsforindex($output, imagecolorat($output, 0, 0));
        $opaque = imagecolorsforindex($output, imagecolorat($output, 1, 1));
        imagedestroy($output);
        $verify($transparent['alpha'] === 127, 'La carga PNG conserva el fondo transparente');
        $verify($opaque['alpha'] === 0 && $opaque['red'] === 220, 'La carga PNG conserva el color opaco del logo');
    } finally {
        unset($GLOBALS['sirecUploadFixture']);
        unlink($fixture);
        if ($stored) {
            unlink(\Concilio\Storage::path($stored));
        }
    }
}
