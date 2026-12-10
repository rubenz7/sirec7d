<?php

declare(strict_types=1);

namespace Concilio;

final class Upload
{
    public static function store(array $f, bool $image = false, string $category = 'otros', int $limit = 5242880): string
    {
        Kernel::require(($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK, 'No se pudo recibir el archivo.');
        Kernel::require(is_uploaded_file($f['tmp_name']) && $f['size'] > 0 && $f['size'] < $limit, 'El archivo debe pesar menos de '.($limit / 1048576).' MB.');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $types = ['image/jpeg' => 'jpg','image/png' => 'png','image/webp' => 'webp'];
        $jpegOrPng = in_array($category, ['comprobantes','firmas/miembros'], true);
        if ($jpegOrPng) {
            unset($types['image/webp']);
        }
        if (!$image) {
            $types['application/pdf'] = 'pdf';
        }
        Kernel::require(isset($types[$mime]), 'Formato permitido: JPG, PNG'.($jpegOrPng ? '' : ', WebP').($image ? '' : ', PDF').'.');
        if ($mime !== 'application/pdf') {
            $sz = getimagesize($f['tmp_name']);
            Kernel::require($sz !== false && $sz[0] * $sz[1] <= 24000000, 'Imagen inválida o demasiado grande.');
        }
        $name = bin2hex(random_bytes(24)).'.'.$types[$mime];
        $to = Storage::directory($category).'/'.$name;
        if ($mime === 'application/pdf') {
            Kernel::require(move_uploaded_file($f['tmp_name'], $to), 'No se pudo guardar el archivo.');
        } else {
            $img = match($mime) {
                'image/jpeg' => imagecreatefromjpeg($f['tmp_name']),'image/png' => imagecreatefrompng($f['tmp_name']),'image/webp' => imagecreatefromwebp($f['tmp_name'])
            };
            Kernel::require($img !== false, 'Imagen inválida.');
            if ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($img, false);
                imagesavealpha($img, true);
            }
            $saved = match($mime) {
                'image/jpeg' => imagejpeg($img, $to, 88),'image/png' => imagepng($img, $to),'image/webp' => imagewebp($img, $to, 88)
            };
            imagedestroy($img);
            if (!$saved && is_file($to)) unlink($to);
            Kernel::require($saved, 'No se pudo guardar la imagen.');
        }
        return $name;
    }
}
