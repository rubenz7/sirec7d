<?php

declare(strict_types=1);

namespace Concilio;

trait RefinementViews
{
    private function stateTag(string $state): string
    {
        return '<strong class="state state-'.self::e($state).'">'.self::status($state).'</strong>';
    }
    private function modernOverview(): void
    {
        Kernel::require($this->u['role'] !== 'user', 'Usa Mi participación.', 403);
        $this->start('Vista general');
        if (!$this->event) {
            echo '<section class="card"><h2>Configura una nueva edición</h2>';
            $this->link('settings', 'Crear edición', ['new' => 1]);
            echo '</section>';
            $this->end();
            return;
        }
        [$scope,$params] = Auth::scope($this->u, 'r');
        $params = array_merge([$this->edition], $params);
        $n = $this->reads->one('registration_stats', $params);
        $cancelled = (int)$this->k->one("SELECT COUNT(*) n FROM registrations r WHERE r.edition_id=? AND r.participant_type='conciliar' AND r.status='cancelled'".$scope, $params)['n'];
        echo '<section class="overview-hero"><div><span class="eyebrow">SIREC 7D · CONTROL DEL EVENTO</span><h2>'.self::e($this->event['title']).'</h2><p>'.self::e($this->event['slogan']).'</p><span class="event-date">'.self::e(date('d/m/Y', strtotime($this->event['starts_on'])).' — '.date('d/m/Y', strtotime($this->event['ends_on']))).'</span></div></section><div class="overview-stats">';
        foreach ([['Inscripciones',$n['total'],'users','blue'],['Aprobados',$n['approved'],'circle-check','green'],['En proceso',$n['in_progress'],'hourglass-half','amber'],['Pendientes',$n['pending'],'clipboard-list','coral'],['Cancelados',$cancelled,'ban','purple']] as [$label,$number,$icon,$color]) {
            echo '<article class="metric metric-'.$color.'"><i class="fa-solid fa-'.$icon.'" aria-hidden="true"></i><div><span>'.$label.'</span><strong>'.$number.'</strong></div></article>';
        }
        if (($this->event['settings']['show_income'] ?? true) && (Auth::can($this->u, 'secretariat') || Auth::can($this->u, 'treasury'))) {
            $income = $this->reads->one('payment_stats', $params);
            echo '<article class="metric metric-teal"><i class="fa-solid fa-coins" aria-hidden="true"></i><div><span>Ingresos confirmados</span><strong>$'.number_format($income['n'] / 100, 2).'</strong></div></article>';
        }
        echo '</div><section class="card overview-grades"><div class="overview-section-heading"><div><span class="overview-kicker">DIRECTORIO DEL EVENTO</span><h2>Participación por grado</h2><p>Consulta los registros por tipo de participante</p></div></div><div class="summary-chips">';
        $grades = $this->k->all("SELECT CASE WHEN r.country<>'MX' OR p.tipo_persona='invitado' THEN 'invitado' ELSE r.grade END grade,COUNT(*) total FROM registrations r JOIN persons p ON p.id=r.person_id WHERE r.edition_id=? AND r.participant_type='conciliar' AND r.status<>'cancelled'".$scope.' GROUP BY 1', $params);
        $counts = array_column($grades, 'total', 'grade');
        foreach (['ministro' => 'Ministros','diacono' => 'Diáconos','obrero' => 'Obreros','misionero' => 'Misioneros','invitado' => 'Invitados'] as $grade => $label) {
            echo '<a href="'.self::e($this->url('registrations', ['grade' => $grade])).'"><span>'.$label.':</span> <strong>'.($counts[$grade] ?? 0).'</strong></a>';
        }
        $districts = $this->k->all("SELECT r.district,COUNT(*) total FROM registrations r JOIN persons p ON p.id=r.person_id WHERE r.edition_id=? AND r.country='MX' AND p.tipo_persona<>'invitado' AND r.participant_type='conciliar' AND r.status<>'cancelled'".$scope.' GROUP BY r.district', $params);
        $districtCounts = array_column($districts, 'total', 'district');
        if ($this->u['district'] === null) {
            $districtCounts['invitados'] = (int)($counts['invitado'] ?? 0);
        }
        $max = max(1, ...array_values($districtCounts));
        echo '</div></section><section class="card district-card"><div class="section-heading"><div><span class="overview-kicker">DISTRIBUCIÓN TERRITORIAL</span><h2>Inscritos por distrito</h2><p>Conciliares activos de esta edición</p></div><span class="district-badge">Distritos 1–7</span></div><div class="district-chart" aria-label="Inscritos por distrito">';
        for ($d = 1;$d <= Districts::MAX;$d++) {
            if ($this->u['district'] !== null && $d !== (int)$this->u['district']) {
                continue;
            }$count = (int)($districtCounts[$d] ?? 0);
            echo '<a class="chart-column" href="'.self::e($this->url('registrations', ['district' => $d])).'" aria-label="Distrito '.$d.': '.$count.' inscritos"><span class="chart-plot"><strong class="chart-count">'.$count.'</strong><span class="chart-bar chart-height-'.max(2, round($count * 175 / $max)).'"></span></span><span class="district-caption"><small>Distrito</small><strong>'.$d.'</strong></span></a>';
        }
        if ($this->u['district'] === null) {
            $count = (int)$districtCounts['invitados'];
            echo '<a class="chart-column" href="'.self::e($this->url('registrations', ['grade' => 'invitado'])).'" aria-label="Invitados: '.$count.' inscritos"><span class="chart-plot"><strong class="chart-count">'.$count.'</strong><span class="chart-bar chart-height-'.max(2, round($count * 175 / $max)).'"></span></span><span class="district-caption"><small>Procedencia</small><strong>Invitados</strong></span></a>';
        }
        echo '</div><p class="district-note">Selecciona un distrito o invitados para consultar sus inscritos.</p></section>';
        $this->end();
    }
    private function modernRecord(): void
    {
        $this->recordOctober();
    }
    private function modernDocuments(array $r): void
    {
        $this->documentsOctober($r);
    }
    private function modernReviews(array $r): void
    {
        $this->reviewsOctober($r);
    }

}
