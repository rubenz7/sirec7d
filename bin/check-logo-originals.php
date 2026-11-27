<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$files = glob(dirname(__DIR__).'/../concilio25/img/concilio/*.png');
foreach ($k->all('SELECT id,settings FROM editions') as $edition) {
    $settings = json_decode($edition['settings'], true);
    foreach (['logo','institution_logo'] as $field) {
        if (empty($settings[$field])) {
            continue;
        }
        $target = \Concilio\Storage::path($settings[$field]);
        $size = getimagesize($target);
        $image = imagecreatefromstring(file_get_contents($target));
        $sample = imagecolorsforindex($image, imagecolorat($image, min(100, $size[0] - 1), min(100, $size[1] - 1)));
        imagedestroy($image);
        $match = null;
        foreach ($files as $original) {
            $other = getimagesize($original);
            if ($size[0] !== $other[0] || $size[1] !== $other[1]) {
                continue;
            }
            $im = imagecreatefrompng($original);
            ob_start();
            imagepng($im);
            $old = ob_get_clean();
            imagedestroy($im);
            if (hash('sha256', $old) === hash_file('sha256', $target)) {
                $match = $original;
                break;
            }
        }
        echo json_encode(['edition' => $edition['id'],'field' => $field,'width' => $size[0],'height' => $size[1],'sample_alpha' => $sample['alpha'],'original' => $match ? basename($match) : null], JSON_UNESCAPED_UNICODE)."\n";
        if ($match && in_array('--apply', $argv, true)) {
            $new = bin2hex(random_bytes(24)).'.png';
            copy($match, dirname(__DIR__).'/storage/uploads/'.$new);
            $settings[$field] = $new;
            $k->tx(function () use ($k, $edition, $settings, $field, $match, $new) {
                $k->run('UPDATE editions SET settings=? WHERE id=?', [Concilio\Kernel::json($settings),$edition['id']]);
                $k->audit(null, 'logo.restore_transparency', 'edition:'.$edition['id'], ['field' => $field,'original_asset' => basename($match),'replacement' => $new]);
            });
        }
    }
}
