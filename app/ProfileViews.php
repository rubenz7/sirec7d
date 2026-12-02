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
        $groups = [['user','Datos personales y familiares',['apellido_paterno','apellido_materno','fecha_nacimiento','lugar_nacimiento','estado_civil','nombre_esposa']],['location-dot','Contacto y ubicación',['direccion_actual','colonia','ciudad','estado','codigo_postal','sector']],['certificate','Bautismo y nombramientos ministeriales',['bautizado','fecha_bautismo','lugar_bautismo','certificado_bautismo','fecha_obrero','oficiante_obrero','certificado_obrero','fecha_diacono','oficiante_diacono','certificado_diacono','fecha_ministro','oficiante_ministro','certificado_ministro','fecha_misionero','certificado_misionero']],['church','Servicio ministerial e iglesias',['estatus','numero_iglesia','nombre_iglesia','iglesia_asiste','finado','fecha_fallecimiento']],['graduation-cap','Estudios, ocupación y datos adicionales',['grado_estudios','ocupacion','profesion','discapacidad','tipo_discapacidad','diezma','frecuencia_diezmo','numero_imss','observaciones']]];
        if (!$profile) {
            echo '<p class="notice">Se muestran los datos básicos guardados. Este miembro aún no tiene ficha ampliada capturada.</p>';
        }
        foreach ($groups as [$icon,$title,$keys]) {
            echo '<section class="card profile-section"><h2>'.Icons::html($icon).' '.self::e($title).'</h2><dl class="detail-grid">';
            if ($icon === 'user') {
                echo $this->profileField('Nombre(s)', $r['first_name']).$this->profileField('Apellidos completos', $r['last_name']).$this->profileField('Consecutivo', $r['consecutivo'] ?? null);
            }
            foreach ($keys as $key) {
                [$label,$type] = MemberProfile::FIELDS[$key];
                $value = $profile[$key] ?? null;
                if ($type === 'bool' && $value !== null && $value !== '') {
                    $value = $value ? 'Sí' : 'No';
                }echo $this->profileField($label, $value);
            }if ($icon === 'location-dot') {
                echo $this->profileField('Correo electrónico', $r['email']).$this->profileField('Teléfono', $r['phone']).$this->profileField('País', $r['country_name']);
            }if ($icon === 'church') {
                echo $this->profileField('Es pastor', $r['pastor'] ? 'Sí' : 'No');
            }echo '</dl></section>';
        }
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
}
