<?php

declare(strict_types=1);

namespace Concilio;

final class ReadModel
{
    private const QUERIES = array(
     'edition_exists' => 'SELECT id FROM editions WHERE id=?',
     'edition_menu' => 'SELECT id,title FROM editions ORDER BY starts_on DESC',
     'registration_documents' => 'SELECT * FROM registration_documents WHERE registration_id=? AND fecha_eliminacion IS NULL ORDER BY id DESC',
     'registration_reviews' => 'SELECT * FROM registration_reviews WHERE registration_id=?',
     'assigned_seat' => 'SELECT s.table_label,s.label FROM seat_assignments a JOIN seats s ON s.id=a.seat_id WHERE a.registration_id=?',
     'confirmed_payments' => 'SELECT * FROM payments WHERE registration_id=? AND status=\'confirmed\' AND fecha_eliminacion IS NULL',
     'registration_report' => 'SELECT r.id,r.status,r.participant_type,r.grade,r.district,r.country,p.country_name,p.first_name,p.last_name,(SELECT COUNT(*) FROM attendance a WHERE a.registration_id=r.id) attendance,(SELECT COUNT(*) FROM meal_claims c WHERE c.registration_id=r.id) meals,(SELECT COALESCE(SUM(amount_cents),0) FROM payments pay WHERE pay.registration_id=r.id AND pay.status=\'confirmed\' AND pay.fecha_eliminacion IS NULL) paid FROM registrations r JOIN persons p ON p.id=r.person_id WHERE r.edition_id=?@scope ORDER BY p.last_name',
     'seat_catalog' => 'SELECT id,table_label,label,disabled FROM seats WHERE edition_id=? ORDER BY id',
     'person_picker' => 'SELECT p.id,p.first_name,p.last_name,m.com FROM persons p LEFT JOIN members m ON m.person_id=p.id WHERE 1=1@scope ORDER BY p.last_name',
     'election_origins' => 'SELECT e.id,CONCAT(p.title,\' · \',e.title,\' (#\',e.id,\')\') title FROM elections e JOIN positions p ON p.id=e.position_id WHERE e.edition_id=? AND e.id<>? AND e.status<>\'archived\' ORDER BY e.id DESC',
     'edition_cards' => 'SELECT * FROM editions ORDER BY starts_on DESC',
     'registration_stats' => 'SELECT COUNT(*) total,COALESCE(SUM(v.reviews=2),0) approved,COALESCE(SUM(v.reviews=1),0) in_progress,COALESCE(SUM(COALESCE(v.reviews,0)=0),0) pending FROM registrations r LEFT JOIN (SELECT registration_id,COUNT(DISTINCT area) reviews FROM registration_reviews WHERE approved=1 GROUP BY registration_id) v ON v.registration_id=r.id WHERE r.edition_id=? AND r.participant_type=\'conciliar\' AND r.status<>\'cancelled\'@scope',
     'attendance_today' => 'SELECT COUNT(*) n FROM attendance a JOIN registrations r ON r.id=a.registration_id WHERE r.edition_id=?@scope AND attended_on=CURRENT_DATE()',
     'payment_stats' => 'SELECT COALESCE(SUM(amount_cents),0) n FROM payments pay JOIN registrations r ON r.id=pay.registration_id WHERE r.edition_id=?@scope AND pay.status=\'confirmed\' AND pay.fecha_eliminacion IS NULL',
     'latest_edition' => 'SELECT id FROM editions ORDER BY starts_on DESC LIMIT 1',
     'meal_services' => 'SELECT * FROM meal_services WHERE edition_id=? ORDER BY starts_at',
     'member_list' => 'SELECT m.*,p.first_name,p.last_name,p.country,p.country_name,p.district,p.phone,p.email,p.photo FROM members m JOIN persons p ON p.id=m.person_id WHERE p.tipo_persona=\'miembro\'@where ORDER BY p.last_name',
     'member_detail' => 'SELECT m.*,p.first_name,p.last_name,p.country,p.country_name,p.district,p.phone,p.email FROM members m JOIN persons p ON p.id=m.person_id WHERE m.id=?@scope',
     'member_qualification' => 'SELECT * FROM member_qualifications WHERE member_id=? AND active=1',
     'account_detail' => 'SELECT * FROM accounts WHERE id=?',
     'account_list' => 'SELECT id,person_id,username,role,district,active,tipo_administrador,nombre_completo,direccion,phone,email,cargo FROM accounts a WHERE fecha_eliminacion IS NULL@scope@where ORDER BY id LIMIT 5000',
     'registration_list' => 'SELECT (SELECT COALESCE(SUM(amount_cents),0) FROM payments pay WHERE pay.registration_id=r.id AND pay.status=\'confirmed\' AND pay.fecha_eliminacion IS NULL) paid_total,(SELECT COUNT(*) FROM payments pay WHERE pay.registration_id=r.id AND pay.status=\'confirmed\' AND pay.fecha_eliminacion IS NULL) paid_count,(SELECT COUNT(*) FROM registration_reviews v WHERE v.registration_id=r.id AND v.approved=1) reviewed_count,r.*,p.tipo_persona,p.first_name,p.last_name,p.photo,p.country_name,COALESCE(m.com,p.clave_personal) com,s.table_label,s.label FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id LEFT JOIN seat_assignments sa ON sa.registration_id=r.id LEFT JOIN seats s ON s.id=sa.seat_id WHERE r.edition_id=?@scope ORDER BY r.id DESC',
     'member_picker' => 'SELECT m.id,m.com,p.first_name,p.last_name,p.id pid FROM members m JOIN persons p ON p.id=m.person_id WHERE m.active=1@scope ORDER BY p.last_name',
     'registration_payments' => 'SELECT pay.*,(SELECT COUNT(*) FROM payments old WHERE old.registration_id=pay.registration_id AND old.id<=pay.id) payment_number FROM payments pay WHERE pay.registration_id=? AND pay.fecha_eliminacion IS NULL ORDER BY pay.created_at DESC,pay.id DESC',
     'registration_attendance' => 'SELECT attended_on,created_at FROM attendance WHERE registration_id=? ORDER BY attended_on',
     'registration_meals' => 'SELECT s.title,c.created_at FROM meal_claims c JOIN meal_services s ON s.id=c.service_id WHERE c.registration_id=?',
     'seat_map' => 'SELECT s.*,a.registration_id FROM seats s LEFT JOIN seat_assignments a ON a.seat_id=s.id WHERE s.edition_id=? ORDER BY CAST(table_label AS UNSIGNED),CAST(label AS UNSIGNED)',
     'meal_services_scanner' => 'SELECT * FROM meal_services WHERE edition_id=? ORDER BY starts_at',
     'position_detail' => 'SELECT * FROM positions WHERE id=?',
     'position_list' => 'SELECT * FROM positions ORDER BY title',
     'position_picker' => 'SELECT id,title FROM positions WHERE active=1 ORDER BY title',
     'election_list' => "SELECT e.*,p.title position_title FROM elections e LEFT JOIN positions p ON p.id=e.position_id WHERE e.edition_id=? AND e.status<>'archived' ORDER BY e.id DESC",
     'candidate_list' => 'SELECT c.*,m.com,m.grade,p.first_name,p.last_name,p.photo FROM candidates c JOIN members m ON m.id=c.member_id JOIN persons p ON p.id=m.person_id WHERE c.election_id=?',
     'round_list' => 'SELECT * FROM rounds WHERE election_id=? ORDER BY number DESC',
     'archive_requests' => 'SELECT id,requested_by,approved_by,reason FROM archive_approvals WHERE election_id=?',
     'person_member' => 'SELECT m.*,p.first_name,p.last_name FROM members m JOIN persons p ON p.id=m.person_id WHERE m.person_id=?',
     'person_history' => 'SELECT r.id,e.title,r.status FROM registrations r JOIN editions e ON e.id=r.edition_id WHERE r.person_id=? ORDER BY r.id DESC',
     'audit_recent' => 'SELECT l.*,c.username actor_username FROM audit_log l LEFT JOIN accounts c ON c.id=l.actor_id ORDER BY l.id DESC LIMIT 200',
);
    public function __construct(private Kernel $k, private ?array $user)
    {
    }
    public function all(string $name, array $params = []): array
    {
        Kernel::require(isset(self::QUERIES[$name]), 'Consulta de lectura desconocida.');
        $sql = self::QUERIES[$name];
        if (str_contains($sql, '@')) {
            Kernel::require($this->user !== null, 'Inicia sesión.', 401);
            $alias = match($name) {
                'account_list' => 'a','registration_report','registration_stats','attendance_today','payment_stats','registration_list' => 'r',default => 'p'
            };
            [$scope,$scopeParams] = Auth::scope($this->user, $alias);
            $where = '';
            if ($name === 'member_list') {
                $where = $scope.(count($params) > count($scopeParams) ? ' AND (m.com LIKE ? OR p.first_name LIKE ? OR p.last_name LIKE ?)' : '');
            }
            if ($name === 'account_list' && $this->user['role'] !== 'superadmin') {
                $where = " AND role='user'";
            }
            $sql = str_replace(['@scope','@where'], [$scope,$where], $sql);
        }
        if ($name === 'attendance_today') {
            $sql = str_replace('attended_on=CURRENT_DATE()', 'attended_on=?', $sql);
            $params[] = date('Y-m-d');
        }
        return $this->k->all($sql, $params);
    }
    public function one(string $name, array $params = []): ?array
    {
        return $this->all($name, $params)[0] ?? null;
    }
}
