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
        echo '<section class="card member-readonly profile-hero"><span class="profile-caption">EXPEDIENTE DE MIEMBRO</span><h2>'.self::e($r['com']).'</h2><p>'.self::status($r['grade']).' · Distrito '.self::e($r['district']).'</p><span class="profile-badge">'.($r['active'] ? 'Miembro activo' : 'Miembro inactivo').'</span>';
        $this->memberImages($r);
        echo '</section><div class="profile-sections">';
        if (!$profile) {
            echo '<p class="notice">Se muestran los datos básicos guardados. Este miembro aún no tiene ficha ampliada capturada.</p>';
        }
        echo '<p class="row-actions"><a class="button secondary" target="_blank" rel="noopener" href="'.self::e($this->url('member_credential',['id'=>$id])).'">'.Icons::html('print').' Imprimir credencial PDF</a></p>';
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
    private function memberImages(array $member): void
    {
        $id = (int)$member['id'];
        $photoName = (string)($member['photo']??'');
        $photo = preg_match('/^[a-f0-9]{48}\.(jpg|png|webp)$/D',$photoName) && is_file(Storage::path($photoName))
            ? $this->url('file',['name'=>$photoName]) : null;
        $signature = MemberCredential::signaturePath($member['firma_credencial']??null) ? $this->url('member_signature',['id'=>$id]) : null;
        echo '<div class="row-actions member-credentials-media">';
        foreach (['photo'=>['Foto',$photo,'image'],'signature'=>['Firma',$signature,'signature']] as $kind=>[$label,$src,$icon]) {
            $dialog = 'member-upload-'.$kind;
            echo '<div class="member-image-card"><strong>'.$label.'</strong>';
            echo $src ? '<img class="member-image-preview '.$kind.'" src="'.self::e($src).'" alt="'.$label.' del miembro">'
                : '<span class="member-image-preview '.$kind.'" aria-label="'.$label.' sin cargar">'.Icons::html($icon).'</span>';
            echo '<button type="button" class="secondary action-button" data-open-dialog="'.$dialog.'" aria-label="'.($src?'Cambiar '.$label:'Cargar '.$label).'">'
                .Icons::html($src?'pen-to-square':'upload').' '.($src?'Cambiar':$label).'</button></div>';
            echo '<dialog id="'.$dialog.'" class="operation-dialog" aria-labelledby="'.$dialog.'-title"><header><h2 id="'.$dialog.'-title">'.($src?'Cambiar ':'Cargar ').mb_strtolower($label).'</h2></header>';
            $this->form('member_image_save','member_view',['id'=>$id,'image_kind'=>$kind]);
            $formats = $kind==='signature' ? 'image/jpeg,image/png' : 'image/jpeg,image/png,image/webp';
            echo '<label class="full">Seleccionar imagen (menos de 4 MB)<input type="file" name="member_image" accept="'.$formats.'" required></label>';
            echo '<div class="form-actions"><button type="button" class="secondary" data-close-dialog>Cancelar</button><button type="submit">Guardar '.mb_strtolower($label).'</button></div></form></dialog>';
        }
        echo '</div>';
    }
    private function profileField(string $label, mixed $value): string
    {
        return '<div class="detail-field"><dt>'.self::e($label).'</dt><dd'.($value === null || $value === '' ? ' class="not-recorded"' : '').'>'.self::e($value === null || $value === '' ? 'No registrado' : $value).'</dd></div>';
    }
    private function memberDateField(string $key,string $label,?string $value = null,bool $required = false): void
    {
        $value = (string)($_SESSION['failed_values'][$key]??MemberProfile::displayDate($value)??'');
        echo '<label><span>'.self::e($label).($required?' <span class="required-mark" aria-hidden="true">*</span>':'').'</span>'.
            '<input type="text" name="'.self::e($key).'" pattern="[0-9]{2}-[0-9]{2}-[0-9]{4}" maxlength="10" placeholder="dd-mm-aaaa" title="Formato dd-mm-aaaa" value="'.self::e($value).'"'.
            ($required?' required':'').'></label>';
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
                        if (in_array($key,['numero_iglesia','nombre_iglesia'],true)) {
                            echo '<div data-member-church-field>';
                            $this->field($key,MemberProfile::FIELDS[$key][0],$profile[$key]??'','search');
                            echo '<div data-church-results role="status"></div></div>';
                        } else $this->profileFields([$key],$profile,$new);
                    } else {
                        [$label,$type] = MemberProfile::FIELDS[$key];
                        $value = $profile[$key]??null;
                        echo $this->profileField($label,match($type) {
                            'date'=>MemberProfile::displayDate($value),
                            'bool'=>$value===null ? null : ($value?'Sí':'No'),
                            default=>$value,
                        });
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
                        $this->select($key,$labels[$key],[''=>'Seleccionar…']+$grades,$v??'',true);
                        break;
                    case 'country':
                        $this->country($v??'MX',$row['country_name']??'México');
                        break;
                    case 'district':
                        $this->select($key,$labels[$key],[''=>'Seleccionar…']+Districts::options(),$v??($new ? $this->u['district']??'' : ''),true);
                        break;
                    case 'pastor':
                        $this->select($key,$labels[$key],[''=>'Seleccionar…','1'=>'Sí','0'=>'No'],$v===null?'':(int)$v,true);
                        break;
                    case 'active':
                        $this->check($key,$labels[$key],(bool)($v??($key==='active')));
                        break;
                    case 'consecutivo':
                        if (!$v && !$new) $this->field('member_sequence','Consecutivo','','number',true);
                        else echo '<label>Consecutivo <span class="required-mark" aria-hidden="true">*</span><input readonly value="'.self::e($v??'Se asignará al guardar').'"></label>';
                        break;
                    default:
                        $this->field($key,$labels[$key],$key==='photo'?'':$v,match($key){'photo'=>'file','email'=>'email',default=>'text'},in_array($key,['first_name','last_name'],true));
                }
            }
            if (!$edit) echo '</dl></section>';
        }
    }
}
