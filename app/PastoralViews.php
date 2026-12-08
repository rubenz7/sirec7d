<?php
declare(strict_types=1);
namespace Concilio;

trait PastoralViews
{
    private function directoryReview(): void
    {
        Kernel::require($this->u && $this->u['role']==='superadmin','Sólo superadministración.',403);
        $service = new PastoralDirectory($this->k);
        $types = array_column($service->rows("SELECT DISTINCT tipo FROM conflictos_migracion_directorio WHERE tipo NOT IN ('valores_anteriores','ficha_anterior') ORDER BY tipo"),'tipo');
        $labels = [];
        foreach ($types as $type) $labels[$type] = ucfirst(str_replace('_',' ',$type));
        $type = (string)($_GET['tipo']??'');
        $page = max(1,min(10000,(int)($_GET['p']??1)));
        $params = $type==='' ? [] : [$type];
        $where = " WHERE tipo NOT IN ('valores_anteriores','ficha_anterior')".($type===''?'':' AND tipo=?');
        $this->start('Revisión de importación');
        echo '<section class="card"><form method="get" class="form-grid"><input type="hidden" name="page" value="directory_review">';
        $this->select('tipo','Tipo de incidencia',[''=>'Todas']+$labels,$type);
        echo '<button>Filtrar</button></form>';
        $rows = [];
        foreach($service->rows('SELECT origen,clave_origen,tipo,detalle FROM conflictos_migracion_directorio'.$where.' ORDER BY id LIMIT 50 OFFSET '.(50*($page-1)),$params) as $r) {
            $rows[] = [self::e($r['origen']),self::e($r['clave_origen']),self::e($labels[$r['tipo']]??$r['tipo']),
                '<details><summary>Ver datos de origen</summary><pre class="directory-source">'.self::e($r['detalle']).'</pre></details>'];
        }
        $this->table(['Origen','Referencia','Incidencia','Datos'],$rows,false);
        if ($page>1) $this->link('directory_review','Anterior',['p'=>$page-1,'tipo'=>$type]);
        if (count($rows)===50) $this->link('directory_review','Siguiente',['p'=>$page+1,'tipo'=>$type]);
        echo '</section>';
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
        if ($id && isset($_GET['confirm_state'])) {
            $target = $r['activo']?'0':'1';
            $verb = $r['activo']?'Archivar':'Reactivar';
            echo '<section class="card"><h2>'.self::e($verb).' iglesia</h2><p>Confirma el cambio para '.self::e($r['nombre']).' ('.self::e($r['numero_iglesia']).').</p>';
            $this->form('church_toggle','churches',['id'=>$id,'church_active'=>$target,'confirmed'=>'1']);
            echo '<div class="form-actions"><button>Confirmar '.self::e(mb_strtolower($verb)).'</button>';
            $this->link('churches','Cancelar');
            echo '</div></form></section>';
        } elseif ($id || isset($_GET['add'])) {
            echo '<section class="card"><h2>'.($id?'Expediente de iglesia':'Nueva iglesia').'</h2>';
            $this->form('church_save','churches',['id'=>$id]);
            foreach (['numero_iglesia'=>'Número de iglesia','nombre'=>'Nombre','direccion'=>'Dirección','colonia'=>'Colonia','localidad'=>'Localidad','estado'=>'Estado','codigo_postal'=>'Código postal','telefono'=>'Teléfono','latitud'=>'Latitud GPS','longitud'=>'Longitud GPS'] as $key=>$label) {
                $this->field($key,$label,$r[$key]??'','text',in_array($key,['numero_iglesia','nombre'],true));
            }
            [$where,$scope] = Auth::scope($this->u,'s');
            $districts = array_column($service->rows('SELECT numero,descripcion FROM distritos_directorio ORDER BY numero'),'descripcion','numero');
            if ($this->u['district']!==null) $districts = array_intersect_key($districts,[$this->u['district']=>true]);
            $this->select('church_district','Distrito',($this->u['district']===null?[''=>'Sin asignar']:[])+$districts,$r['distrito']??$this->u['district']);
            $sectors = array_column($service->rows("SELECT id,CONCAT(distrito,' / ',sector,CASE WHEN distrito_origen>0 AND EXISTS (SELECT 1 FROM sectores_directorio otro WHERE otro.distrito=s.distrito AND otro.sector=s.sector AND otro.id<>s.id) THEN CONCAT(' (sector del antiguo distrito ',distrito_origen,')') ELSE '' END) etiqueta FROM sectores_directorio s WHERE 1=1".$where.' ORDER BY distrito,sector,distrito_origen',$scope),'etiqueta','id');
            $this->select('sector_id','Sector',[''=>'Sin asignar']+$sectors,$r['sector_id']??'');
            $pastor = $service->rows('SELECT com FROM miembros WHERE id=?',[$r['pastor_id']??0])[0]['com']??'';
            $this->field('pastor_com','COM del pastor asignado',$pastor);
            $this->check('es_mision','Es misión',!empty($r['es_mision']));
            $legal = json_decode($r['datos_juridicos']??'{}',true);
            echo '<fieldset class="full"><legend>Datos jurídicos del templo</legend><div class="form-grid">';
            foreach(PastoralDirectory::LEGAL as $key=>$label) $this->field('legal_'.$key,$label,$legal[$key]??'');
            echo '</div></fieldset>';
            $this->field('observaciones','Observaciones y comentarios',$r['observaciones']??'','textarea');
            echo '<div class="form-actions"><button>Guardar iglesia</button>';
            $this->link('churches','Volver al directorio');
            echo '</div></form></section>';
            if ($id) {
                echo '<section class="card"><h2>Documentos del templo</h2>';
                foreach ($service->rows('SELECT * FROM documentos_iglesia WHERE iglesia_id=? AND activo=1 ORDER BY id',[$id]) as $doc) {
                    $this->form('church_remove_document','churches',['id'=>$id,'document_id'=>$doc['id']]);
                    echo '<a class="button secondary" href="?page=church_file&amp;id='.(int)$doc['id'].'">'.self::e($doc['nombre']).'</a><button class="danger">Retirar PDF</button></form>';
                }
                $this->form('church_document','churches',['id'=>$id]);
                $this->field('document_name','Nombre del documento','','text',true);
                echo '<label>Documento PDF<input type="file" name="document_file" accept="application/pdf" required></label><button>Subir PDF</button></form></section>';
            }
        } else {
            $this->link('churches','Agregar iglesia',['add'=>1]);
            $q = mb_substr(trim((string)($_GET['q']??'')),0,100);
            $page = max(1,min(10000,(int)($_GET['p']??1)));
            $state = (string)($_GET['church_status']??'');
            [$where,$scope] = Auth::scope($this->u,'i');
            $params = [...$scope,'%'.$q.'%','%'.$q.'%'];
            $base = ' FROM iglesias i WHERE 1=1'.$where.' AND (i.nombre LIKE ? OR i.numero_iglesia LIKE ?)';
            if (in_array($state,['active','archived'],true)) {
                $base .= ' AND i.activo=?';
                $params[] = (int)($state==='active');
            }
            $total = (int)$service->rows('SELECT COUNT(*) n'.$base,$params)[0]['n'];
            echo '<section class="card"><form method="get" class="form-grid"><input type="hidden" name="page" value="churches">';
            $this->field('q','Número o nombre de iglesia',$q,'search');
            $this->select('church_status','Estado',[''=>'Todas','active'=>'Activas','archived'=>'Archivadas'],$state);
            echo '<button>Buscar</button></form><p>'.self::e($total).' registros</p><div class="table-wrap" data-no-pagination><table class="churches-table"><thead><tr><th>Número</th><th>Iglesia</th><th>Distrito</th><th>Tipo</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>';
            foreach($service->rows('SELECT i.*'.$base.' ORDER BY i.distrito,i.nombre,i.id LIMIT 25 OFFSET '.(25*($page-1)),$params) as $church) {
                echo '<tr><td>'.self::e($church['numero_iglesia']).'</td><td>'.self::e($church['nombre']).'</td><td>'.self::e($church['distrito']??'—').'</td><td>'.($church['es_mision']?'Misión':'Iglesia').'</td><td>'.($church['activo']?'Activa':'Archivada').'</td><td><div class="church-row-actions">';
                $this->link('churches','Ver / editar',['id'=>$church['id']]);
                $this->link('churches',$church['activo']?'Archivar':'Reactivar',['id'=>$church['id'],'confirm_state'=>1]);
                echo '</div></td></tr>';
            }
            echo '</tbody></table></div>';
            if ($page>1) $this->link('churches','Anterior',['p'=>$page-1,'q'=>$q,'church_status'=>$state]);
            if ($page*25<$total) $this->link('churches','Siguiente',['p'=>$page+1,'q'=>$q,'church_status'=>$state]);
            echo '</section>';
        }
        $this->end();
    }
    private function gradesPage(): void
    {
        Kernel::require($this->u && $this->u['role']==='superadmin','Sólo superadministración.',403);
        $service = new PastoralDirectory($this->k);
        $key = (string)($_GET['grade_key']??'');
        $r = $service->rows('SELECT * FROM grados_ministeriales WHERE clave=? AND clave<>? ',[$key,'pendiente'])[0]??[];
        $this->start('Grados ministeriales');
        echo '<section class="card">';
        $this->form('grade_save','grades',$r ? ['grade_key'=>$r['clave']] : []);
        if (!$r) $this->field('grade_key','Clave interna','','text',true);
        $this->field('nombre','Nombre',$r['nombre']??'','text',true);
        $this->field('abreviatura','Abreviatura',$r['abreviatura']??'','text',true);
        echo '<button>Guardar grado</button></form><div class="table-wrap"><table><thead><tr><th>Grado</th><th>Abreviatura</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>';
        foreach($service->rows("SELECT * FROM grados_ministeriales WHERE clave<>'pendiente' ORDER BY nombre") as $grade) {
            echo '<tr><td>'.self::e($grade['nombre']).'</td><td>'.self::e($grade['abreviatura']).'</td><td>'.($grade['activo']?'Activo':'Archivado').'</td><td>';
            $this->link('grades','Editar',['grade_key'=>$grade['clave']]);
            if (!in_array($grade['clave'],['obrero','diacono','ministro','misionero','ninguno'],true)) {
                $this->form('grade_toggle','grades',['grade_key'=>$grade['clave']]);
                echo '<button class="secondary">'.($grade['activo']?'Archivar':'Reactivar').'</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></section>';
        $this->end();
    }
}
