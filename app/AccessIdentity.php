<?php
declare(strict_types=1);
namespace Concilio;

/** Reglas conservadoras para identificar candidatos a fusión; no modifica datos. */
final class AccessIdentity
{
    public static function key(?string $value): string
    {
        return mb_strtoupper(trim((string)$value));
    }
    public static function name(?string $first, ?string $last): string
    {
        $value=transliterator_transliterate('Any-Latin; Latin-ASCII', (string)$first.' '.(string)$last);
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($value)) ?? '';
    }
    public static function classify(array $access, ?array $current): string
    {
        $key=self::key($access['No_Pastor']??null);
        if ($key==='') return 'sin_com';
        if ($current===null) return 'nuevo';
        if (!hash_equals($key,self::key($current['com']??null))) return 'clave_distinta';
        $source=self::name($access['Nombre_Pastor']??null,$access['Apellidos_Pastor']??null);
        $target=self::name($current['nombres']??null,$current['apellidos']??null);
        if ($source==='' || $target==='' || !hash_equals($source,$target)) return 'nombre_revisar';
        return 'coincidencia';
    }
    public static function nonempty(mixed $access, mixed $current): mixed
    {
        return $access===null || (is_string($access) && trim($access)==='') ? $current : $access;
    }
}
