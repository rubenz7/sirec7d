<?php

declare(strict_types=1);

namespace Concilio;

trait ProfileViews
{
    private function groupedMember(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $r = (new MemberDocuments($this->k))->member($this->u, $id);
        $s = $this->k->db->prepare('SELECT * FROM fichas_miembro WHERE miembro_id=?');
        $s->execute([$id]);
        $profile = $s->fetch() ?: [];
        $this->start($r['first_name'].' '.$r['last_name'], 'Consulta de miembro · '.$r['com']);
        echo '<section class="card member-readonly profile-hero"><div class="record-person"><img class="record-photo" src="'.self::e($r['photo'] ? '?page=file&name='.$r['photo'] : 'assets/images/design/user-placeholder.svg').'" alt="Fotografía del miembro" data-photo-view><div><span class="profile-caption">EXPEDIENTE DE MIEMBRO · CONSULTA</span><h2>'.self::e($r['com']).'</h2><p>'.self::status($r['grade']).' · Distrito '.self::e($r['district']).'</p><span class="profile-badge">'.($r['active'] ? 'Miembro activo' : 'En papelera / inactivo').'</span></div></div></section><div class="profile-sections">';
        if (!$profile) {
            echo '<p class="notice">Se muestran los datos básicos guardados. Este miembro aún no tiene ficha ampliada capturada.</p>';
        }
        $this->memberFields($r,$profile,false);
        echo '<section class="card profile-section"><h2>'.Icons::html('folder-open').' Documentos</h2>';
        $documents = $this->k->all('SELECT * FROM documentos_miembro WHERE miembro_id=? AND fecha_eliminacion IS NULL ORDER BY id', [$id]);
        if (!$documents) {
            echo '<p class="muted">No hay documentos cargados.</p>';
        }foreach ($documents as $d) {
            echo '<p><a class="button secondary" href="?page=file&amp;name='.self::e($d['filename']).'" target="_blank" rel="noopener">'.Icons::html('eye').' '.self::e($d['nombre']).'</a></p>';
        }echo '</section>';
        $this->pastoralDetails($id);
        echo '</div>';
        $this->link('members', 'Volver al directorio');
        $this->end();
    }
    private function profileField(string $label, mixed $value): string
    {
        return '<div class="detail-field"><dt>'.self::e($label).'</dt><dd'.($value === null || $value === '' ? ' class="not-recorded"' : '').'>'.self::e($value === null || $value === '' ? 'No registrado' : $value).'</dd></div>';
    }
    private function memberFields(array $row,array $profile,bool $edit): void
    {
        $new = empty($row['id']);
        $profile['bautizado'] ??= $new ? 1 : null;
        $educationSource = null;
        if (!$new && empty($profile['grado_estudios'])) {
            $imported = (new PastoralDirectory($this->k))->rows('SELECT datos_origen FROM datos_pastorales WHERE miembro_id=?',[$row['id']])[0]['datos_origen']??null;
            $educationSource = trim((string)(json_decode($imported??'{}',true)['Escolaridad']??''));
        }
        $groups = [
            'Identificación' => ['first_name','last_name','fecha_nacimiento','lugar_nacimiento','consecutivo','grade'],
            'Datos personales, familiares y contacto' => ['estado_civil','nombre_esposa','email','phone','direccion_actual','colonia','ciudad','estado','codigo_postal','country','district','sector','photo'],
            'Bautismo y nombramientos ministeriales' => ['bautizado','fecha_bautismo','lugar_bautismo','certificado_bautismo','fecha_obrero','oficiante_obrero','certificado_obrero','fecha_diacono','oficiante_diacono','certificado_diacono','fecha_ministro','oficiante_ministro','certificado_ministro','fecha_misionero','oficiante_misionero','certificado_misionero'],
            'Servicio ministerial e iglesias' => ['estatus','pastor','numero_iglesia','nombre_iglesia','iglesia_asiste','finado','fecha_fallecimiento','active'],
            'Estudios, ocupación y datos adicionales' => ['grado_estudios','ocupacion','profesion','discapacidad','tipo_discapacidad','diezma','frecuencia_diezmo','numero_imss','observaciones'],
        ];
        $labels = ['first_name'=>'Nombre(s)','last_name'=>'Apellidos','consecutivo'=>'Consecutivo','grade'=>'Grado ministerial','email'=>'Correo electrónico',
            'phone'=>'Teléfono','country'=>'País','district'=>'Distrito','photo'=>'Fotografía','pastor'=>'Es pastor','active'=>'Miembro activo'];
        foreach ($groups as $title=>$fields) {
            echo $edit ? '<h3 class="full">'.self::e($title).'</h3>' : '<section class="card profile-section"><h2>'.self::e($title).'</h2><dl class="detail-grid">';
            foreach ($fields as $key) {
                if ($key==='fecha_fallecimiento' && !$edit && empty($profile['finado']) && empty($profile[$key])) continue;
                if (isset(MemberProfile::FIELDS[$key])) {
                    if ($edit) {
                        $this->profileFields([$key],$profile,$new);
                    } else {
                        [$label,$type] = MemberProfile::FIELDS[$key];
                        $value = $profile[$key]??null;
                        echo $this->profileField($label,$type==='bool' && $value!==null ? ($value?'Sí':'No') : $value);
                    }
                    if ($key==='grado_estudios' && $educationSource) {
                        echo $edit ? '<p class="full">Escolaridad en Access: '.self::e($educationSource).'</p>'
                            : $this->profileField('Escolaridad en Access',$educationSource);
                    }
                    continue;
                }
                $v = $row[$key]??null;
                if (!$edit) {
                    $v = match ($key) {
                        'grade'=>self::$gradeNames[$v]??$v,'country'=>$row['country_name']??$v,
                        'pastor','active'=>$v===null ? null : ($v?'Sí':'No'),
                        'photo'=>$v ? 'Registrada' : null, default=>$v,
                    };
                    echo $this->profileField($labels[$key],$v);
                    continue;
                }
                switch ($key) {
                    case 'grade':
                        $grades = (new PastoralDirectory($this->k))->grades();
                        if ($v && isset(self::$gradeNames[$v])) $grades += [$v=>self::$gradeNames[$v]];
                        $this->select($key,$labels[$key],$grades,$v??'obrero');
                        break;
                    case 'country':
                        $this->country($v??'MX',$row['country_name']??'México');
                        break;
                    case 'district':
                        $this->select($key,$labels[$key],[''=>'Sin asignar']+array_combine(range(1,17),range(1,17)),$v??($new ? $this->u['district']??1 : ''));
                        break;
                    case 'pastor': case 'active':
                        $this->check($key,$labels[$key],(bool)($v??($key==='active')));
                        break;
                    case 'consecutivo':
                        echo '<label>Consecutivo<input readonly value="'.self::e($v??($new?'Se asignará al guardar':'Pendiente de verificar')).'"></label>';
                        break;
                    default:
                        $this->field($key,$labels[$key],$key==='photo'?'':$v,match($key){'photo'=>'file','email'=>'email',default=>'text'},in_array($key,['first_name','last_name'],true));
                }
            }
            if (!$edit) echo '</dl></section>';
        }
    }
}
