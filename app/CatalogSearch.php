<?php

declare(strict_types=1);

namespace Concilio;

final class CatalogSearch
{
    public function __construct(private Kernel $k)
    {
    }
    public function listing(array $u, string $kind, int $edition, array $d): array
    {
        Auth::demand($u, 'registrations');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        Kernel::require(in_array($kind, ['personnel','guests','areas'], true), 'Catálogo inválido.');
        $q = mb_substr(trim((string)($d['q'] ?? '')), 0, 100);
        $params = [];
        if ($kind === 'areas') {
            $base = ' FROM areas_personal a';
            $where = 'a.fecha_eliminacion IS NULL';
            if ($q !== '') {
                $where .= ' AND (a.nombre LIKE ? OR a.descripcion LIKE ?)';
                array_push($params, '%'.$q.'%', '%'.$q.'%');
            }$select = 'a.*';
            $order = 'a.nombre,a.id';
        } elseif ($kind === 'guests') {
            $base = ' FROM persons p LEFT JOIN registrations r ON r.person_id=p.id AND r.edition_id=? LEFT JOIN members m ON m.person_id=p.id LEFT JOIN areas_personal a ON a.id=r.area_personal_id';
            $params[] = $edition;
            $where = "p.tipo_persona='invitado' AND ((r.id IS NOT NULL AND r.eliminado_definitivo_el IS NULL AND r.status<>'cancelled') OR (r.id IS NULL AND p.country='ZZ'))";
            if ($q !== '') {
                $where .= " AND (COALESCE(m.com,p.clave_personal) LIKE ? OR CONCAT_WS(' ',p.first_name,p.last_name) LIKE ?)";
                array_push($params, '%'.$q.'%', '%'.$q.'%');
            }
            $select = 'r.id,r.status,m.id miembro_catalogo_id,COALESCE(m.com,p.clave_personal) clave_personal,p.first_name,p.last_name,p.photo,p.country_name,a.nombre area';
            $order = 'r.created_at DESC,p.last_name,p.id';
        } else {
            $base = ' FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id LEFT JOIN areas_personal a ON a.id=r.area_personal_id';
            $where = 'r.edition_id=? AND r.eliminado_definitivo_el IS NULL';
            $params[] = $edition;
            if ($kind === 'personnel') {
                $where .= " AND r.participant_type='staff' AND r.status".(!empty($d['archived']) ? "='cancelled'" : "<>'cancelled'");
            } else {
                $where .= " AND p.tipo_persona='invitado' AND r.status<>'cancelled'";
            }
            if ($q !== '') {
                $where .= " AND (COALESCE(m.com,p.clave_personal) LIKE ? OR CONCAT_WS(' ',p.first_name,p.last_name) LIKE ?)";
                array_push($params, '%'.$q.'%', '%'.$q.'%');
            }$select = 'r.id,r.status,COALESCE(m.com,p.clave_personal) clave_personal,p.first_name,p.last_name,p.photo,p.country_name,a.nombre area';
            $order = 'r.created_at DESC,r.id DESC';
        }
        $total = (int)$this->k->one('SELECT COUNT(*) n'.$base.' WHERE '.$where, $params)['n'];
        $pages = max(1, (int)ceil($total / 25));
        $page = max(1, min($pages, (int)($d['list_page'] ?? 1)));
        return['rows' => $this->k->all('SELECT '.$select.$base.' WHERE '.$where.' ORDER BY '.$order.' LIMIT 25 OFFSET '.(($page - 1) * 25), $params),'total' => $total,'page' => $page,'pages' => $pages];
    }
    public function removeArea(array $u, int $id): void
    {
        Auth::demand($u, 'registrations');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $this->k->tx(function () use ($u, $id) {
            $a = $this->k->one('SELECT * FROM areas_personal WHERE id=? AND fecha_eliminacion IS NULL FOR UPDATE', [$id]);
            Kernel::require($a !== null, 'Área no encontrada.', 404);
            $this->k->run('UPDATE areas_personal SET activo=0,fecha_eliminacion=UTC_TIMESTAMP() WHERE id=?', [$id]);
            $this->k->audit((int)$u['id'], 'area.remove', 'area:'.$id, ['name' => $a['nombre'],'historical_assignments_preserved' => true]);
        });
    }
}
