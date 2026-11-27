<?php

declare(strict_types=1);

namespace Concilio;

final class DocumentRules
{
    public static function definitions(array $settings): array
    {
        return $settings['documents'] ?? [['id' => 'solicitud','title' => 'Solicitud de inscripción'],['id' => 'recomendacion','title' => 'Carta de recomendación']];
    }
    public static function validate(string $json): array
    {
        $rows = json_decode($json, true);
        Kernel::require(is_array($rows) && array_is_list($rows) && count($rows) <= 20, 'Configura entre 0 y 20 documentos.');
        $out = [];
        $ids = [];
        foreach ($rows as $row) {
            $id = (string)($row['id'] ?? '');
            $title = trim((string)($row['title'] ?? ''));
            Kernel::require((bool)preg_match('/^[a-z][a-z0-9_]{0,69}$/', $id) && !isset($ids[$id]) && $title !== '' && mb_strlen($title) <= 120, 'Cada documento requiere un identificador único y un título válido.');
            $ids[$id] = true;
            $out[] = ['id' => $id,'title' => $title];
        }return $out;
    }
    public static function title(array $settings, string $kind): string
    {
        foreach (self::definitions($settings) as $d) {
            if ($d['id'] === $kind) {
                return $d['title'];
            }
        }return $kind;
    }
    public static function category(string $kind): string
    {
        return match($kind) {
            'solicitud' => 'documentos/solicitudes','recomendacion' => 'documentos/recomendaciones',default => 'documentos/adicionales'
        };
    }
    public static function original(array $file): string
    {
        return mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', basename(str_replace('\\', '/', (string)($file['name'] ?? 'Documento')))), 0, 240);
    }
}
