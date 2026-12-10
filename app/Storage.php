<?php

declare(strict_types=1);

namespace Concilio;

final class Storage
{
    public const CATEGORIES = ['fotografias','documentos/solicitudes','documentos/recomendaciones','documentos/adicionales','documentos/miembros','documentos/minutas','documentos/iglesias','correos/adjuntos','comprobantes','identidad/logos','identidad/acreditaciones','fondos','otros','archivo','qr'];
    public static function directory(string $category = 'otros'): string
    {
        Kernel::require($category === 'firmas/miembros' || in_array($category, self::CATEGORIES, true), 'Categoría de archivo inválida.');
        $path = dirname(__DIR__).'/storage/uploads/'.$category;
        if (!is_dir($path)) {
            mkdir($path, 0700, true);
        }
        return $path;
    }
    public static function path(string $name, ?string $base = null): string
    {
        Kernel::require(basename($name) === $name && preg_match('/^[a-f0-9]{48,64}\.(jpg|jpeg|png|webp|pdf)$/', $name), 'Archivo no válido.', 404);
        $base ??= dirname(__DIR__).'/storage/uploads';
        foreach (self::CATEGORIES as $category) {
            if (is_file($base.'/'.$category.'/'.$name)) {
                return $base.'/'.$category.'/'.$name;
            }
        }
        return $base.'/'.$name;
    }
}
