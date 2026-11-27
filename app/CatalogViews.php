<?php

declare(strict_types=1);

namespace Concilio;

trait CatalogViews
{
    public function catalogResults(string $kind): array
    {
        $data = (new CatalogSearch($this->k))->listing($this->u, $kind, $this->edition, $_GET);
        $rows = [];
        foreach ($data['rows'] as $r) {
            $id = (int)$r['id'];
            $name = $kind === 'areas' ? $r['nombre'] : $r['first_name'].' '.$r['last_name'];
            if ($kind === 'guests' && !$id) {
                $memberId = (int)($r['miembro_catalogo_id'] ?? 0);
                $view = $memberId ? '<a class="button secondary action-button" href="'.self::e($this->url('member_view', ['id' => $memberId])).'">'.Icons::html('eye').' Ver historial</a>' : '';
                $rows[] = [self::e($r['clave_personal'] ?? ''),self::e($name),self::e($r['country_name']),'Sin inscripción en esta edición',$view];
                continue;
            }
            $edit = '<a class="button secondary action-button" href="'.self::e($this->url($kind, ['edit' => $id])).'">'.Icons::html('pen-to-square').' Editar</a>';
            $remove = '<button type="button" class="secondary action-button" data-catalog-delete="'.$id.'" data-catalog-kind="'.$kind.'" data-record-name="'.self::e($name).'" data-restore="'.(!empty($_GET['archived']) ? '1' : '0').'">'.Icons::html('trash-can').' Eliminar</button>';
            if ($kind === 'areas') {
                $rows[] = [self::e($name),self::e($r['description']),$r['active'] ? 'Activa' : 'Inactiva','<div class="row-actions">'.$edit.$remove.'</div>'];
                continue;
            }
            $key = (string)($r['clave_personal'] ?? '');
            $qr = '<a class="'.(Badges::exists($key) ? 'green' : 'red').'" href="?page=qr&amp;id='.$id.'" title="Ver QR">'.Icons::html('qrcode').'</a> '.self::e($key);
            $photo = '<span class="'.($r['photo'] ? 'green' : 'red').'">'.Icons::html('image').'</span> '.self::e($name);
            $view = '<a class="button secondary action-button" href="'.self::e($this->url('registration', ['id' => $id])).'">'.Icons::html('eye').' Ver expediente</a>';
            if ($kind === 'personnel' && !empty($_GET['archived'])) {
                $remove = '<button type="button" class="secondary action-button" data-catalog-delete="'.$id.'" data-catalog-kind="personnel" data-record-name="'.self::e($name).'" data-restore="1">'.Icons::html('rotate-left').' Restaurar</button>';
            }
            $rows[] = $kind === 'personnel' ? [$qr,$photo,self::e($r['area']),'<div class="row-actions entity-actions">'.$view.$edit.$remove.'</div>'] : [$qr,$photo,self::e($r['country_name']),$this->stateTag($r['status']),'<div class="row-actions entity-actions">'.$view.$edit.$remove.'</div>'];
        }
        ob_start();
        $this->table($kind === 'areas' ? ['Área','Descripción','Estado','Acciones'] : ($kind === 'personnel' ? ['QR / clave','Nombre / fotografía','Área','Acciones'] : ['QR / clave','Nombre','País','Estado','Acciones']), $rows, false);
        $data['html'] = ob_get_clean();
        unset($data['rows']);
        return$data;
    }
    private function catalogPanel(string $kind): void
    {
        $data = $this->catalogResults($kind);
        echo '<section class="card" data-catalog="'.$kind.'" data-edition="'.$this->edition.'" data-archived="'.(!empty($_GET['archived']) ? '1' : '0').'"><form class="filter-line" data-catalog-search><label>'.($kind === 'areas' ? 'Buscar área o función' : 'Buscar por clave o nombre').'<input type="search" name="q" value="'.self::e($_GET['q'] ?? '').'" autocomplete="off"></label><button type="submit" class="secondary">'.Icons::html('magnifying-glass').' Buscar</button></form><div class="list-summary"><strong data-catalog-total>Total de registros: '.$data['total'].'</strong></div><div data-catalog-results>'.$data['html'].'</div><nav class="pagination" data-catalog-pages data-page="'.$data['page'].'" data-pages="'.$data['pages'].'"></nav><p class="notice error" data-catalog-error role="alert" hidden></p></section>';
    }
    private function trashPage(): void
    {
        $service = new TrashBin($this->k);
        if ($this->u['role'] === 'superadmin') {
            $service->expire(1000);
        }$items = $service->listing($this->u);
        $this->start('Papelera', 'Miembros e inscripciones · recuperación durante 30 días.');
        echo '<section class="card"><p>Abre el historial para consultar el registro. Al restaurar una inscripción, el asiento liberado deberá asignarse otra vez. La eliminación definitiva impide recuperar el registro; se conservan pagos, votos y auditoría.</p>';
        $rows = [];
        foreach ($items as $item) {
            $expired = strtotime($item['vence_el'].' UTC') <= time();
            $view = $item['kind'] === 'miembro' ? 'member_view' : 'registration';
            $actions = '<a class="button secondary action-button" href="'.self::e($this->url($view, ['id' => $item['objeto_id']])).'">'.Icons::html('eye').' Historial</a><button class="secondary action-button" type="button" data-trash-action="restore" data-trash-id="'.$item['id'].'" '.($expired ? 'disabled' : '').'>'.Icons::html('rotate-left').' Restaurar</button>';
            if ($this->u['role'] === 'superadmin') {
                $actions .= '<button class="secondary action-button" type="button" data-trash-action="purge" data-trash-id="'.$item['id'].'">'.Icons::html('trash-can').' Eliminar definitivamente</button>';
            }
            $rows[] = [self::e($item['kind'] === 'miembro' ? 'Miembro' : 'Inscripción'),self::e($item['com']),self::e($item['first_name'].' '.$item['last_name']),self::e($item['edition_title'] ?? 'Directorio'),self::e(Refinements::local($item['eliminado_el'])),self::e(Refinements::local($item['vence_el'])),'<div class="row-actions">'.$actions.'</div>'];
        }
        $this->table(['Tipo','Clave','Nombre','Edición','Eliminado','Se elimina definitivamente','Acciones'], $rows);
        echo '</section>';
        $this->end();
    }
}
