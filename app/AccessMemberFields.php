<?php
declare(strict_types=1);
namespace Concilio;

final class AccessMemberFields
{
    public static function date(mixed $value): ?string
    {
        $raw = trim((string)$value);
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{2}|\d{4})$/D',$raw,$parts)) {
            [$day,$month,$year] = array_map('intval',array_slice($parts,1));
            if (strlen($parts[3])===2) $year += $year>=70 ? 1900 : 2000;
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}:\d{2})?$/D',$raw,$parts)) {
            [$year,$month,$day] = array_map('intval',array_slice($parts,1));
        } else return null;
        return $year>=1000 && checkdate($month,$day,$year) ? sprintf('%04d-%02d-%02d',$year,$month,$day) : null;
    }
    public static function education(mixed $value): ?string
    {
        $label = AccessIdentity::name((string)$value,'');
        if ($label==='') return null;
        return match(true) {
            in_array($label,['NINGUNA','NINGUNO','SINESTUDIOS'],true) => 'Ninguna',
            str_contains($label,'PRIMARIA') => 'Primaria',
            str_contains($label,'SECUNDARIA'), $label==='SEUNDARIA' => 'Secundaria',
            str_contains($label,'BACHILLERATO'), str_contains($label,'PREPARATORIA'), $label==='NIVELMEDIOSUPERIOR' => 'Bachillerato',
            str_contains($label,'TECNIC'), $label==='TECNICA' => 'Carrera Técnica',
            $label==='PASANTE', $label==='LICENCIATURAPASANTE' => 'Licenciatura (pasante)',
            in_array($label,['UNIVERSIDAD','PROFESIONAL'],true), str_starts_with($label,'LICENCIATURA'), str_starts_with($label,'INGINDUSTRIAL') => 'Licenciatura',
            str_starts_with($label,'MAESTRIA') => 'Maestría',
            str_starts_with($label,'DOCTORADO') => 'Doctorado',
            default => null,
        };
    }
    public static function experienceDates(array $source): array
    {
        $from = self::date($source['Desde']??null);
        $until = self::date($source['Hasta']??null);
        // Access repite este valor de relleno como salida anterior al comienzo.
        if ($until==='2001-01-01' && $from && $from>$until) $until = null;
        return [$from,$until];
    }
    public static function memberDate(mixed $value): ?string
    {
        $raw = trim((string)$value);
        if (in_array($raw,['01/01/01','01/01/2001','2001-01-01','2001-01-01 00:00:00'],true)) return null;
        $date = self::date($raw);
        if ($date && $date>date('Y-m-d') && preg_match('~/\d{2}$~D',$raw)) {
            $date = '19'.substr($date,2);
        }
        return $date && $date<=date('Y-m-d') ? $date : null;
    }
    public static function mapped(array $source): array
    {
        $mapped = [
            'fecha_nacimiento'=>self::memberDate($source['F_Nacimiento']??null),
            'fecha_bautismo'=>self::memberDate($source['F_Bautismo']??null),
            'fecha_diacono'=>self::memberDate($source['F_Nombramiento_Diac']??null),
            'fecha_ministro'=>self::memberDate($source['F_Nombramiento_Min']??null),
            'grado_estudios'=>self::education($source['Escolaridad']??null),
            'ocupacion'=>trim((string)($source['Profesion']??'')),
            'fecha_obrero'=>self::date($source['F_Nombramiento_Oi']??null),
            'oficiante_obrero'=>trim((string)($source['Oficiante_Oi']??'')),
            'certificado_obrero'=>trim((string)($source['No_Certificado_Oi']??'')),
        ];
        if (array_key_exists('Casado',$source) && $source['Casado']!==null) {
            $married = filter_var($source['Casado'],FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
            if ($married!==null) $mapped['estado_civil'] = $married ? 'Casado' : 'Sin especificar';
        }
        return array_filter($mapped,static fn($value)=>$value!==null && $value!=='');
    }
}
