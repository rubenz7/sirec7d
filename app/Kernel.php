<?php

declare(strict_types=1);

namespace Concilio;

final class Kernel
{
    public readonly \PDO $db;
    private bool $spanish;
    private array $rollbackActions = [];
    public function onRollback(callable $cleanup): void
    {
        if ($this->db->inTransaction()) {
            $this->rollbackActions[] = $cleanup;
        }
    }
    public function __construct(public readonly array $config)
    {
        date_default_timezone_set($config['timezone']);
        $this->db = new \PDO($config['dsn'], $config['db_user'], $config['db_password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,\PDO::ATTR_EMULATE_PREPARES => false]);
        $this->db->exec("SET time_zone = '+00:00'");
        $this->db->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->spanish = (bool)$this->db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='personas'")->fetchColumn();
        $invalid = (int)$this->db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND ENGINE<>'InnoDB'")->fetchColumn();
        self::require($invalid === 0, 'La base requiere InnoDB. Ejecuta la migración de almacenamiento antes de operar.', 503);
    }
    public function all(string $sql, array $params = []): array
    {
        $s = $this->db->prepare($this->spanish ? Schema::sql($sql) : $sql);
        $s->execute($params);
        $rows = $s->fetchAll();
        return $this->spanish ? array_map(Schema::row(...), $rows) : $rows;
    }
    public function one(string $sql, array $params = []): ?array
    {
        return $this->all($sql, $params)[0] ?? null;
    }
    public function run(string $sql, array $params = []): int
    {
        try {
            $s = $this->db->prepare($this->spanish ? Schema::sql($sql) : $sql);
            $s->execute($params);
            return $s->rowCount();
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new Problem('El registro ya existe, está ocupado o tiene una referencia incompatible.', 409);
            }throw $e;
        }
    }
    public function id(): int
    {
        return (int)$this->db->lastInsertId();
    }
    public function tx(#[\SensitiveParameter] callable $work): mixed
    {
        if ($this->db->inTransaction()) {
            return $work();
        }
        $this->db->beginTransaction();
        $this->rollbackActions = [];
        try {
            $r = $work();
            $this->db->commit();
            $this->rollbackActions = [];
            return $r;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            foreach (array_reverse($this->rollbackActions) as $cleanup) {
                try {
                    $cleanup();
                } catch (\Throwable $ignored) {
                    error_log('No se pudo limpiar un archivo de una transacción anulada.');
                }
            }$this->rollbackActions = [];
            throw $e;
        }
    }
    public function audit(?int $actor, string $action, string $entity, array $payload = []): void
    {
        $this->tx(function () use ($actor, $action, $entity, $payload) {
            $prev = $this->one('SELECT last_hash FROM audit_head WHERE id=1 FOR UPDATE')['last_hash'];
            $at = gmdate('Y-m-d H:i:s').'.'.sprintf('%06d', (int)((microtime(true) - floor(microtime(true))) * 1000000));
            $json = self::json($payload);
            $hash = hash_hmac('sha256', implode('|', [$prev,$actor ?? '',$action,$entity,$json,$at]), $this->key());
            $this->run('INSERT INTO audit_log(actor_id,action,entity,payload,payload_bytes,previous_hash,entry_hash,created_at) VALUES(?,?,?,?,?,?,?,?)', [$actor,$action,$entity,$json,$json,$prev,$hash,$at]);
            $this->run('UPDATE audit_head SET last_hash=? WHERE id=1', [$hash]);
        });
    }
    public function key(): string
    {
        $key = base64_decode($this->config['key'], true);
        if ($key === false || strlen($key) !== 32) {
            throw new Problem('Clave de instalación inválida.', 503);
        }return $key;
    }
    public function seal(string $value): string
    {
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($n.sodium_crypto_secretbox($value, $n, $this->key()));
    }
    public function unseal(string $value): string
    {
        $v = base64_decode($value, true);
        if (!$v) {
            throw new Problem('Secreto inválido.');
        }$p = sodium_crypto_secretbox_open(substr($v, 24), substr($v, 0, 24), $this->key());
        if ($p === false) {
            throw new Problem('No se pudo leer el secreto.');
        }return $p;
    }
    public static function json(mixed $v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    public static function require(bool $condition, string $message, int $status = 422): void
    {
        if (!$condition) {
            throw new Problem($message, $status);
        }
    }
    public static function text(array $data, string $key, int $max = 190): string
    {
        $s = trim((string)($data[$key] ?? ''));
        self::require($s !== '' && mb_strlen($s) <= $max, "Revisa el campo $key (máximo $max caracteres).");
        return $s;
    }
    public static function localDateTime(string $value): \DateTimeImmutable
    {
        self::require((bool)preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value), 'Fecha y hora inválidas.');
        $date = new \DateTimeImmutable($value);
        $errors = \DateTimeImmutable::getLastErrors();
        self::require($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0), 'Fecha y hora inválidas.');
        return $date;
    }
}
