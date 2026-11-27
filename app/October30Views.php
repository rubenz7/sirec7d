<?php

declare(strict_types=1);

namespace Concilio;

trait October30Views
{
    private function memberDocumentsEditor(int $id): void
    {
        echo '<section class="full member-documents"><h3>Documentos</h3><p>Agrega los documentos necesarios y asigna un nombre a cada uno. JPG, PNG o PDF, menos de 4 MB por archivo.</p>';
        if ($id) {
            foreach ($this->k->all('SELECT * FROM documentos_miembro WHERE miembro_id=? AND fecha_eliminacion IS NULL ORDER BY id', [$id]) as $d) {
                echo '<div class="row-actions"><a href="?page=file&amp;name='.self::e($d['filename']).'" target="_blank" rel="noopener">'.Icons::html('eye').' '.self::e($d['nombre']).'</a><button type="button" class="secondary danger" data-member-document-remove="'.$d['id'].'" data-member="'.$id.'" title="Eliminar documento">'.Icons::html('trash-can').'</button></div>';
            }
        }
        echo '<div data-member-documents></div><button type="button" class="secondary" data-add-member-document>'.Icons::html('plus').' Agregar documento</button></section>';
    }
    private function memberReadOnly(): void
    {
        $this->groupedMember();
    }
    private function accountActions(array $a): string
    {
        $data = array_intersect_key($a, array_flip(['id','username','nombre_completo','direccion','phone','email','cargo','role','tipo_administrador','district','active']));
        $html = '<div class="row-actions"><button type="button" class="secondary" data-account-view="'.self::e(Kernel::json($data)).'">'.Icons::html('eye').' Ver</button>';
        if ($this->u['role'] === 'superadmin') {
            $html .= '<a class="button secondary" href="'.self::e($this->url('users', ['edit' => $a['id']])).'">'.Icons::html('pen-to-square').' Editar</a><button type="button" class="secondary" data-account-remove="'.$a['id'].'" data-account-name="'.self::e($a['username']).'" '.((int)$a['id'] === (int)$this->u['id'] ? 'disabled title="No puedes eliminar tu propia cuenta"' : '').'>'.Icons::html('trash-can').' Eliminar</button>';
        }
        return$html.'</div>';
    }
}
