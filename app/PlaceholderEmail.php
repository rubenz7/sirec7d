<?php

declare(strict_types=1);

namespace Concilio;

final class PlaceholderEmail
{
    public static function matches(?string $email): bool
    {
        return (bool)preg_match('/^correo[0-9]{5,}@ejemplo[.]com$/i', trim((string)$email));
    }
}
