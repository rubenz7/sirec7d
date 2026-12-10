<?php

declare(strict_types=1);

namespace Concilio;

final class LegacyEncoding
{
    // Bytes de continuación de UTF-8 que se interpretaron como Latin-1 o Windows-1252.
    private const CONTINUATION = '[\x{0080}-\x{00BF}€‚ƒ„…†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ]';

    public static function repair(string $text): string
    {
        if (!mb_check_encoding($text,'UTF-8')) return $text;

        $tail = self::CONTINUATION;
        $sequence = '/[\x{00C2}-\x{00DF}]'.$tail
            .'|[\x{00E0}-\x{00EF}]'.$tail.'{2}'
            .'|[\x{00F0}-\x{00F4}]'.$tail.'{3}/u';
        for ($pass=0;$pass<3;$pass++) {
            $decoded = preg_replace_callback($sequence,static function (array $match): string {
                $bytes = '';
                foreach (mb_str_split($match[0],1,'UTF-8') as $character) {
                    $point = mb_ord($character,'UTF-8');
                    $byte = $point<=255 ? chr($point) : @iconv('UTF-8','Windows-1252',$character);
                    if ($byte === false || strlen($byte)!==1) return $match[0];
                    $bytes .= $byte;
                }
                return mb_check_encoding($bytes,'UTF-8') && !preg_match('/[\x{0000}-\x{001F}\x{007F}-\x{009F}]/u',$bytes)
                    ? $bytes : $match[0];
            },$text);
            if ($decoded===null || $decoded===$text) break;
            $text = $decoded;
        }
        return $text;
    }
}
