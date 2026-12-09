<?php

declare(strict_types=1);

namespace Concilio;

trait ScreenViews
{
    private function audienceLink(int $edition): void
    {
        $channel = (new ScreenDisplay($this->k))->channel($edition);
        echo '<a class="button secondary" href="?page=screen&amp;edition='.$edition.'&amp;token='.self::e($channel['public_token']).'" target="_blank" rel="noopener">'.Icons::html('display').' Pantalla de conciliares</a>';
    }
    private function screenPage(): void
    {
        $this->renderAudience($this->edition, (string)($_GET['token'] ?? ''));
    }
    private function renderAudience(int $edition, string $token): void
    {
        $state = (new ScreenDisplay($this->k))->publicState($edition, $token);
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pantalla · '.self::e($state['edition']['title']).'</title><link rel="stylesheet" href="assets/vendor/fontawesome/css/all.min.css"><link rel="stylesheet" href="assets/pantalla-20261103.css?v=20261209-2"><link rel="stylesheet" href="assets/conciliares-diseno-20261118.css?v=1"><script src="assets/pantalla-20261103.js?v=20261209-2" defer></script></head><body class="audience-page"><main id="audience-screen" data-edition="'.$edition.'" data-token="'.self::e($token).'" aria-live="polite"><p class="viewer-loading">Cargando pantalla del Concilio…</p></main></body></html>';
    }
    private function presentationScreen(string $page): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $display = new ScreenDisplay($this->k);
        if ($page === 'projection') {
            $display->legacyState($id, (string)($_GET['token'] ?? ''));
            $e = $this->k->one('SELECT edition_id FROM elections WHERE id=?', [$id]);
            $ch = $display->channel((int)$e['edition_id']);
            $this->renderAudience((int)$e['edition_id'], $ch['public_token']);
            return;
        }
        $data = $display->console($this->u, $id);
        $this->edition = $data['edition_id'];
        $this->event = $this->c->events->edition($this->edition);
        $this->start($data['state']['title'], 'Control administrativo · las selecciones se reflejan en la pantalla independiente de conciliares.');
        echo '<section id="presentation-console" class="card" data-election="'.$id.'" data-edition="'.$data['edition_id'].'"><p>Cargando control de presentación…</p></section>';
        $this->end();
    }
}
