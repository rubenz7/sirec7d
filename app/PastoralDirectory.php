<?php
declare(strict_types=1);
namespace Concilio;

final class PastoralDirectory
{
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
    public function grades(bool $all = false): array
    {
        return array_column($this->rows('SELECT clave,nombre FROM grados_ministeriales'.($all ? '' : ' WHERE activo=1').' ORDER BY nombre'),'nombre','clave');
    }
    public function church(array $u,int $id): array
    {
        Auth::demand($u,'members');
        $r = $this->rows('SELECT * FROM iglesias WHERE id=?',[$id])[0] ?? null;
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
        return $this->rows('SELECT i.numero_iglesia,i.nombre,i.distrito FROM iglesias i WHERE i.activo=1'.$scope.
            ' AND (i.numero_iglesia LIKE ? OR i.nombre LIKE ?) ORDER BY (i.numero_iglesia=?) DESC,i.nombre LIMIT 12',
            [...$params,'%'.$q.'%','%'.$q.'%',$q]);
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
            if ($action === 'grade_save' || $action === 'grade_toggle') {
                Kernel::require($u['role']==='superadmin','Sólo superadministración puede administrar grados.',403);
                $key = (string)($d['grade_key'] ?? '');
                $old = $this->rows('SELECT * FROM grados_ministeriales WHERE clave=? FOR UPDATE',[$key])[0] ?? null;
                if ($action === 'grade_toggle') {
                    Kernel::require($old && !in_array($key,['ministro','diacono','obrero','misionero','pendiente','ninguno'],true),'El grado forma parte de las reglas del sistema.');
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
            if ($id) $this->church($u,$id);
            if ($action === 'church_toggle') {
                $target = (string)($d['church_active']??'');
                Kernel::require($id>0 && in_array($target,['0','1'],true) && ($d['confirmed']??'')==='1','Confirma el cambio de estado de la iglesia.');
                $this->rows('UPDATE iglesias SET activo=? WHERE id=?',[(int)$target,$id]);
            } elseif ($action === 'church_remove_document') {
                $this->rows('UPDATE documentos_iglesia SET activo=0 WHERE id=? AND iglesia_id=?',[(int)($d['document_id']??0),$id]);
            } elseif ($action === 'church_document') {
                $label = Kernel::text($d,'document_name');
                $file = $d['document_file'] ?? [];
                Kernel::require(is_uploaded_file($file['tmp_name']??'') && (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])==='application/pdf','Selecciona un documento PDF.');
                $path = Upload::store($file,false,'documentos/iglesias');
                $this->k->onRollback(static fn() => unlink(Storage::path($path)));
                $this->rows('INSERT INTO documentos_iglesia(iglesia_id,nombre,archivo) VALUES(?,?,?)',[$id,$label,$path]);
            } else {
                $district = (int)($d['church_district']??0) ?: null;
                Kernel::require($district===null || $district>=1 && $district<= Districts::MAX,'Distrito inválido.');
                Kernel::require($u['district']===null || (int)$u['district']===$district,'Iglesia fuera de distrito.',403);
                $sector = (int)($d['sector_id']??0) ?: null;
                Kernel::require(!$sector || (bool)$this->rows('SELECT id FROM sectores_directorio WHERE id=? AND distrito=?',[$sector,$district]),'El sector debe corresponder al distrito.');
                $coords = [];
                foreach (['latitud'=>90,'longitud'=>180] as $label=>$limit) {
                    $v = trim((string)($d[$label]??''));
                    Kernel::require($v==='' || is_numeric($v) && abs((float)$v)<=$limit, 'Coordenadas GPS inválidas.');
                    $coords[] = $v==='' ? null : (float)$v;
                }
                Kernel::require(($coords[0]===null)===($coords[1]===null),'Captura ambas coordenadas.');
                $pastor = null;
                if (trim((string)($d['pastor_com']??''))!=='') {
                    $pastor = $this->k->one('SELECT m.id,p.district FROM members m JOIN persons p ON m.person_id=p.id WHERE m.com=? AND m.active=1',[$d['pastor_com']]);
                    Kernel::require($pastor && ($u['district']===null || (int)$u['district']===(int)$pastor['district']),'COM inexistente o fuera de distrito.');
                }
                $fields = ['numero_iglesia'=>Kernel::text($d,'numero_iglesia',60),'nombre'=>Kernel::text($d,'nombre'),
                    'distrito'=>$district,'sector_id'=>$sector,'es_mision'=>(int)!empty($d['es_mision']),
                    'latitud'=>$coords[0],'longitud'=>$coords[1],'pastor_id'=>$pastor['id']??null];
                foreach (['direccion'=>400,'colonia'=>190,'localidad'=>190,'estado'=>120,'codigo_postal'=>20,'telefono'=>60,'observaciones'=>10000] as $key=>$max) {
                    $fields[$key] = mb_substr(trim((string)($d[$key]??'')),0,$max) ?: null;
                }
                $legal = [];
                foreach (self::LEGAL as $field=>$label) $legal[$field] = mb_substr(trim((string)($d['legal_'.$field]??'')),0,2000);
                $fields['datos_juridicos'] = Kernel::json($legal);
                $pairs = implode(',',array_map(static fn($key)=>"`$key`=?",array_keys($fields)));
                if ($id) $this->rows("UPDATE iglesias SET $pairs WHERE id=?",[...array_values($fields),$id]);
                else {
                    $this->rows("INSERT INTO iglesias SET $pairs",array_values($fields));
                    $id = $this->k->id();
                }
            }
            $this->k->audit((int)$u['id'],$action,'church:'.$id);
            return $id;
        });
    }
}
