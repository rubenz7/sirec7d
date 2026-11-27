<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$titles = ['Miembros del CEG','Miembro sustituto del CEG','Presidente CEG','Secretario CEG','Tesorero CEG','Miembros del CA — Sobreveedores','Miembros del CA — Ministros asociados','Presidente CA','Vicepresidente CA','Secretario CA','Asistente CA','Comité Nominador','Consejo Nacional de Normatividad','Consejo Nacional de Integridad','Presidencia del Concilio','Delegados para Federación Internacional'];
for ($i = 1;$i <= 7;$i++) {
    $titles[] = 'Sobreveedor Dto. '.$i;
}
$k->tx(function () use ($titles, $k) {
    foreach ($titles as $t) {
        $k->run('INSERT IGNORE INTO positions(title) VALUES(?)', [$t]);
    }$k->audit(null, 'catalog.seed', 'positions', ['count' => count($titles)]);
});
echo count($titles)." cargos disponibles; se pueden agregar o editar desde el panel.\n";
