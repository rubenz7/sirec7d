<?php

declare(strict_types=1);

namespace Concilio;

/** Public navigation QR. Contains only the web address, never credentials. */
final class WebAccess
{
    public static function url(array $server = []): string
    {
        $host = (string)($server['HTTP_HOST'] ?? 'localhost');
        Kernel::require((bool)preg_match('/^(?:[A-Za-z0-9.-]+|\[[A-Fa-f0-9:]+\])(?::[0-9]{1,5})?$/', $host), 'Dirección de servidor inválida.');
        $hostname = strtolower((string)parse_url('http://'.$host, PHP_URL_HOST));
        $scheme = !empty($server['HTTPS']) && $server['HTTPS'] !== 'off' ? 'https' : 'http';
        if (in_array($hostname, ['localhost','127.0.0.1','[::1]'], true)) {
            $local = gethostbyname(gethostname());
            Kernel::require(filter_var($local, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && $local !== '127.0.0.1', 'Abre esta página usando la IP o el dominio del servidor para generar un QR accesible desde teléfonos.');
            $port = parse_url('http://'.$host, PHP_URL_PORT);
            $host = $local.($port ? ':'.$port : '');
            $scheme = 'http';
        }
        return $scheme.'://'.$host.'/concilioapp/www/';
    }
    public static function qr(string $url): string
    {
        $options = new \chillerlan\QRCode\QROptions(['outputType' => \chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG,'outputBase64' => false,'scale' => 8]);
        return (new \chillerlan\QRCode\QRCode($options))->render($url);
    }
}
