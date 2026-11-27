<?php

declare(strict_types=1);

namespace Concilio;

final class EditionCopy
{
    private int $missing = 0;
    public function __construct(private Kernel $k)
    {
    }
    private function row(string $table, array $source, array $override = [], array $skip = ['id']): int
    {
        $data = array_diff_key(array_replace($source, $override), array_flip($skip));
        $columns = array_keys($data);
        foreach ($columns as $column) {
            Kernel::require((bool)preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/', $column), 'Columna de copia inválida.');
        }
        $this->k->run('INSERT INTO '.$table.'('.implode(',', $columns).') VALUES('.implode(',', array_fill(0, count($data), '?')).')', array_values($data));
        return$this->k->id();
    }
    private function file(?string $name, string $category): ?string
    {
        if (!$name) {
            return null;
        }$source = Storage::path($name);
        if (!is_file($source)) {
            $this->missing++;
            return$name;
        }
        $new = bin2hex(random_bytes(24)).'.'.pathinfo($name, PATHINFO_EXTENSION);
        $target = Storage::directory($category).'/'.$new;
        Kernel::require(copy($source, $target) && hash_equals(hash_file('sha256', $source), hash_file('sha256', $target)), 'No se pudo verificar una copia de archivo.');
        $this->k->onRollback(static function () use ($target) {
            if (is_file($target)) {
                unlink($target);
            }
        });
        return$new;
    }
    public function create(array $u, int $source, string $title = ''): int
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador puede crear la copia extraordinaria.', 403);
        return$this->k->tx(function () use ($u, $source, $title) {
            $e = $this->k->one('SELECT * FROM editions WHERE id=? FOR UPDATE', [$source]);
            Kernel::require($e !== null && $e['estado_evento'] === 'cancelado', 'Cancela la edición ordinaria antes de crear su copia extraordinaria.');
            $prior = $this->k->one('SELECT id FROM editions WHERE edicion_origen_id=?', [$source]);
            if ($prior) {
                return(int)$prior['id'];
            }
            Kernel::require(!$this->k->one("SELECT r.id FROM rounds r JOIN elections el ON el.id=r.election_id WHERE el.edition_id=? AND r.status='open'", [$source]), 'La edición conserva una ronda abierta.');
            $target = $this->row('editions', $e, ['title' => mb_substr(trim($title) ?: $e['title'].' — Extraordinario', 0, 190),'kind' => 'extraordinario','estado_evento' => 'programado','edicion_origen_id' => $source,'created_by' => $u['id'],'created_at' => gmdate('Y-m-d H:i:s')]);
            $registrations = [];
            $seats = [];
            $services = [];
            $elections = [];
            $counts = ['registrations' => 0,'payments' => 0,'documents' => 0,'attendance' => 0,'meals' => 0];
            foreach ($this->k->all('SELECT * FROM registrations WHERE edition_id=? ORDER BY id', [$source]) as $r) {
                $id = $this->row('registrations', $r, ['edition_id' => $target,'inscripcion_origen_id' => $r['id'],'qr_token' => bin2hex(random_bytes(24))]);
                $registrations[(int)$r['id']] = $id;
                $counts['registrations']++;
            }
            foreach ($this->k->all('SELECT * FROM seats WHERE edition_id=? ORDER BY id', [$source]) as $s) {
                $seats[(int)$s['id']] = $this->row('seats', $s, ['edition_id' => $target]);
            }
            foreach ($this->k->all('SELECT * FROM mesas_evento WHERE edicion_id=?', [$source]) as $row) {
                $this->row('mesas_evento', $row, ['edition_id' => $target]);
            }
            foreach ($this->k->all('SELECT * FROM posiciones_mesa WHERE edicion_id=?', [$source]) as $row) {
                $this->row('posiciones_mesa', $row, ['edition_id' => $target]);
            }
            foreach ($this->k->all('SELECT * FROM meal_services WHERE edition_id=? ORDER BY id', [$source]) as $s) {
                $services[(int)$s['id']] = $this->row('meal_services', $s, ['edition_id' => $target]);
            }
            foreach ($registrations as $old => $new) {
                foreach ($this->k->all('SELECT * FROM payments WHERE registration_id=? ORDER BY id', [$old]) as $p) {
                    $p['receipt'] = $this->file($p['receipt'], 'comprobantes');
                    $this->row('payments', $p, ['registration_id' => $new,'pago_origen_id' => $p['id']]);
                    $counts['payments']++;
                }
                foreach ($this->k->all('SELECT * FROM registration_documents WHERE registration_id=? ORDER BY id', [$old]) as $d) {
                    $d['filename'] = $this->file($d['filename'], DocumentRules::category($d['kind']));
                    $this->row('registration_documents', $d, ['registration_id' => $new], ['id','tipo_activo']);
                    $counts['documents']++;
                }
                foreach ($this->k->all('SELECT * FROM registration_reviews WHERE registration_id=?', [$old]) as $v) {
                    $this->row('registration_reviews', $v, ['registration_id' => $new]);
                }
                foreach ($this->k->all('SELECT * FROM seat_assignments WHERE registration_id=?', [$old]) as $a) {
                    $this->row('seat_assignments', $a, ['registration_id' => $new,'edition_id' => $target,'seat_id' => $seats[(int)$a['seat_id']]]);
                }
                foreach ($this->k->all('SELECT * FROM attendance WHERE registration_id=?', [$old]) as $a) {
                    $this->row('attendance', $a, ['registration_id' => $new]);
                    $counts['attendance']++;
                }
                foreach ($this->k->all('SELECT * FROM meal_claims WHERE registration_id=?', [$old]) as $a) {
                    $this->row('meal_claims', $a, ['registration_id' => $new,'edition_id' => $target,'service_id' => $services[(int)$a['service_id']]]);
                    $counts['meals']++;
                }
            }
            // Processes restart as drafts; historical ballots, awards and snapshots stay in their original edition.
            foreach ($this->k->all("SELECT * FROM elections WHERE edition_id=? AND status<>'archived' ORDER BY id", [$source]) as $el) {
                $rules = json_decode($el['rules'], true);
                $rules['approved'] = false;
                $rules['attendance_date'] = null;
                $rules['attendance_policy'] = 'opening_day';
                $elections[(int)$el['id']] = $this->row('elections', $el, ['edition_id' => $target,'status' => 'draft','rules' => Kernel::json($rules),'public_token' => bin2hex(random_bytes(24)),'public_enabled' => 0,'created_by' => $u['id'],'created_at' => gmdate('Y-m-d H:i:s')]);
            }
            foreach ($elections as $old => $new) {
                $current = $this->k->one('SELECT rules FROM elections WHERE id=?', [$new]);
                $rules = json_decode($current['rules'], true);
                $rules['source_election'] = empty($rules['source_election']) ? null : ($elections[(int)$rules['source_election']] ?? null);
                $this->k->run('UPDATE elections SET rules=? WHERE id=?', [Kernel::json($rules),$new]);
                foreach ($this->k->all('SELECT * FROM candidates WHERE election_id=?', [$old]) as $c) {
                    $this->row('candidates', $c, ['election_id' => $new]);
                }
            }
            $report = ['source' => $source,'target' => $target,'copied' => $counts,'missing_files' => $this->missing];
            $this->k->run('INSERT INTO historial_edicion(edicion_id,accion,datos,cuenta_id) VALUES(?,?,?,?)', [$target,'copia_extraordinaria',Kernel::json($report),$u['id']]);
            $this->k->audit((int)$u['id'], 'edition.clone', 'edition:'.$target, $report);
            return$target;
        });
    }
}
