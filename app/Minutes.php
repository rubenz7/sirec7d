<?php
declare(strict_types=1);
namespace Concilio;

final class Minutes
{
    public function __construct(private Kernel $k) {}
    private function authorize(array $u): void
    {
        Auth::demand($u, 'registrations');
        Kernel::require($u['district'] === null && in_array($u['role'], ['admin','superadmin'], true), 'Las minutas requieren administración nacional.', 403);
    }
    public function upload(array $u, int $edition, string $date, array $file): int
    {
        $this->authorize($u);
        $event = (new Events($this->k))->edition($edition);
        Kernel::require((bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && date('Y-m-d', strtotime($date)) === $date && $date >= $event['starts_on'] && $date <= $event['ends_on'], 'Selecciona una fecha válida del evento.');
        return $this->k->tx(function () use ($u, $edition, $date, $file) {
            $this->k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
            Kernel::require(!$this->k->one('SELECT id FROM minutas_concilio WHERE edicion_id=? AND fecha=? AND retirado_el IS NULL', [$edition,$date]), 'Ya existe una minuta vigente para este día.', 409);
            $name = Upload::store($file, false, 'documentos/minutas');
            $this->k->onRollback(static function () use ($name) { $path=Storage::path($name); if (is_file($path)) unlink($path); });
            $hash = hash_file('sha256', Storage::path($name));
            $original = mb_substr(basename(str_replace('\\', '/', (string)($file['name'] ?? 'minuta'))), 0, 255);
            $this->k->run('INSERT INTO minutas_concilio(edicion_id,fecha,archivo,sha256,nombre_original,creado_por) VALUES(?,?,?,?,?,?)', [$edition,$date,$name,$hash,$original,$u['id']]);
            $id = $this->k->id();
            $this->k->audit((int)$u['id'], 'minutes.upload', 'minutes:'.$id, ['edition'=>$edition,'date'=>$date,'sha256'=>$hash]);
            return $id;
        });
    }
    public function remove(array $u, int $id, #[\SensitiveParameter] array $data): void
    {
        $this->authorize($u);
        $verifier = new DualAuthorization($this->k);
        $first = $verifier->verify((string)($data['username_first'] ?? ''), (string)($data['password_first'] ?? ''), 'registrations');
        $second = $verifier->verify((string)($data['username_second'] ?? ''), (string)($data['password_second'] ?? ''), 'registrations');
        Kernel::require((int)$first['id'] !== (int)$second['id'], 'Se requieren dos administradores distintos.', 403);
        $reason = trim((string)($data['reason'] ?? ''));
        Kernel::require($reason !== '' && mb_strlen($reason) <= 500, 'Indica el motivo del retiro.');
        $this->k->tx(function () use ($u, $id, $first, $second, $reason) {
            $minute = $this->k->one('SELECT * FROM minutas_concilio WHERE id=? FOR UPDATE', [$id]);
            Kernel::require($minute && $minute['retirado_el'] === null, 'La minuta no está vigente.', 409);
            $ids=[(int)$first['id'],(int)$second['id']]; sort($ids);
            foreach ($ids as $accountId) {
                $a=$this->k->one('SELECT * FROM accounts WHERE id=? FOR UPDATE', [$accountId]);
                $verified=$accountId === (int)$first['id'] ? $first : $second;
                Kernel::require($a && $a['active'] && !$a['must_reset'] && $a['district'] === null && Auth::can($a, 'registrations') && hash_equals($verified['password_hash'], $a['password_hash']), 'La autorización cambió; verifica las credenciales nuevamente.', 409);
            }
            $this->k->run('UPDATE minutas_concilio SET retirado_el=UTC_TIMESTAMP(),retirado_por=?,autorizado_por_1=?,autorizado_por_2=? WHERE id=?', [$u['id'],$first['id'],$second['id'],$id]);
            $this->k->audit((int)$u['id'], 'minutes.remove', 'minutes:'.$id, ['edition'=>(int)$minute['edition_id'],'date'=>$minute['fecha'],'sha256'=>$minute['sha256'],'first'=>(int)$first['id'],'second'=>(int)$second['id'],'reason'=>$reason]);
        });
    }
}
