<?php
declare(strict_types=1);
namespace Concilio;

trait PastoralViews
{
    private function directoryReview(): void
    {
        Kernel::require($this->u && $this->u['role']==='superadmin','Sólo superadministración.',403);
        $service = new PastoralDirectory($this->k);
        $history = ($_GET['estado']??'') === 'resueltas';
        $state = $history ? 'resueltas' : 'pendientes';
        $filter = ' WHERE '.PastoralDirectory::IMPORT_ISSUES.($history ? ' AND resuelto_el IS NOT NULL' : ' AND resuelto_el IS NULL');
        $types = array_column($service->rows('SELECT DISTINCT tipo FROM conflictos_migracion_directorio'.$filter.' ORDER BY tipo'),'tipo');
        $labels = [];
        $knownLabels = [
            'sicoip_com_duplicada'=>'SICOIP · COM duplicada',
            'sicoip_duplicado_descartado'=>'SICOIP · Duplicado descartado por idmb',
        ];
        foreach ($types as $type) $labels[$type] = $knownLabels[$type]??ucfirst(str_replace('_',' ',$type));
        $type = (string)($_GET['tipo']??'');
        $params = $type==='' ? [] : [$type];
        $where = $filter.($type===''?'':' AND tipo=?');
        $counts = $this->k->db->query('SELECT resuelto_el IS NOT NULL,COUNT(*) FROM conflictos_migracion_directorio WHERE '
            .PastoralDirectory::IMPORT_ISSUES.' GROUP BY 1')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $total = $type==='' ? (int)($counts[(int)$history]??0)
            : (int)$service->rows('SELECT COUNT(*) total FROM conflictos_migracion_directorio'.$where,$params)[0]['total'];
        $pages = max(1,(int)ceil($total/50));
        $page = min($pages,max(1,(int)($_GET['p']??1)));
        $this->start('Revisión de importación');
        echo '<section class="card"><h2>Incidencias ('.number_format(array_sum($counts),0,'.',',').')</h2><nav class="row-actions" aria-label="Estado de las incidencias">';
        foreach (['pendientes'=>'Pendientes ('.(int)($counts[0]??0).')','resueltas'=>'Historial de resueltas ('.(int)($counts[1]??0).')'] as $view=>$label) {
            $active = $state === $view;
            echo '<a class="button action-button'.($active?'':' secondary').'"'.($active?' aria-current="page"':'')
                .' href="'.self::e($this->url('directory_review',['estado'=>$view])).'">'.self::e($label).'</a>';
        }
        echo '</nav><form method="get" class="form-grid"><input type="hidden" name="page" value="directory_review"><input type="hidden" name="estado" value="'.$state.'">';
        $this->select('tipo','Tipo de incidencia',[''=>'Todas']+$labels,$type);
        echo '<div class="filter-action"><button class="action-button new-conciliar">'.Icons::html('filter').' Filtrar</button></div></form>';
        $rows = [];
        $order = $history ? 'resuelto_el DESC,id DESC' : 'id';
        $issues = $service->rows('SELECT id,origen,clave_origen,tipo,detalle,resuelto_el FROM conflictos_migracion_directorio'.$where.' ORDER BY '.$order.' LIMIT 50 OFFSET '.(50*($page-1)),$params);
        foreach ($issues as $r) {
            $dialogId = 'resolve-import-issue-'.(int)$r['id'];
            $lastCell = $history
                ? (new \DateTimeImmutable($r['resuelto_el'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('d-m-Y H:i')
                : '<button type="button" class="secondary action-button" data-open-dialog="'.$dialogId.'">Marcar como resuelta</button>';
            $rows[] = [self::e($r['origen']),self::e($r['clave_origen']),self::e($labels[$r['tipo']]??$r['tipo']),
                '<details><summary>Ver datos de origen</summary><pre class="directory-source">'.self::e($r['detalle']).'</pre></details>',$lastCell];
        }
        $this->table(['Origen','Referencia','Incidencia','Datos',$history?'Fecha de resolución':'Acciones'],$rows,false);
        echo '<p class="list-summary">Incidencias de esta vista: '.$total.'</p>';
        $this->pastoralPages('directory_review',$page,$pages,['tipo'=>$type,'estado'=>$state]);
        echo '</section>';
        if (!$history) {
            foreach ($issues as $issue) {
                $id = (int)$issue['id'];
                $dialogId = 'resolve-import-issue-'.$id;
                echo '<dialog id="'.$dialogId.'" class="operation-dialog" aria-labelledby="'.$dialogId.'-title"><header><h2 id="'.$dialogId.'-title">Marcar incidencia como resuelta</h2></header>';
                echo '<p>Confirma que terminaste de revisar la incidencia de <strong>'.self::e($issue['origen'].' · '.$issue['clave_origen']).'</strong>. Pasará al historial con sus datos de origen.</p>';
                $this->form('directory_review_resolve','directory_review',['id'=>$id,'tipo'=>$type,'p'=>$page]);
                echo '<div class="form-actions"><button type="button" class="secondary" data-close-dialog autofocus>Cancelar</button><button type="submit">Confirmar resolución</button></div></form></dialog>';
            }
        }
        $this->end();
    }
    private function pastoralDateLabels(): array
    {
        return ['impresion_credencial'=>'Impresión de credencial','entrega_credencial'=>'Entrega de credencial','primera_dedicacion'=>'Primera dedicación'];
    }
    private function pastoralFormFields(int $id): void
    {
        $r = $id ? ((new PastoralDirectory($this->k))->rows('SELECT * FROM datos_pastorales WHERE miembro_id=?',[$id])[0]??[]) : [];
        echo '<h3 class="full">Datos pastorales</h3>';
        foreach ($this->pastoralDateLabels() as $field=>$label) $this->memberDateField($field,$label,$r[$field]??null);
        $this->field('folio_2013','Folio 2013',$r['folio_2013']??'');
    }
    private function pastoralDetails(int $id,bool $edit = false): void
    {
        $service = new PastoralDirectory($this->k);
        $r = $service->rows('SELECT * FROM datos_pastorales WHERE miembro_id=?',[$id])[0]??[];
        echo '<section class="card profile-section"><h2>Datos pastorales</h2>';
        $statuses = array_column($service->rows('SELECT numero,nombre FROM estatus_ministeriales ORDER BY numero'),'nombre','numero');
        $dates = $this->pastoralDateLabels();
        if ($edit) {
        $churches = $service->rows('SELECT id,CONCAT(numero_iglesia,\' · \',nombre) etiqueta FROM iglesias WHERE (activo=1 OR id=?)'.($this->u['district']===null?'':' AND distrito=?').' ORDER BY nombre',
            $this->u['district']===null ? [$r['iglesia_id']??0] : [$r['iglesia_id']??0,$this->u['district']]);
        } else {
            $assigned = $service->rows("SELECT CONCAT(numero_iglesia,' · ',nombre) etiqueta FROM iglesias WHERE id=?",[$r['iglesia_id']??null])[0]['etiqueta']??null;
            echo '<dl class="detail-grid">'.$this->profileField('Iglesia asignada',$assigned).$this->profileField('Estatus pastoral',$statuses[$r['estatus_id']??0]??null);
            foreach ($dates as $key=>$label) echo $this->profileField($label,MemberProfile::displayDate($r[$key]??null));
            echo $this->profileField('Folio 2013',$r['folio_2013']??null).'</dl>';
        }
        if (!empty($r['entrega_credencial']) && !empty($this->k->one('SELECT pastor FROM members WHERE id=?',[$id])['pastor'])) {
            $this->link('pastoral_credential','Ver credencial para imprimir',['id'=>$id]);
        }
        $history = [];
        $editing = (int)($_GET['experience']??0);
        $selected = [];
        foreach($service->rows('SELECT e.*,i.nombre iglesia FROM experiencia_pastoral e LEFT JOIN iglesias i ON i.id=e.iglesia_id WHERE e.miembro_id=? ORDER BY e.fecha_desde,e.numero_origen',[$id]) as $line) {
            if ($editing===(int)$line['id']) $selected = $line;
            $values = array_map(self::e(...),[$line['iglesia']??$line['congregacion_original'],MemberProfile::displayDate($line['fecha_desde']),MemberProfile::displayDate($line['fecha_hasta']),$line['motivo_salida'],$line['requiere_revision']?'Pendiente de vincular':'Vinculada']);
            if ($edit) $values[] = '<a class="button secondary" href="'.self::e($this->url('members',['edit'=>$id,'experience'=>$line['id']])).'#experiencia">Editar</a>';
            $history[] = $values;
        }
        echo '<h3 id="experiencia">Experiencia pastoral</h3>';
        $this->table($edit?['Congregación','Desde','Hasta','Motivo','Vínculo','Acciones']:['Congregación','Desde','Hasta','Motivo','Vínculo'],$history);
        if ($edit) {
        echo '<details'.($selected?' open':'').'><summary>'.($selected?'Editar asignación':'Agregar asignación').'</summary>';
        $this->form('pastoral_experience','member_view',['id'=>$id,'experience_id'=>$selected['id']??0]);
        $this->select('experience_church','Iglesia',[''=>'Sin vincular']+array_column($churches,'etiqueta','id'),$selected['iglesia_id']??'');
        $this->field('congregation','Congregación original',$selected['congregacion_original']??'');
        $this->memberDateField('date_from','Desde',$selected['fecha_desde']??null);
        $this->memberDateField('date_to','Hasta',$selected['fecha_hasta']??null);
        $this->field('exit_reason','Motivo de salida',$selected['motivo_salida']??'','textarea');
        echo '<button>Guardar asignación</button></form></details>';
        }
        echo '<h3>Folios de nombramiento</h3>';
        $folios = $service->rows('SELECT tipo,folio FROM nombramientos_pastorales WHERE miembro_id=? ORDER BY tipo,folio',[$id]);
        $this->table(['Tipo','Folio'],array_map(static fn($f)=>array_map(self::e(...),$f),$folios));
        echo '</section>';
    }
    private function pastoralCredential(): void
    {
        $id = (int)($_GET['id']??0);
        $member = (new MemberDocuments($this->k))->member($this->u,$id);
        $r = (new PastoralDirectory($this->k))->rows('SELECT entrega_credencial FROM datos_pastorales WHERE miembro_id=?',[$id])[0]??[];
        Kernel::require(!empty($member['pastor']) && !empty($r['entrega_credencial']),'La credencial requiere un pastor con fecha de entrega.',404);
        $date = new \DateTimeImmutable($r['entrega_credencial']);
        $end = $date->modify('+2 years');
        if ($date->format('m-d')==='02-29') $end = $end->modify('-1 day');
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Credencial pastoral</title><link rel="stylesheet" href="assets/pastoral-credential.css">';
        echo '<main><article><img src="'.self::e($member['photo']?'?page=file&name='.$member['photo']:'assets/images/design/user-placeholder.svg').'" alt="Fotografía">';
        echo '<div><h1>'.self::e($member['first_name'].' '.$member['last_name']).'</h1><p>COM '.self::e($member['com']).'</p><p>'.self::status($member['grade']).'</p><p>Vigencia del '.$date->format('d/m/Y').' al '.$end->format('d/m/Y').'</p></div></article><p class="print-note">Usa Imprimir en tu navegador para generar la credencial.</p></main></html>';
    }
    private function churches(): void
    {
        Auth::demand($this->u, 'members');
        $service = new PastoralDirectory($this->k);
        $id = (int)($_GET['id'] ?? 0);
        $r = $id ? $service->church($this->u,$id) : [];
        $this->start('Iglesias y misiones');
        if ($id && isset($_GET['confirm_delete'])) {
            echo '<section class="card"><h2>Enviar a papelera</h2><p>Confirma el envío de '.self::e($r['nombre']).' a la papelera. Podrás restaurarla durante 30 días.</p>';
            $this->form('church_trash','churches',['id'=>$id,'confirmed'=>'1']);
            echo '<div class="form-actions"><button class="danger">Eliminar iglesia</button>';
            $this->link('churches','Cancelar');
            echo '</div></form></section>';
        } elseif ($id && isset($_GET['confirm_state'])) {
            $target = $r['activo']?'0':'1';
            $verb = $r['activo']?'Archivar':'Reactivar';
            echo '<section class="card"><h2>'.self::e($verb).' iglesia</h2><p>Confirma el cambio para '.self::e($r['nombre']).' ('.self::e($r['numero_iglesia']).').</p>';
            $this->form('church_toggle','churches',['id'=>$id,'church_active'=>$target,'confirmed'=>'1']);
            echo '<div class="form-actions"><button'.($r['activo']?' class="danger"':'').'>Confirmar '.self::e(mb_strtolower($verb)).'</button>';
            $this->link('churches','Cancelar');
            echo '</div></form></section>';
        } elseif ($id || isset($_GET['add'])) {
            $this->form('church_save','churches',['id'=>$id]);
            echo '<section class="card full form-grid"><h2 class="full">'.($id?'Expediente de iglesia':'Nueva iglesia').'</h2>';
            $districts = $this->churchDistrictOptions($service);
            $district = $r['distrito'] ?? $this->u['district'] ?? ($id ? '' : array_key_first($districts));
            $numbers = [];
            if (!$id) foreach ($districts as $value=>$_) $numbers[$value] = $service->nextChurchNumber((int)$value);
            $this->select('church_district','Distrito',($id && !$district ? [''=>'Sin asignar'] : [])+$districts,$district,!$id || (bool)$district);
            $this->field('church_sector','Sector',$service->rows('SELECT sector FROM sectores_directorio WHERE id=?',[$r['sector_id']??0])[0]['sector']??'');
            echo '<label>Número de iglesia<input readonly data-church-number data-church-numbers="'.self::e(Kernel::json($numbers)).'" value="'.self::e($r['numero_iglesia']??$numbers[$district]??'').'"></label>';
            echo '<div class="church-name-line full">';
            $this->field('nombre','Nombre',$r['nombre']??'','text',true);
            $isMission = isset($_SESSION['failed_values']) ? !empty($_SESSION['failed_values']['es_mision']) : !empty($r['es_mision']);
            $this->check('es_mision','Es misión',$isMission);
            echo '</div>';
            foreach (['direccion'=>'Dirección','colonia'=>'Colonia','localidad'=>'Localidad','estado'=>'Estado','codigo_postal'=>'Código postal','telefono'=>'Teléfono','latitud'=>'Latitud GPS','longitud'=>'Longitud GPS'] as $key=>$label) {
                $this->field($key,$label,$r[$key]??'');
            }
            $pastor = $service->rows("SELECT m.com, CONCAT_WS(' ',p.nombres,p.apellidos) pastor_nombre FROM miembros m JOIN personas p ON p.id=m.persona_id WHERE m.id=?",[$r['pastor_id']??0])[0]??[];
            echo '<div class="full pastor-picker" data-pastor-picker>';
            $this->field('pastor_com','COM del pastor asignado',$pastor['com']??'','search');
            $selected = !isset($_SESSION['failed_values']['pastor_com']) || $_SESSION['failed_values']['pastor_com']===($pastor['com']??'');
            echo '<p data-pastor-selected role="status">'.self::e($selected ? ($pastor['pastor_nombre']??'') : '').'</p><div class="pastor-results" data-pastor-results aria-label="Pastores encontrados"></div><p data-pastor-status role="status"></p></div></section>';
            echo '<section class="card full form-grid"><h2 class="full">Datos jurídicos del templo</h2>';
            $legal = json_decode($r['datos_juridicos']??'{}',true) ?: [];
            foreach (PastoralDirectory::LEGAL as $key=>$label) $this->field('legal_'.$key,$label,$legal[$key]??'');
            echo '</section><section class="card full church-documents"><h2>Documentos del templo</h2>';
            $removed = (array)($_SESSION['failed_values']['remove_documents']??[]);
            foreach ($service->rows('SELECT * FROM documentos_iglesia WHERE iglesia_id=? AND activo=1 ORDER BY id',[$id]) as $doc) {
                echo '<div class="church-document-row"><a class="button secondary" href="?page=church_file&amp;id='.(int)$doc['id'].'">'.self::e($doc['nombre']).'</a><label><input type="checkbox" name="remove_documents[]" value="'.(int)$doc['id'].'"'.(in_array((string)$doc['id'],$removed,true)?' checked':'').'> Retirar al guardar</label></div>';
            }
            echo '<div class="church-document-fields">';
            $this->field('document_name','Nombre del documento');
            echo '<label>Documento PDF<input type="file" name="document_file" accept="application/pdf"></label></div></section>';
            echo '<section class="card full form-grid"><h2 class="full">Observaciones y comentarios</h2>';
            $this->field('observaciones','Observaciones y comentarios',$r['observaciones']??'','textarea');
            echo '</section><div class="form-actions"><button>Guardar cambios</button>';
            $this->link('churches','Volver al directorio');
            echo '</div></form>';
        } else {
            $this->churchDirectory($service);
        }
        $this->end();
    }
    private function churchDistrictOptions(PastoralDirectory $service): array
    {
        $options = [];
        foreach ($service->rows('SELECT numero,descripcion FROM distritos_directorio WHERE activo=1 ORDER BY numero') as $district) {
            if ($this->u['district'] === null || (int)$this->u['district'] === (int)$district['numero']) {
                $options[$district['numero']] = sprintf('%02d – %s',$district['numero'],$district['descripcion']);
            }
        }
        return $options;
    }
    private function churchDirectory(PastoralDirectory $service): void
    {
        $data = $service->churchListing($this->u,$_GET);
        $districts = $this->churchDistrictOptions($service);
        $district = (int)($_GET['district']??0);
        $sectors = [];
        foreach ($service->rows('SELECT id,distrito,sector,distrito_origen FROM sectores_directorio ORDER BY sector,distrito_origen,id') as $sector) {
            if (!isset($districts[$sector['distrito']])) continue;
            $sectors[$sector['distrito']][] = [$sector['id'],$sector['sector'].($sector['distrito_origen'] ? ' · origen '.$sector['distrito_origen'] : '')];
        }
        echo '<section class="card" data-church-directory><div class="registration-toolbar"><form method="get" class="filter-line" data-church-search><input type="hidden" name="page" value="churches"><input type="hidden" name="edition" value="'.$this->edition.'">';
        $this->field('q','Número o nombre de la iglesia',$_GET['q']??'','search');
        $this->select('has_pastor','Tiene pastor',[''=>'Todas','yes'=>'Sí','no'=>'No'],$_GET['has_pastor']??'');
        $this->select('district','Distrito',[''=>'Todos']+$districts,$district);
        echo '<label>Sector<select name="sector" data-church-sectors="'.self::e(Kernel::json($sectors)).'" '.(!$district?'disabled':'').'><option value="">Todos</option>';
        foreach ($sectors[$district]??[] as [$id,$label]) {
            echo '<option value="'.(int)$id.'" '.((int)($_GET['sector']??0)===(int)$id?'selected':'').'>'.self::e($label).'</option>';
        }
        echo '</select></label><button class="secondary">Buscar</button></form>';
        echo '<a class="button" href="'.self::e($this->url('churches',['add'=>1])).'">'.Icons::html('plus').' Agregar iglesia</a>';
        echo '</div><div data-church-list aria-live="polite"><p class="list-summary">Total de registros: '.$data['total'].'</p>';
        $rows = [];
        foreach ($data['rows'] as $church) {
            ob_start();
            echo '<div class="church-row-actions">';
            $this->link('churches','Ver / editar',['id'=>$church['id']],'button secondary action-button');
            $verb = $church['activo'] ? 'Archivar' : 'Reactivar';
            $this->churchAction($church,'confirm_state',$verb,$church['activo'] ? 'box-archive' : 'rotate-left');
            $this->churchAction($church,'confirm_delete','Eliminar','trash-can');
            echo '</div>';
            $rows[] = [self::e($church['numero_iglesia']),self::e($church['nombre']),self::e($church['distrito']??'—'),
                self::e($church['pastor_nombre']?:'Sin asignar'),$church['es_mision']?'Misión':'Iglesia',$church['activo']?'Activa':'Archivada',ob_get_clean()];
        }
        $this->table(['Número','Iglesia','Distrito','Pastor','Tipo','Estado','Acciones'],$rows,false);
        $this->pastoralPages('churches',$data['page'],$data['pages'],array_intersect_key($_GET,array_flip(['q','has_pastor','district','sector'])));
        echo '</div><p data-church-error class="notice error" hidden></p>';
        echo '<dialog class="operation-dialog" data-church-confirm aria-labelledby="church-confirm-title"><h2 id="church-confirm-title" data-church-confirm-title></h2><p data-church-confirm-message></p>';
        $this->form('church_toggle','churches',['id'=>'','church_active'=>'','confirmed'=>'1']);
        echo '<div class="form-actions"><button type="button" class="secondary" data-close-dialog>Cancelar</button><button data-church-confirm-submit></button></div></form></dialog></section>';
    }
    private function churchAction(array $church,string $option,string $verb,string $icon): void
    {
        $delete = $option === 'confirm_delete';
        echo '<a class="button secondary action-button" href="'.self::e($this->url('churches',['id'=>$church['id'],$option=>1])).'"'
            .' data-church-action="'.($delete ? 'church_trash' : 'church_toggle').'" data-church-id="'.(int)$church['id'].'"'
            .' data-church-active="'.(int)!$church['activo'].'" data-church-verb="'.self::e($verb).'" data-church-name="'.self::e($church['nombre']).'">'
            .($delete ? '<span class="red">'.Icons::html($icon).'</span>' : Icons::html($icon)).' '.$verb.'</a>';
    }
    private function pastoralPages(string $route,int $page,int $pages,array $filters): void
    {
        if ($pages <= 1) return;
        echo '<nav class="pagination" aria-label="Páginas">';
        if ($page>1) $this->link($route,'Anterior',$filters+['p'=>$page-1]);
        for ($i=max(1,$page-2);$i<=min($pages,$page+2);$i++) {
            if ($i===$page) echo '<span aria-current="page">'.$i.'</span>';
            else $this->link($route,(string)$i,$filters+['p'=>$i]);
        }
        if ($page<$pages) $this->link($route,'Siguiente',$filters+['p'=>$page+1]);
        echo '</nav>';
    }
    private function gradesPage(): void
    {
        Kernel::require($this->u && $this->u['role']==='superadmin','Sólo superadministración.',403);
        $service = new PastoralDirectory($this->k);
        $key = (string)($_GET['grade_key']??'');
        $r = $service->rows('SELECT * FROM grados_ministeriales WHERE clave=? AND clave<>? AND eliminado_el IS NULL',[$key,'pendiente'])[0]??[];
        $this->start('Grados ministeriales');
        echo '<section class="card grades-catalog">';
        $this->form('grade_save','grades',$r ? ['grade_key'=>$r['clave']] : []);
        $this->field('nombre','Grado',$r['nombre']??'','text',true);
        $this->field('abreviatura','Abreviatura',$r['abreviatura']??'','text',true);
        echo '<button>Guardar grado</button></form><div class="table-wrap" data-no-pagination><table><thead><tr><th>Grado</th><th>Abreviatura</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>';
        foreach($service->rows("SELECT * FROM grados_ministeriales WHERE clave<>'pendiente' AND eliminado_el IS NULL ORDER BY nombre") as $grade) {
            echo '<tr><td>'.self::e($grade['nombre']).'</td><td>'.self::e($grade['abreviatura']).'</td><td>'.($grade['activo']?'Activo':'Archivado').'</td><td>';
            echo '<div class="row-actions"><a class="button secondary action-button" href="'.self::e($this->url('grades',['grade_key'=>$grade['clave']])).'">'.Icons::html('pen-to-square').' Editar</a>';
            if (!in_array($grade['clave'],PastoralDirectory::SYSTEM_GRADES,true)) {
                $this->form('grade_toggle','grades',['grade_key'=>$grade['clave']]);
                echo '<button class="secondary action-button">'.($grade['activo']?'Archivar':'Reactivar').'</button></form>';
            }
            echo '<button type="button" class="secondary action-button" data-confirm-grade="'.self::e($grade['clave']).'" data-grade-name="'.self::e($grade['nombre']).'"><span class="red">'.Icons::html('trash-can').'</span> Eliminar</button>';
            echo '</div></td></tr>';
        }
        echo '</tbody></table></div></section><dialog class="operation-dialog" data-grade-confirm aria-labelledby="grade-confirm-title">';
        echo '<header><h2 id="grade-confirm-title">Eliminar grado ministerial</h2></header><p data-grade-confirm-message></p>';
        $this->form('grade_delete','grades',['grade_key'=>'','confirmed'=>'1']);
        echo '<div class="form-actions"><button type="button" class="secondary" data-close-dialog autofocus>Cancelar</button><button type="submit" class="danger">'.Icons::html('trash-can').' Eliminar grado</button></div></form></dialog>';
        $this->end();
    }
}
