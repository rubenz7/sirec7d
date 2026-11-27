<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$options = getopt('', ['username:','password-env:']);
$name = $options['username'] ?? '';
$password = getenv($options['password-env'] ?? 'CONCILIO_RESET_PASSWORD') ?: '';
Concilio\Kernel::require($name !== '', 'Indica --username y --password-env.');
Concilio\PasswordPolicy::validate($password);
$account = $k->one('SELECT id FROM accounts WHERE username=?', [$name]);
Concilio\Kernel::require($account !== null, 'Cuenta inexistente.');
$k->tx(function () use ($k, $account, $password) {
    $k->run('UPDATE accounts SET password_hash=?,must_reset=1,session_version=session_version+1 WHERE id=?', [password_hash($password, PASSWORD_DEFAULT),$account['id']]);
    $k->run('UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP() WHERE account_id=? AND consumed_at IS NULL', [$account['id']]);
    $k->audit(null, 'account.console_reset', 'account:'.$account['id']);
});
echo "Contraseña restablecida desde consola; sesiones anteriores revocadas. Se exige cambio al iniciar. No se alteró el estado activo de la cuenta.\n";
