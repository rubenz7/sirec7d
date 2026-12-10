<?php

declare(strict_types=1);

namespace Concilio;

final class MemberDocuments
{
    public function __construct(private Kernel $k)
    {
    }
    public function member(array $u, int $id): array
    {
        Auth::demand($u, 'members');
        [$scope,$params] = Auth::scope($u, 'p');
        $row = $this->k->one('SELECT m.*,p.first_name,p.last_name,p.country,p.country_name,p.district,p.phone,p.email,p.photo FROM members m JOIN persons p ON p.id=m.person_id WHERE m.id=? AND m.eliminado_definitivo_el IS NULL'.$scope, array_merge([$id], $params));
        Kernel::require($row !== null, 'Miembro fuera de alcance.', 403);
        return$row;
    }
    public function saveImage(array $u,int $id,string $kind,array $file): void
    {
        Auth::demand($u,'members');
        $this->k->tx(function () use ($u,$id,$kind,$file) {
            $this->k->one('SELECT id FROM members WHERE id=? FOR UPDATE',[$id]);
            $member = $this->member($u,$id);
            Kernel::require(!$this->k->one("SELECT id FROM papelera WHERE tipo='miembro' AND objeto_id=? AND estado='pendiente'",[$id]),
                'Restaura el miembro desde la papelera antes de editarlo.',409);
            $category = $kind === 'signature' ? 'firmas/miembros' : 'fotografias';
            $name = Upload::store($file,true,$category,4194304);
            $this->k->onRollback(static fn () => unlink(Storage::directory($category).'/'.$name));
            if ($kind === 'signature') {
                $this->k->run('UPDATE members SET firma_credencial=? WHERE id=?',[$name,$id]);
            } else {
                $this->k->run('UPDATE persons SET photo=? WHERE id=?',[$name,$member['person_id']]);
            }
            $this->k->audit((int)$u['id'],'member.'.$kind.'.update','member:'.$id);
        });
    }
    public function batch(array $u, int $id, array $data): void
    {
        $this->member($u, $id);
        $count = 0;
        foreach ($data as $key => $file) {
            if (!preg_match('/^member_document_(\d+)$/', $key, $match) || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            Kernel::require(++$count <= 20, 'Puedes agregar hasta 20 documentos por operación.');
            $title = Kernel::text($data, 'member_document_title_'.$match[1]);
            $name = Upload::store($file, false, 'documentos/miembros', 4194304);
            $this->k->onRollback(static function () use ($name) {
                $p = Storage::path($name);
                if (is_file($p)) {
                    unlink($p);
                }
            });
            $this->k->run('INSERT INTO documentos_miembro(miembro_id,nombre,archivo,nombre_original,subido_por) VALUES(?,?,?,?,?)', [$id,$title,$name,DocumentRules::original($file),$u['id']]);
            $this->k->audit((int)$u['id'], 'member.document.add', 'member:'.$id, ['file' => $name,'title' => $title]);
        }
    }
    public function remove(array $u, int $id, int $document): void
    {
        $this->member($u, $id);
        $this->k->tx(function () use ($u, $id, $document) {
            $this->k->one('SELECT id FROM members WHERE id=? FOR UPDATE', [$id]);
            $d = $this->k->one('SELECT id FROM documentos_miembro WHERE id=? AND miembro_id=? AND fecha_eliminacion IS NULL', [$document,$id]);
            Kernel::require($d !== null, 'Documento no encontrado.', 404);
            $this->k->run('UPDATE documentos_miembro SET fecha_eliminacion=UTC_TIMESTAMP(),eliminado_por=? WHERE id=?', [$u['id'],$document]);
            $this->k->audit((int)$u['id'], 'member.document.remove', 'member:'.$id, ['document' => $document]);
        });
    }
}
