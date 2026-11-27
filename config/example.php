<?php
// Copiar como local.php únicamente desde instalación CLI. Nunca publicar secretos.
return [
 'dsn' => 'mysql:host=127.0.0.1;dbname=concilioid7;charset=utf8mb4',
 'db_user' => 'concilio_runtime', 'db_password' => '',
 'base_url' => '/concilio/public', 'app_url' => '/concilioapp/www/',
 'public_origin' => 'https://concilio.example.org',
 'key' => '', // base64 de 32 bytes aleatorios, generado por install.php
 'secure_cookie' => true, 'timezone' => 'America/Mexico_City',
];
