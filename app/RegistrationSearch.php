<?php

declare(strict_types=1);

namespace Concilio;

final class RegistrationSearch
{
    public function __construct(private Kernel $k)
    {
    }
    public function list(array $u, int $edition, array $d): array
    {
        Auth::demand($u, 'registrations');
        [$scope,$params] = Auth::scope($u, 'r');
        $where = "r.edition_id=? AND r.participant_type='conciliar' AND r.eliminado_definitivo_el IS NULL".$scope;
        $params = array_merge([$edition], $params);
        $guest = "(p.tipo_persona='invitado' OR r.country<>'MX')";
        $grade = (string)($d['grade'] ?? '');
        if ($grade === 'invitado') {
            $where .= ' AND '.$guest;
        } elseif (in_array($grade, ['ministro','diacono','obrero','misionero'], true)) {
            $where .= ' AND r.grade=? AND NOT '.$guest;
            $params[] = $grade;
        }
        if (!empty($d['district'])) {
            $where .= ' AND r.district=?';
            $params[] = (int)$d['district'];
        }
        $kind = $d['participation_kind'] ?? '';
        if ($kind === 'guest') {
            $where .= ' AND '.$guest;
        } elseif ($kind === 'courtesy') {
            $where .= ' AND r.courtesy=1 AND NOT '.$guest;
        } elseif ($kind === 'general') {
            $where .= ' AND r.courtesy=0 AND NOT '.$guest;
        }
        $q = mb_substr(trim((string)($d['q'] ?? '')), 0, 100);
        if ($q !== '') {
            $where .= " AND (COALESCE(m.com,p.clave_personal) LIKE ? OR CONCAT_WS(' ',p.first_name,p.last_name) LIKE ?)";
            array_push($params, '%'.$q.'%', '%'.$q.'%');
        }
        $base = ' FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id';
        $total = (int)$this->k->one('SELECT COUNT(*) n'.$base.' WHERE '.$where, $params)['n'];
        $size = in_array((int)($d['page_size'] ?? 25), [25,50,100], true) ? (int)($d['page_size'] ?? 25) : 25;
        $pages = max(1, (int)ceil($total / $size));
        $page = max(1, min($pages, (int)($d['list_page'] ?? 1)));
        $offset = ($page - 1) * $size;
        $sql = "SELECT r.*,p.first_name,p.last_name,p.photo,p.country_name,p.tipo_persona,COALESCE(m.com,p.clave_personal) com,(SELECT COUNT(*) FROM registration_reviews v WHERE v.registration_id=r.id AND v.approved=1) reviewed_count,(SELECT COALESCE(SUM(amount_cents),0) FROM payments pay WHERE pay.registration_id=r.id AND pay.status='confirmed' AND pay.fecha_eliminacion IS NULL) paid_total,(SELECT COUNT(*) FROM payments pay WHERE pay.registration_id=r.id AND pay.status='confirmed' AND pay.fecha_eliminacion IS NULL) paid_count,s.table_label,s.label".$base.' LEFT JOIN seat_assignments a ON a.registration_id=r.id LEFT JOIN seats s ON s.id=a.seat_id WHERE '.$where.' ORDER BY r.created_at DESC,r.id DESC LIMIT '.$size.' OFFSET '.$offset;
        return ['rows' => $this->k->all($sql, $params),'total' => $total,'page' => $page,'pages' => $pages,'page_size' => $size];
    }
}
