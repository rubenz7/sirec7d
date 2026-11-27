<?php

declare(strict_types=1);

namespace Concilio;

final class Icons
{
    public static function html(string $name, string $label = ''): string
    {
        Kernel::require((bool)preg_match('/^[a-z0-9-]+$/', $name), 'Icono inválido.');
        return '<i class="fa-solid fa-'.$name.'" '.($label !== '' ? 'role="img" aria-label="'.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'"' : 'aria-hidden="true"').'></i>';
    }
}
