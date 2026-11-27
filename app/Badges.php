<?php

declare(strict_types=1);

namespace Concilio;

/** Fixed identifiers identify badges; they never authenticate an account or authorize a vote. */
final class Badges
{
    public static function person(Kernel $k, int $person): string
    {
        $p = $k->one('SELECT COALESCE(m.com,p.clave_personal) badge_key FROM persons p LEFT JOIN members m ON m.person_id=p.id WHERE p.id=?', [$person]);
        Kernel::require(!empty($p['badge_key']), 'La persona aún no tiene una clave de acreditación.');
        return (string)$p['badge_key'];
    }
    public static function path(string $key): string
    {
        return Storage::directory('qr').'/'.hash('sha256', $key).'.png';
    }
    public static function exists(string $key): bool
    {
        $path = self::path($key);
        if (!is_file($path)) {
            return false;
        }
        $stream = fopen($path, 'rb');
        if (!$stream) {
            return false;
        }
        try {
            flock($stream, LOCK_SH);
            return self::complete($stream);
        } finally {
            flock($stream, LOCK_UN);
            fclose($stream);
        }
    }
    private static function complete($stream): bool
    {
        rewind($stream);
        if (fread($stream, 8) !== "\x89PNG\r\n\x1a\n") {
            return false;
        }
        if (fseek($stream, -12, SEEK_END) !== 0) {
            return false;
        }
        return fread($stream, 12) === "\x00\x00\x00\x00IEND\xae\x42\x60\x82";
    }
    public static function ensure(string $key): string
    {
        Kernel::require($key !== '', 'Clave de acreditación vacía.');
        $path = self::path($key);
        $stream = fopen($path, 'c+b');
        Kernel::require($stream !== false && flock($stream, LOCK_EX), 'No se pudo guardar el QR.');
        try {
            if (!self::complete($stream)) {
                $options = new \chillerlan\QRCode\QROptions(['outputType' => \chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG,'outputBase64' => false,'scale' => 7]);
                $png = (new \chillerlan\QRCode\QRCode($options))->render($key);
                ftruncate($stream, 0);
                rewind($stream);
                Kernel::require(fwrite($stream, $png) === strlen($png), 'No se pudo completar el PNG.');
                fflush($stream);
            }
        } finally {
            flock($stream, LOCK_UN);
            fclose($stream);
        }
        clearstatcache(true, $path);
        return $path;
    }
    public static function guest(Kernel $k, array $data): string
    {
        $clean = static fn (string $s): string => strtoupper((string)transliterator_transliterate('Any-Latin; Latin-ASCII', trim($s)));
        $surname = preg_split('/\s+/', $clean((string)$data['last_name']))[0];
        $first = $clean((string)$data['first_name']);
        preg_match('/[AEIOU]/', $surname, $vowel);
        $stem = ($surname[0] ?? 'X').($vowel[0] ?? 'X').($first[0] ?? 'X').'0101XX';
        for ($attempt = 0;$attempt < 100;$attempt++) {
            $code = $stem.chr(random_int(65, 90)).chr(random_int(65, 90)).random_int(0, 9);
            if (!$k->one('SELECT id FROM persons WHERE clave_personal=?', [$code]) && !$k->one('SELECT id FROM members WHERE com=?', [$code])) {
                return $code;
            }
        }
        throw new Problem('No se pudo asignar una clave única de invitado. Intenta nuevamente.', 409);
    }
}
