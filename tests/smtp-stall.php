<?php
// SMTP local que acepta conexión pero nunca envía el saludo.
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$socket) { exit(1); }
echo substr(strrchr(stream_socket_get_name($socket, false), ':'), 1)."\n";
flush();
$client = stream_socket_accept($socket, 15);
if ($client) { sleep(11); fclose($client); }
fclose($socket);
