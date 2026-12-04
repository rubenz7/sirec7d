<?php

declare(strict_types=1);

namespace Concilio;

final class MemberProfile
{
    public const FIELDS = [
        'apellido_paterno' => ['Apellido paterno','text'], 'apellido_materno' => ['Apellido materno','text'],
        'fecha_nacimiento' => ['Fecha de nacimiento','date'], 'bautizado' => ['Bautizado','bool'],
        'fecha_bautismo' => ['Fecha de bautismo','date'],'lugar_bautismo' => ['Lugar de bautismo','text'],'certificado_bautismo' => ['No. certificado de bautismo','text'],
        'lugar_nacimiento' => ['Lugar de nacimiento','text'],'estado_civil' => ['Estado civil',['Sin especificar','Soltero','Casado','Divorciado','Viudo']],
        'nombre_esposa' => ['Nombre de esposa','text'],'direccion_actual' => ['Dirección actual','text'],'colonia' => ['Colonia','text'],'ciudad' => ['Ciudad','text'],'estado' => ['Estado','text'],'codigo_postal' => ['Código postal','text'],'sector' => ['Sector','text'],
        'fecha_obrero' => ['Fecha nombramiento obrero','date'],'oficiante_obrero' => ['Oficiante nombramiento obrero','text'],'certificado_obrero' => ['No. certificado obrero','text'],
        'fecha_diacono' => ['Fecha nombramiento diácono','date'],'oficiante_diacono' => ['Oficiante nombramiento diácono','text'],'certificado_diacono' => ['No. certificado diácono','text'],
        'fecha_ministro' => ['Fecha nombramiento ministro','date'],'oficiante_ministro' => ['Oficiante nombramiento ministro','text'],'certificado_ministro' => ['No. certificado ministro','text'],
        'fecha_misionero' => ['Fecha nombramiento misionero','date'],'oficiante_misionero' => ['Oficiante nombramiento misionero','text'],'certificado_misionero' => ['No. certificado misionero','text'],
        'estatus' => ['Estatus',['Dedicado','Medio tiempo','Voluntario','Encargado','Activo NO pastor','Pensionado','Permiso','Receso','Suspendido','Destituido','Misionero','BAJA']],
        'finado' => ['Finado','bool'],'fecha_fallecimiento' => ['Fecha de fallecimiento','date'],
        'numero_iglesia' => ['Número de iglesia que pastorea','text'],'nombre_iglesia' => ['Nombre de iglesia / templo','text'],'iglesia_asiste' => ['Iglesia a que asiste','text'],
        'grado_estudios' => ['Grado de estudios',['Sin especificar','Ninguna','Primaria','Secundaria','Bachillerato','Carrera Técnica','Licenciatura','Licenciatura (pasante)','Maestría','Doctorado']],
        'ocupacion' => ['Ocupación','text'],'profesion' => ['Profesión','text'],'discapacidad' => ['Discapacidad','bool'],'tipo_discapacidad' => ['Tipo de discapacidad','text'],'diezma' => ['Diezma','bool'],
        'frecuencia_diezmo' => ['Frecuencia de diezmo',['Siempre','Ocasional']],'observaciones' => ['Observaciones','textarea'],'numero_imss' => ['No. IMSS','text'],
    ];
    public const REQUIRED = ['fecha_nacimiento','estado_civil','direccion_actual','colonia','ciudad','estado','sector','estatus','grado_estudios'];

    public static function displayDate(?string $value): ?string
    {
        if ($value && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$parts)) return "$parts[3]-$parts[2]-$parts[1]";
        return $value;
    }

    public static function normalizeDate(string $value, string $label): ?string
    {
        $value = trim($value);
        if ($value==='') return null;
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/D',$value,$parts)) $value = "$parts[3]-$parts[2]-$parts[1]";
        $valid = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$parts);
        Kernel::require((bool)$valid && (int)$parts[1]>=1000 && checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]),'Fecha inválida en '.$label.'. Usa dd-mm-aaaa.');
        return $value;
    }

    public static function surnameParts(string $surname): array
    {
        return array_pad(preg_split('/\s+/u',trim($surname),2) ?: [],2,'');
    }

    public static function validate(array $input, bool $new): array
    {
        $values = [];
        foreach (self::FIELDS as $key => [$label,$type]) {
            $value = trim((string)($input[$key] ?? ''));
            if ($new && in_array($key, self::REQUIRED, true)) {
                Kernel::require($value !== '', 'Completa '.$label.'.');
            }
            if ($type === 'bool') {
                $values[$key] = (int)!empty($input[$key]);
                continue;
            }
            if ($value === '') {
                $values[$key] = null;
                continue;
            }
            if (is_array($type)) {
                $legacy = $key === 'grado_estudios' && !$new && in_array($value,['Ninguno','Posgrado','Carrera técnica'],true);
                Kernel::require($legacy || in_array($value, $type, true), 'Valor inválido: '.$label.'.');
            }
            if ($type === 'date') {
                $value = self::normalizeDate($value,$label);
            }
            $limit = match($key) {
                'observaciones' => 10000,'numero_imss' => 20,'codigo_postal' => 12,'sector' => 50,'estado_civil','frecuencia_diezmo' => 20,'estatus','numero_iglesia','grado_estudios' => 30,'apellido_paterno','apellido_materno','certificado_bautismo','certificado_obrero','certificado_diacono','certificado_ministro','certificado_misionero','estado' => 100,'colonia','ciudad','ocupacion','profesion' => 150,'direccion_actual' => 250,default => 200
            };
            Kernel::require(mb_strlen($value) <= $limit, 'Texto demasiado largo: '.$label.'.');
            $values[$key] = $value;
        }
        if ($values['fecha_nacimiento']) {
            Kernel::require($values['fecha_nacimiento'] <= date('Y-m-d'), 'La fecha de nacimiento está en el futuro.');
        }
        if ($values['finado']) {
            Kernel::require(!empty($values['fecha_fallecimiento']), 'Indica la fecha de fallecimiento.');
        }
        return $values;
    }
    public static function com(string $paternal, string $maternal, string $name, string $birth, int $sequence): string
    {
        $clean = static fn (string $s): string => strtoupper((string)transliterator_transliterate('Any-Latin; Latin-ASCII', trim($s)));
        preg_match_all('/[AEIOU]/', $clean($paternal), $vowels);
        return str_pad(implode('', array_slice($vowels[0], 0, 2)), 2, 'X').($clean($maternal)[0] ?? 'X').($clean($name)[0] ?? 'X').date('ymd', strtotime($birth)).str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
    }
}
