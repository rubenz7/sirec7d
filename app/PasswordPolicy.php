<?php
declare(strict_types=1);
namespace Concilio;

final class PasswordPolicy
{
    public static function validate(#[\SensitiveParameter] string $password, ?string $confirmation = null, int $minimum = 8): void
    {
        Kernel::require(mb_check_encoding($password, 'UTF-8'), 'La contraseña contiene caracteres no válidos.');
        Kernel::require(mb_strlen($password, 'UTF-8') >= $minimum, 'La contraseña debe tener al menos '.$minimum.' caracteres.');
        Kernel::require(strlen($password) <= 72, 'La contraseña es demasiado larga. Usa una más corta; las letras acentuadas y algunos símbolos ocupan más espacio.');
        Kernel::require(!str_contains($password, "\0"), 'La contraseña contiene un carácter no válido.');
        if ($confirmation !== null) {
            Kernel::require($password === $confirmation, 'La confirmación no coincide con la nueva contraseña.');
        }
    }
}
