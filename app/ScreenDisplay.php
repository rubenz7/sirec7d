<?php

declare(strict_types=1);

namespace Concilio;

/** Edition-wide presentation channel. It publishes no ballot identities or contact details. */
final class ScreenDisplay
{
    public function __construct(private Kernel $k)
    {
    }
    public function channel(int $edition): array
    {
        Kernel::require($this->k->one('SELECT id FROM editions WHERE id=?', [$edition]) !== null, 'Edición no encontrada.', 404);
        $this->k->run('INSERT IGNORE INTO pantallas_edicion(edicion_id,token_publico) VALUES(?,?)', [$edition,bin2hex(random_bytes(24))]);
        return $this->k->one('SELECT * FROM pantallas_edicion WHERE edicion_id=?', [$edition]);
    }
    private function authorized(int $edition, string $token): array
    {
        $row = $this->k->one('SELECT * FROM pantallas_edicion WHERE edicion_id=?', [$edition]);
        Kernel::require($row !== null && $token !== '' && hash_equals($row['public_token'], $token), 'Pantalla no autorizada.', 403);
        return $row;
    }
    public function console(array $u, int $election): array
    {
        $electoral = new Elections($this->k);
        $e = $electoral->access($u, $election);
        $channel = $this->channel((int)$e['edition_id']);
        $state = $electoral->state($election, $u);
        $shown = $this->publicState((int)$e['edition_id'], $channel['public_token']);
        return ['state' => $state,'display' => ['mode' => $shown['mode'],'election_id' => $channel['election_id'],'round_id' => $channel['round_id'],'candidate_id' => $channel['candidate_id'],'revision' => (int)$channel['revision']],
            'viewer_url' => '?page=screen&edition='.$e['edition_id'].'&token='.$channel['public_token'],'edition_id' => (int)$e['edition_id']];
    }
    public function command(array $u, int $edition, int $election, string $mode, ?int $candidate = null, ?int $expected = null): array
    {
        Auth::demand($u, 'elections');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        Kernel::require(in_array($mode, ['logo','acceso','candidatos','candidato','participacion','resultados'], true), 'Vista de pantalla inválida.');
        $electoral = new Elections($this->k);
        $electoral->expire();
        $event = (new Events($this->k))->edition($edition);
        Kernel::require($mode === 'logo' || $event['estado_evento'] !== 'cancelado', 'La edición está cancelada.');
        if (!in_array($mode, ['logo','acceso'], true)) {
            $e = $electoral->access($u, $election);
            Kernel::require((int)$e['edition_id'] === $edition && $e['status'] !== 'archived', 'Elección ajena o archivada.', 403);
        }
        $this->channel($edition);
        return $this->k->tx(function () use ($u, $edition, $election, $mode, $candidate, $expected) {
            $standalone = in_array($mode, ['logo','acceso'], true);
            $locked = !$standalone ? $this->k->one('SELECT id,public_enabled,status,edition_id FROM elections WHERE id=? FOR UPDATE', [$election]) : null;
            Kernel::require($standalone || $locked && $locked['status'] !== 'archived' && (int)$locked['edition_id'] === $edition, 'La elección ya no está disponible para esta pantalla.', 409);
            $ch = $this->k->one('SELECT * FROM pantallas_edicion WHERE edicion_id=? FOR UPDATE', [$edition]);
            $r = $standalone ? null : $this->k->one('SELECT * FROM rounds WHERE election_id=? ORDER BY number DESC LIMIT 1 FOR UPDATE', [$election]);
            if (in_array($mode, ['participacion','resultados'], true)) {
                Kernel::require($r !== null, 'Inicia una ronda antes de mostrar votaciones o resultados.');
            }
            if ($mode === 'resultados') {
                Kernel::require($r['status'] === 'closed', 'Los resultados sólo se pueden mostrar después del cierre de la ronda.', 409);
            }
            $cid = null;
            if ($mode === 'candidato') {
                $ids = $r ? array_column(json_decode($r['candidates_snapshot'], true), 'id') : array_column($this->k->all('SELECT id FROM candidates WHERE election_id=? AND active=1', [$election]), 'id');
                Kernel::require(in_array($candidate, array_map('intval', $ids), true), 'Candidato ajeno a esta ronda.');
                $cid = $candidate;
            }
            $eid = $standalone ? null : $election;
            $rid = $r ? (int)$r['id'] : null;
            if (($standalone || $locked['public_enabled']) && $ch['modo'] === $mode && (int)$ch['election_id'] === (int)$eid && (int)$ch['round_id'] === (int)$rid && (int)$ch['candidate_id'] === (int)$cid) {
                return ['revision' => (int)$ch['revision']];
            }
            Kernel::require($expected === null || $expected === (int)$ch['revision'], 'Otro administrador cambió la pantalla. Actualiza el control antes de continuar.', 409);
            if ($eid) {
                $this->k->run('UPDATE elections SET public_enabled=1 WHERE id=?', [$eid]);
            }
            $this->k->run('UPDATE pantallas_edicion SET eleccion_id=?,ronda_id=?,candidatura_id=?,modo=?,revision=revision+1,actualizado_por=?,actualizado_el=UTC_TIMESTAMP() WHERE edicion_id=?', [$eid,$rid,$cid,$mode,$u['id'],$edition]);
            $this->k->audit((int)$u['id'], 'screen.publish', 'edition:'.$edition, ['election' => $eid,'round' => $rid,'candidate' => $cid,'mode' => $mode]);
            return ['revision' => (int)$ch['revision'] + 1];
        });
    }
    private function participation(int $edition, int $round): array
    {
        $rows = $this->k->all("SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v.snapshot,'$.first_name')),p.first_name) first_name,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(v.snapshot,'$.last_name')),p.last_name) last_name,v.account_id IS NOT NULL eligible,v.voted_at IS NOT NULL voted FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN round_voters v ON v.registration_id=r.id AND v.round_id=? WHERE r.edition_id=? AND r.participant_type='conciliar' AND ((r.status<>'cancelled' AND r.eliminado_definitivo_el IS NULL) OR v.account_id IS NOT NULL) ORDER BY last_name COLLATE utf8mb4_es_0900_ai_ci ASC,first_name COLLATE utf8mb4_es_0900_ai_ci ASC,r.id ASC", [$round,$edition]);
        foreach ($rows as &$row) {
            $row['eligible'] = (bool)$row['eligible'];
            $row['voted'] = (bool)$row['voted'];
        }unset($row);
        return $rows;
    }
    public function publicState(int $edition, string $token): array
    {
        $ch = $this->authorized($edition, $token);
        $event = (new Events($this->k))->edition($edition);
        $out = ['mode' => 'logo','revision' => (int)$ch['revision'],'edition' => ['id' => $edition,'title' => $event['title'],'slogan' => $event['slogan'],'logo' => $event['settings']['logo'] ?? null,'all_style' => $event['settings']['presentation_all_style'] ?? '1','single_style' => $event['settings']['presentation_single_style'] ?? '1'],'election' => null,'participation' => []];
        if ($ch['modo'] === 'acceso' && $event['estado_evento'] !== 'cancelado') {
            $out['mode'] = 'acceso';
            return $out;
        }
        if ($ch['modo'] === 'logo' || !$ch['election_id'] || $event['estado_evento'] === 'cancelado') {
            return $out;
        }
        $e = $this->k->one("SELECT * FROM elections WHERE id=? AND edition_id=? AND public_enabled=1 AND status<>'archived'", [$ch['election_id'],$edition]);
        if (!$e) {
            return $out;
        }
        $s = (new Elections($this->k))->state((int)$e['id'], null, $e['public_token']);
        $mode = $ch['modo'];
        if ((int)$ch['round_id'] !== (int)($s['round']['id'] ?? 0)) {
            $mode = 'candidatos';
        }
        if ($mode === 'resultados' && ($s['round']['status'] ?? '') !== 'closed') {
            $mode = 'candidatos';
        }
        $s['round']['can_vote'] = false;
        unset($s['round']['receipt']);
        if ($mode !== 'resultados') {
            $s['round']['result'] = null;
            $s['elected'] = [];
        }
        if ($mode === 'candidato') {
            $s['round']['candidates'] = array_values(array_filter($s['round']['candidates'], fn ($c) => (int)$c['id'] === (int)$ch['candidate_id']));
        }
        if ($mode === 'participacion') {
            $out['participation'] = $this->participation($edition, (int)$s['round']['id']);
            $s['round']['candidates'] = [];
        }
        $out['mode'] = $mode;
        $out['election'] = $s;
        return $out;
    }
    public function legacyState(int $election, string $token): array
    {
        $e = $this->k->one('SELECT edition_id FROM elections WHERE id=?', [$election]);
        Kernel::require($e !== null, 'Elección no disponible.', 404);
        $state = (new Elections($this->k))->state($election, null, $token);
        $ch = $this->k->one('SELECT * FROM pantallas_edicion WHERE edicion_id=?', [$e['edition_id']]);
        $published = $ch && (int)$ch['election_id'] === $election && (int)$ch['round_id'] === (int)$state['round']['id'] && $ch['modo'] === 'resultados';
        if (!$published) {
            $state['round']['result'] = null;
            $state['elected'] = [];
        }
        return $state;
    }
    public function imageAllowed(int $edition, string $token, string $file): bool
    {
        $s = $this->publicState($edition, $token);
        if ($file === $s['edition']['logo']) {
            return true;
        }
        return in_array($file, array_column($s['election']['round']['candidates'] ?? [], 'photo'), true);
    }
}
