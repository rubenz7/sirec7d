<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$root = dirname(__DIR__);
$opt = getopt('', ['username:','password-env:','db-user::','db-password-env::','http-local']);
if (is_file($root.'/config/local.php')) {
    exit("La instalación ya existe. No se sobrescribirá.\n");
}
$username = $opt['username'] ?? '';
$password = getenv($opt['password-env'] ?? 'CONCILIO_INITIAL_PASSWORD') ?: '';
if (!$username) {
    exit("Uso: php bin/install.php --username=correo --password-env=VARIABLE [--http-local].\n");
}
Concilio\PasswordPolicy::validate($password);
$admin = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', $opt['db-user'] ?? 'root', getenv($opt['db-password-env'] ?? 'CONCILIO_DB_ADMIN_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$exists = $admin->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='concilioid7'")->fetchColumn();
if ($exists) {
    exit("La base concilioid7 ya existe. Revísala antes de instalar; no se modificó.\n");
}
foreach (glob($root.'/database/*.sql') as $file) {
    $admin->exec(file_get_contents($file));
}
$s = $admin->prepare(Concilio\Schema::sql("INSERT INTO concilioid7.accounts(username,password_hash,role,capabilities,must_reset) VALUES(?,?,'superadmin','[]',1)"));
$s->execute([$username,password_hash($password, PASSWORD_DEFAULT)]);
$runtime = bin2hex(random_bytes(32));
$admin->exec("CREATE USER IF NOT EXISTS 'concilio_runtime'@'localhost' IDENTIFIED BY '$runtime'");
$admin->exec("ALTER USER 'concilio_runtime'@'localhost' IDENTIFIED BY '$runtime'");
Concilio\RuntimePrivileges::apply($admin);
$config = ['dsn' => 'mysql:host=127.0.0.1;dbname=concilioid7;charset=utf8mb4','db_user' => 'concilio_runtime','db_password' => $runtime,'base_url' => '/concilio/public','app_url' => '/concilioapp/www/','key' => base64_encode(random_bytes(32)),'secure_cookie' => !isset($opt['http-local']),'timezone' => 'America/Mexico_City'];
file_put_contents($root.'/config/local.php', "<?php\nreturn ".var_export($config, true).";\n");
$k = new Concilio\Kernel($config);
$k->audit(1, 'installation', 'system', ['schema' => '008']);
echo "Base concilioid7 creada. Superadministrador creado. No hay contraseñas universales. Configura tu primera edición desde el panel.\n";
