<?php
declare(strict_types=1);
namespace Concilio;

final class PastoralDirectory
{
    public const SYSTEM_GRADES = ['ministro','diacono','obrero','misionero','pendiente','ninguno'];
    public const IMPORT_ISSUES = "tipo NOT IN ('valores_anteriores','ficha_anterior')";
    public const LEGAL = [
        'Nacionalizacion'=>'Nacionalización','Prop_Asociacion_Religiosa'=>'Propiedad de la asociación religiosa',
        'Propiedad_Privada'=>'Propiedad privada','Otro'=>'Otro régimen','Especificar'=>'Especificación',
        'Superficie'=>'Superficie','Superficie_Construida'=>'Superficie construida','Colinda_Norte'=>'Colindancia norte',
        'Colinda_Sur'=>'Colindancia sur','Colinda_Oriente'=>'Colindancia oriente','Colinda_Poniente'=>'Colindancia poniente',
        'Fecha_Permiso_Culto'=>'Fecha del permiso de culto','Fecha_Registro_Pastor'=>'Fecha de registro del pastor','Croquis'=>'Referencia del croquis',
    ];
    public function __construct(private Kernel $k) {}
    public function rows(string $sql, array $params = []): array
    {
        $s = $this->k->db->prepare($sql);
        $s->execute($params);
        return $s->fetchAll();
    }
    public function resolveImportIssue(array $u,int $id): bool
    {
        Kernel::require($u['role']==='superadmin','Sólo superadministración.',403);
        return $this->k->tx(function () use ($u,$id): bool {
            $issue = $this->k->one('SELECT resuelto_el FROM conflictos_migracion_directorio WHERE id=? AND '.self::IMPORT_ISSUES.' FOR UPDATE',[$id]);
            Kernel::require($issue !== null,'La incidencia no existe.',404);
            if ($issue['resuelto_el'] !== null) return false;
            $this->k->run('UPDATE conflictos_migracion_directorio SET resuelto_el=UTC_TIMESTAMP() WHERE id=?',[$id]);
            $this->k->audit((int)$u['id'],'directory.import_issue_resolve','import_issue:'.$id);
            return true;
        });
    }
    public function grades(bool $all = false): array
    {
        return array_column($this->rows('SELECT clave,nombre FROM grados_ministeriales'.($all ? '' : ' WHERE activo=1 AND eliminado_el IS NULL').' ORDER BY nombre'),'nombre','clave');
    }
    public static function outsideTrash(): string
    {
        return " AND NOT EXISTS (SELECT 1 FROM papelera t WHERE t.tipo='iglesia' AND t.objeto_id=i.id AND t.estado='pendiente')";
    }
    public function nextChurchNumber(int $district): ?string
    {
        $prefix = sprintf('%02d',$district);
        $last = (int)$this->rows("SELECT MAX(CAST(RIGHT(numero_iglesia,3) AS UNSIGNED)) ultimo
            FROM iglesias WHERE distrito=? AND numero_iglesia REGEXP '^[0-9]{5}$'",[$district])[0]['ultimo'];
        $assigned = array_fill_keys(array_column($this->rows('SELECT numero_iglesia FROM iglesias WHERE numero_iglesia LIKE ?',[$prefix.'%']),'numero_iglesia'),true);
        for ($sequence=$last+1;$sequence<=999;$sequence++) {
            $number = $prefix.sprintf('%03d',$sequence);
            if (!isset($assigned[$number])) return $number;
        }
        return null;
    }
    private function sectorId(array $data, ?int $district, ?array $existing): ?int
    {
        if (!array_key_exists('church_sector',$data)) return $existing && $district === (int)$existing['distrito'] ? $existing['sector_id'] : null;
        $name = trim((string)$data['church_sector']);
        if ($name === '') return null;
        Kernel::require($district && mb_strlen($name)<=80,'Captura un sector de hasta 80 caracteres y selecciona su distrito.');
        $sectors = $this->rows('SELECT id FROM sectores_directorio WHERE distrito=? AND sector=? ORDER BY (id=?) DESC,distrito_origen,id',
            [$district,$name,$existing['sector_id']??0]);
        if ($sectors) return (int)$sectors[0]['id'];
        $this->rows('INSERT INTO sectores_directorio(distrito,sector) VALUES(?,?)',[$district,$name]);
        return $this->k->id();
    }
    public function churchListing(array $u,array $data): array
    {
        Auth::demand($u,'members');
        [$scope,$params] = Auth::scope($u,'i');
        $query = mb_substr(trim((string)($data['q']??'')),0,100);
        $district = (int)($data['district']??0);
        $base = ' FROM iglesias i LEFT JOIN miembros m ON m.id=i.pastor_id LEFT JOIN personas p ON p.id=m.persona_id WHERE i.eliminado_definitivo_el IS NULL'
            .self::outsideTrash().Schema::sql($scope).' AND (i.numero_iglesia LIKE ? OR i.nombre LIKE ?)';
        array_push($params,'%'.$query.'%','%'.$query.'%');
        if (in_array($data['has_pastor']??'', ['yes','no'],true)) {
            $base .= $data['has_pastor']==='yes' ? ' AND i.pastor_id IS NOT NULL' : ' AND i.pastor_id IS NULL';
        }
        if ($district) {
            $base .= ' AND i.distrito=?';
            $params[] = $district;
            if (!empty($data['sector'])) {
                $base .= ' AND i.sector_id=?';
                $params[] = (int)$data['sector'];
            }
        }
        $total = (int)$this->rows('SELECT COUNT(*) n'.$base,$params)[0]['n'];
        $pages = max(1,(int)ceil($total/25));
        $page = min($pages,max(1,(int)($data['p']??1)));
        $rows = $this->rows("SELECT i.*,CONCAT_WS(' ',p.nombres,p.apellidos) pastor_nombre".$base.' ORDER BY i.distrito,i.nombre,i.id LIMIT 25 OFFSET '.(25*($page-1)),$params);
        return compact('total','pages','page','rows');
    }
    public function church(array $u,int $id,bool $inTrash = false,bool $lock = false): array
    {
        Auth::demand($u,'members');
        $r = $this->rows("SELECT * FROM iglesias i WHERE id=? AND eliminado_definitivo_el IS NULL".($inTrash ? '' : self::outsideTrash()).($lock ? ' FOR UPDATE' : ''),[$id])[0] ?? null;
        Kernel::require($r !== null, 'Iglesia inexistente.',404);
        Kernel::require($u['district'] === null || (int)$u['district'] === (int)$r['distrito'], 'Iglesia fuera de distrito.',403);
        return $r;
    }
    public function findChurches(array $u,string $q): array
    {
        Auth::demand($u,'members');
        $q = mb_substr(trim($q),0,100);
        if ($q==='') return [];
        [$scope,$params] = Auth::scope($u,'i');
        return $this->rows('SELECT i.numero_iglesia,i.nombre,i.distrito FROM iglesias i WHERE i.activo=1'.self::outsideTrash().Schema::sql($scope).
            ' AND (i.numero_iglesia LIKE ? OR i.nombre LIKE ?) ORDER BY (i.numero_iglesia=?) DESC,i.nombre LIMIT 12',
            [...$params,'%'.$q.'%','%'.$q.'%',$q]);
    }
    public function findPastors(array $u,string $query): array
    {
        Auth::demand($u,'members');
        $query = trim($query);
        if (mb_strlen($query)<2 || !preg_match('/^[a-z0-9-]{2,60}$/iD',$query)) return [];
        [$scope,$params] = Auth::scope($u,'p');
        return $this->k->all("SELECT m.com,CONCAT_WS(' ',p.first_name,p.last_name) AS nombre,p.district
            FROM members m JOIN persons p ON p.id=m.person_id
            WHERE m.active=1 AND m.eliminado_definitivo_el IS NULL AND p.tipo_persona='miembro'
            AND m.com LIKE ?".$scope.' ORDER BY (m.com=?) DESC,m.pastor DESC,m.com LIMIT 12',
            [$query.'%',...$params,$query]);
    }
    public function saveProfile(array $u,int $id,array $d): void
    {
        $member = (new MemberDocuments($this->k))->member($u,$id);
        $this->k->tx(function () use ($u,$id,$d,$member) {
            $churchId = (int)($d['pastoral_church']??0) ?: null;
            $priorChurch = $this->rows('SELECT iglesia_id FROM datos_pastorales WHERE miembro_id=?',[$id])[0]['iglesia_id']??null;
            if ($churchId && $churchId!==(int)$priorChurch) $this->church($u,$churchId);
            $dates = [];
            foreach (['entrega_credencial','impresion_credencial','primera_dedicacion'] as $key) {
                $dates[] = MemberProfile::normalizeDate((string)($d[$key]??''),str_replace('_',' ',$key));
            }
            $status = (int)($d['pastoral_status']??0) ?: null;
            $folio = mb_substr(trim((string)($d['folio_2013']??'')),0,100) ?: null;
            $this->rows('INSERT INTO datos_pastorales(miembro_id,iglesia_id,estatus_id,entrega_credencial,impresion_credencial,primera_dedicacion,folio_2013) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE iglesia_id=VALUES(iglesia_id),estatus_id=VALUES(estatus_id),entrega_credencial=VALUES(entrega_credencial),impresion_credencial=VALUES(impresion_credencial),primera_dedicacion=VALUES(primera_dedicacion),folio_2013=VALUES(folio_2013)',[$id,$churchId,$status,...$dates,$folio]);
            if (!empty($member['pastor'])) $this->assignSequence($id);
            $this->k->audit((int)$u['id'],'pastoral.update','member:'.$id);
        });
    }
    public function assignSequence(int $id): void
    {
        $this->rows("INSERT IGNORE INTO consecutivos(nombre,numero) VALUES('pastor',0)");
        $last = $this->rows("SELECT numero FROM consecutivos WHERE nombre='pastor' FOR UPDATE")[0]['numero'];
        $profile = $this->rows('SELECT consecutivo,datos_origen FROM datos_pastorales WHERE miembro_id=? FOR UPDATE',[$id])[0]??null;
        if ($profile && ($profile['consecutivo']!==null || $profile['datos_origen']!==null)) return;
        $this->rows('INSERT INTO datos_pastorales(miembro_id,consecutivo) VALUES(?,?) ON DUPLICATE KEY UPDATE consecutivo=VALUES(consecutivo)',[$id,$last+1]);
        $this->rows("UPDATE consecutivos SET numero=? WHERE nombre='pastor'",[$last+1]);
    }
    public function saveExperience(array $u,int $id,array $d): void
    {
        (new MemberDocuments($this->k))->member($u,$id);
        $this->k->tx(function () use ($u,$id,$d) {
            $experience = (int)($d['experience_id']??0);
            $church = (int)($d['experience_church']??0) ?: null;
            if ($church) $this->church($u,$church);
            $name = mb_substr(trim((string)($d['congregation']??'')),0,255) ?: null;
            Kernel::require($church!==null || $name!==null,'Elige una iglesia o indica la congregación original.');
            $dates = [];
            foreach (['date_from','date_to'] as $field) {
                $dates[] = MemberProfile::normalizeDate((string)($d[$field]??''),$field==='date_from'?'Desde':'Hasta');
            }
            Kernel::require(!$dates[0] || !$dates[1] || $dates[0]<=$dates[1],'La fecha de salida debe ser posterior o igual a la de ingreso.');
            $fields = [$church,$name,...$dates,mb_substr(trim((string)($d['exit_reason']??'')),0,10000) ?: null,(int)($church===null)];
            if ($experience) {
                Kernel::require((bool)$this->rows('SELECT id FROM experiencia_pastoral WHERE id=? AND miembro_id=? FOR UPDATE',[$experience,$id]),'Asignación inexistente.',404);
                $this->rows('UPDATE experiencia_pastoral SET iglesia_id=?,congregacion_original=?,fecha_desde=?,fecha_hasta=?,motivo_salida=?,requiere_revision=? WHERE id=? AND miembro_id=?',[...$fields,$experience,$id]);
            } else {
                $this->rows('INSERT INTO experiencia_pastoral(iglesia_id,congregacion_original,fecha_desde,fecha_hasta,motivo_salida,requiere_revision,miembro_id) VALUES(?,?,?,?,?,?,?)',[...$fields,$id]);
                $experience = $this->k->id();
            }
            $this->k->audit((int)$u['id'],'pastoral.experience','member:'.$id,['id'=>$experience]);
        });
    }
    public function save(array $u,string $action,array $d): int
    {
        Auth::demand($u,'members');
        $id = (int)($d['id'] ?? 0);
        return $this->k->tx(function () use ($u,$action,$d,$id) {
            if (str_starts_with($action,'grade_')) {
                Kernel::require($u['role']==='superadmin','Sólo superadministración puede administrar grados.',403);
                $key = (string)($d['grade_key'] ?? '');
                if ($action === 'grade_save' && $key === '') $key = 'grado_'.bin2hex(random_bytes(8));
                $old = $this->rows('SELECT * FROM grados_ministeriales WHERE clave=? FOR UPDATE',[$key])[0] ?? null;
                Kernel::require(!$old || $old['eliminado_el'] === null,'Este grado fue eliminado del catálogo.',409);
                if ($action === 'grade_delete') {
                    Kernel::require(($d['confirmed']??'')==='1' && $old && $key!=='pendiente','Confirma la eliminación del grado.');
                    $this->rows('UPDATE grados_ministeriales SET activo=0,eliminado_el=UTC_TIMESTAMP() WHERE clave=?',[$key]);
                } elseif ($action === 'grade_toggle') {
                    Kernel::require($old && !in_array($key,self::SYSTEM_GRADES,true),'El grado forma parte de las reglas del sistema.');
                    $this->rows('UPDATE grados_ministeriales SET activo=1-activo WHERE clave=?',[$key]);
                } else {
                    Kernel::require((bool)preg_match('/^[a-z][a-z0-9_]{1,39}$/D',$key) && $key!=='pendiente','Clave de grado inválida.');
                    $values = [Kernel::text($d,'nombre',100),Kernel::text($d,'abreviatura',20)];
                    if ($old) $this->rows('UPDATE grados_ministeriales SET nombre=?,abreviatura=? WHERE clave=?',[...$values,$key]);
                    else $this->rows('INSERT INTO grados_ministeriales(nombre,abreviatura,clave) VALUES(?,?,?)',[...$values,$key]);
                }
                $this->k->audit((int)$u['id'],$action,'grade:'.$key);
                return 0;
            }
            $old = $id ? $this->church($u,$id,false,true) : null;
            if ($action === 'church_trash') {
                Kernel::require($old && ($d['confirmed']??'')==='1','Confirma el envío de la iglesia a la papelera.');
                (new TrashBin($this->k))->remember($u,'iglesia',$id,$old);
                $this->rows('UPDATE iglesias SET activo=0 WHERE id=?',[$id]);
            } elseif ($action === 'church_observations') {
                Kernel::require($old !== null,'Iglesia inexistente.',404);
                $this->rows('UPDATE iglesias SET observaciones=? WHERE id=?',[mb_substr(trim((string)($d['observaciones']??'')),0,10000),$id]);
            } elseif ($action === 'church_legal') {
                Kernel::require($old !== null,'Iglesia inexistente.',404);
                $this->rows('UPDATE iglesias SET datos_juridicos=? WHERE id=?',[$this->legalFields($old,$d),$id]);
            } elseif ($action === 'church_toggle') {
                $target = (string)($d['church_active']??'');
                Kernel::require($id>0 && in_array($target,['0','1'],true) && ($d['confirmed']??'')==='1','Confirma el cambio de estado de la iglesia.');
                $this->rows('UPDATE iglesias SET activo=? WHERE id=?',[(int)$target,$id]);
            } elseif ($action === 'church_remove_document') {
                $this->rows('UPDATE documentos_iglesia SET activo=0 WHERE id=? AND iglesia_id=?',[(int)($d['document_id']??0),$id]);
            } elseif ($action === 'church_document') {
                Kernel::require($old !== null,'Iglesia inexistente.',404);
                $this->saveChurchDocument($id,$d);
            } else {
                $district = (int)($d['church_district']??0) ?: null;
                Kernel::require($district===null || $district>=1 && $district<= Districts::MAX,'Distrito inválido.');
                Kernel::require($u['district']===null || (int)$u['district']===$district,'Iglesia fuera de distrito.',403);
                Kernel::require($id || $district !== null,'Selecciona un distrito para generar el número de iglesia.');
                if ($district) $this->rows('SELECT numero FROM distritos_directorio WHERE numero=? FOR UPDATE',[$district]);
                $sector = $this->sectorId($d,$district,$old);
                $coords = [];
                foreach (['latitud'=>90,'longitud'=>180] as $label=>$limit) {
                    $v = trim((string)($d[$label]??''));
                    Kernel::require($v==='' || is_numeric($v) && abs((float)$v)<=$limit, 'Coordenadas GPS inválidas.');
                    $coords[] = $v==='' ? null : (float)$v;
                }
                Kernel::require(($coords[0]===null)===($coords[1]===null),'Captura ambas coordenadas.');
                $pastor = null;
                $com = trim((string)($d['pastor_com']??''));
                if ($com!=='') {
                    [$scope,$params] = Auth::scope($u,'p');
                    $pastor = $this->k->one("SELECT m.id FROM members m JOIN persons p ON m.person_id=p.id WHERE m.com=?
                        AND ((m.active=1 AND m.eliminado_definitivo_el IS NULL AND p.tipo_persona='miembro'".$scope.') OR m.id=?)',
                        [$com,...$params,$old['pastor_id']??0]);
                    Kernel::require($pastor !== null,'Selecciona un pastor activo de tu alcance o conserva el pastor asignado.');
                }
                $fields = ['numero_iglesia'=>$old['numero_iglesia'] ?? $this->nextChurchNumber($district),'nombre'=>Kernel::text($d,'nombre'),
                    'distrito'=>$district,'sector_id'=>$sector,'es_mision'=>(int)!empty($d['es_mision']),
                    'latitud'=>$coords[0],'longitud'=>$coords[1],'pastor_id'=>$pastor['id']??null];
                Kernel::require($fields['numero_iglesia'] !== null,'Se agotaron los números de iglesia de este distrito.',409);
                foreach (['direccion'=>400,'colonia'=>190,'localidad'=>190,'estado'=>120,'codigo_postal'=>20,'telefono'=>60] as $key=>$max) {
                    $fields[$key] = mb_substr(trim((string)($d[$key]??'')),0,$max) ?: null;
                }
                if (array_key_exists('observaciones',$d)) $fields['observaciones'] = mb_substr(trim((string)$d['observaciones']),0,10000) ?: null;
                $legal = $this->legalFields($old ?? [],$d);
                if ($legal !== ($old['datos_juridicos']??null)) $fields['datos_juridicos'] = $legal;
                $pairs = implode(',',array_map(static fn($key)=>"`$key`=?",array_keys($fields)));
                if ($id) $this->rows("UPDATE iglesias SET $pairs WHERE id=?",[...array_values($fields),$id]);
                else {
                    $this->rows("INSERT INTO iglesias SET $pairs",array_values($fields));
                    $id = $this->k->id();
                }
                if (isset($d['document_file']) || trim((string)($d['document_name']??''))!=='') {
                    $this->saveChurchDocument($id,$d);
                }
                Kernel::require(is_array($d['remove_documents']??[]),'Selecciona documentos válidos.');
                foreach ($d['remove_documents']??[] as $document) {
                    $this->rows('UPDATE documentos_iglesia SET activo=0 WHERE id=? AND iglesia_id=?',[(int)$document,$id]);
                }
            }
            $this->k->audit((int)$u['id'],$action,'church:'.$id);
            return $id;
        });
    }
    private function legalFields(array $church,array $data): ?string
    {
        $old = $church['datos_juridicos'] ?? null;
        $legal = $old === null ? [] : json_decode($old,true,flags:JSON_THROW_ON_ERROR);
        foreach (self::LEGAL as $field=>$_) {
            if (array_key_exists('legal_'.$field,$data)) $legal[$field] = mb_substr(trim((string)$data['legal_'.$field]),0,2000);
        }
        return $legal ? Kernel::json($legal) : $old;
    }
    private function saveChurchDocument(int $id,array $data): void
    {
        $label = Kernel::text($data,'document_name');
        $file = $data['document_file'] ?? [];
        Kernel::require(is_uploaded_file($file['tmp_name']??'') && (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])==='application/pdf','Selecciona un documento PDF.');
        $path = Upload::store($file,false,'documentos/iglesias');
        $this->k->onRollback(static fn() => unlink(Storage::path($path)));
        $this->rows('INSERT INTO documentos_iglesia(iglesia_id,nombre,archivo) VALUES(?,?,?)',[$id,$label,$path]);
    }
}
