<?php

declare(strict_types=1);

namespace Concilio;

final class BadgeLayouts
{
    public const FIELDS = ['nombre' => 'Nombre completo','com' => 'COM / clave','distrito' => 'Distrito / invitado','grado' => 'Grado ministerial','pais' => 'País','asiento' => 'Mesa y asiento','edicion' => 'Título del evento','lema' => 'Lema','telefono' => 'Teléfono','correo' => 'Correo','area' => 'Área de personal'];
    public const IMAGES = ['foto' => 'Fotografía','qr' => 'Código QR','logo_evento' => 'Logo del evento','logo_institucional' => 'Logo institucional'];
    public static function defaults(): array
    {
        $base = ['font' => 16,'color' => '#142134','background' => 'transparent','bold' => false,'align' => 'center'];
        $items = [];
        foreach ([
            ['id' => 'logo','kind' => 'image','image' => 'logo_evento','x' => 10,'y' => 3,'w' => 80,'h' => 13],
            ['id' => 'edicion','kind' => 'field','field' => 'edicion','x' => 7,'y' => 17,'w' => 86,'h' => 8,'font' => 14,'bold' => true],
            ['id' => 'foto','kind' => 'image','image' => 'foto','x' => 8,'y' => 27,'w' => 33,'h' => 28],
            ['id' => 'qr','kind' => 'image','image' => 'qr','x' => 57,'y' => 28,'w' => 34,'h' => 24],
            ['id' => 'nombre','kind' => 'field','field' => 'nombre','x' => 6,'y' => 58,'w' => 88,'h' => 13,'font' => 23,'bold' => true],
            ['id' => 'grado','kind' => 'field','field' => 'grado','x' => 7,'y' => 73,'w' => 86,'h' => 6,'font' => 17],
            ['id' => 'distrito','kind' => 'field','field' => 'distrito','x' => 7,'y' => 80,'w' => 86,'h' => 5,'font' => 15],
            ['id' => 'asiento','kind' => 'field','field' => 'asiento','x' => 7,'y' => 86,'w' => 86,'h' => 5,'font' => 14,'bold' => true],
            ['id' => 'clave','kind' => 'field','field' => 'com','x' => 7,'y' => 93,'w' => 86,'h' => 5,'font' => 13]
        ] as $item) {
            $items[] = array_replace($base, $item);
        }
        return ['width' => 100,'height' => 150,'background' => '#ffffff','items' => $items];
    }
    public static function validate(string $json, array $settings, ?array $fields = null): array
    {
        $allowedFields = $fields ?? self::FIELDS;
        $d = json_decode($json, true);
        Kernel::require(is_array($d) && isset($d['items']) && is_array($d['items']) && count($d['items']) <= 60, 'El diseño admite hasta 60 elementos.');
        $width = (float)($d['width'] ?? 0);
        $height = (float)($d['height'] ?? 0);
        Kernel::require($width >= 50 && $width <= 210 && $height >= 60 && $height <= 297, 'Medidas de acreditación inválidas.');
        $bg = (string)($d['background'] ?? '#ffffff');
        Kernel::require((bool)preg_match('/^#[A-Fa-f0-9]{6}$/', $bg), 'Color de fondo inválido.');
        $items = [];
        $ids = [];
        $assets = array_column($settings['badge_assets'] ?? [], 'file');
        foreach ($d['items'] as $i) {
            $id = (string)($i['id'] ?? '');
            $kind = $i['kind'] ?? '';
            Kernel::require((bool)preg_match('/^[a-zA-Z0-9_-]{1,50}$/', $id) && !isset($ids[$id]) && in_array($kind, ['field','text','image'], true), 'Elemento de diseño inválido.');
            $ids[$id] = true;
            $out = ['id' => $id,'kind' => $kind];
            $out['fit'] = in_array($i['fit'] ?? 'contain', ['contain','fill'], true) ? ($i['fit'] ?? 'contain') : 'contain';
            foreach (['x','y','w','h','font'] as $n) {
                Kernel::require(is_numeric($i[$n] ?? null), 'La posición o tamaño del elemento no es válido.');
                $out[$n] = (float)$i[$n];
            }Kernel::require($out['x'] >= 0 && $out['y'] >= 0 && $out['w'] >= 2 && $out['h'] >= 2 && $out['x'] + $out['w'] <= 100.01 && $out['y'] + $out['h'] <= 100.01 && $out['font'] >= 8 && $out['font'] <= 72, 'Un elemento queda fuera de la acreditación.');
            foreach (['color','background'] as $c) {
                $out[$c] = (string)($i[$c] ?? ($c === 'color' ? '#142134' : 'transparent'));
                Kernel::require(($c === 'background' && $out[$c] === 'transparent') || (bool)preg_match('/^#[a-fA-F0-9]{6}$/', $out[$c]), 'Color del elemento inválido.');
            }$out['bold'] = !empty($i['bold']);
            $out['align'] = in_array($i['align'] ?? '', ['left','center','right'], true) ? $i['align'] : 'center';
            if ($kind === 'field') {
                Kernel::require(isset($allowedFields[$i['field'] ?? '']), 'Campo dinámico desconocido.');
                $out['field'] = $i['field'];
            } elseif ($kind === 'image') {
                $image = (string)($i['image'] ?? '');
                Kernel::require(isset(self::IMAGES[$image]) || in_array($image, $assets, true), 'La imagen no pertenece a los recursos de la edición.');
                $out['image'] = $image;
            } else {
                $out['text'] = mb_substr((string)($i['text'] ?? ''), 0, 500);
            }$items[] = $out;
        }return['width' => $width,'height' => $height,'background' => $bg,'items' => $items];
    }
    public static function layout(array $settings, string $slot = 'badge_layout'): array
    {
        if (isset($settings[$slot])) {
            return$settings[$slot];
        }$layout = self::defaults();
        if ($slot === 'badge_layout_staff') {
            foreach ($layout['items'] as &$item) {
                if (($item['field'] ?? '') === 'asiento') {
                    $item['field'] = 'area';
                }
            }
        }return$layout;
    }
    public static function context(Kernel $k, array $u, int $edition, ?int $registration = null): array
    {
        $event = (new Events($k))->edition($edition);
        if ($registration) {
            $r = (new Registry($k))->accessible($u, $registration);
            Kernel::require((int)$r['edition_id'] === $edition, 'Acreditación de otra edición.', 403);
        } else {
            Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador ve muestras del diseñador.', 403);
            $id = $k->one("SELECT id FROM registrations WHERE edition_id=? AND status<>'cancelled' ORDER BY participant_type,id DESC LIMIT 1", [$edition]);
            $r = $id ? (new Registry($k))->accessible($u, (int)$id['id']) : null;
        }
        $s = $event['settings'];
        $file = static fn (?string $name, string $fallback) => $name ? '?page=file&name='.rawurlencode($name) : $fallback;
        $contact = $r ? $k->one('SELECT email,phone FROM persons WHERE id=?', [$r['person_id']]) : [];
        $seat = $r ? $k->one('SELECT s.table_label,s.label FROM seats s JOIN seat_assignments a ON a.seat_id=s.id WHERE a.registration_id=?', [$r['id']]) : null;
        $values = ['nombre' => $r ? trim($r['first_name'].' '.$r['last_name']) : 'María Elena Pérez López','com' => $r['com'] ?? 'PELM7001011234','distrito' => $r ? ($r['district'] ? 'Distrito '.$r['district'] : 'Invitado · '.$r['country_name']) : 'Distrito 4','grado' => $r ? ($r['participant_type'] === 'staff' ? 'Personal' : View::status($r['grade'])) : 'Ministro','pais' => $r['country_name'] ?? 'México','asiento' => $seat ? 'Mesa '.$seat['table_label'].' / Asiento '.$seat['label'] : ($r ? 'Por asignar' : 'Mesa 5 / Asiento 63'),'edicion' => $event['title'],'lema' => $event['slogan'],'telefono' => $contact['phone'] ?? '777 000 0000','correo' => $contact['email'] ?? 'conciliar@ejemplo.mx','area' => $r ? (json_decode($r['snapshot'], true)['staff_role'] ?? '') : ''];
        $institution = $file($s['institution_logo'] ?? null, 'assets/images/logos/institucion.png');
        $images = ['foto' => ['url' => $file($r['photo'] ?? null, 'assets/images/design/user-placeholder.svg'),'background' => 'transparent'],'qr' => ['url' => $r ? '?page=qr&id='.$r['id'] : 'assets/images/design/qr-example.png','background' => '#ffffff'],'logo_evento' => ['url' => $file($s['logo'] ?? null, $institution),'background' => empty($s['logo']) ? '#142134' : 'transparent'],'logo_institucional' => ['url' => $institution,'background' => '#142134']];
        foreach ($s['badge_assets'] ?? [] as $a) {
            $images[$a['file']] = ['url' => '?page=file&name='.$a['file'],'background' => 'transparent'];
        }
        return ['registration_id' => $r['id'] ?? null,'values' => $values,'images' => $images];
    }
    public static function html(array $layout, array $context, bool $designer = false): string
    {
        $html = '<div class="badge-canvas" data-badge-canvas>';
        foreach ($layout['items'] as $index => $item) {
            $image = $item['kind'] === 'image' ? ($context['images'][$item['image']] ?? null) : null;
            $dark = $image && $image['background'] === '#142134' ? ' badge-image-dark' : '';
            $html .= '<div class="badge-item badge-item-'.$index.$dark.'" data-badge-id="'.View::e($item['id']).'">';
            if ($image) {
                $html .= '<img alt="'.View::e(self::IMAGES[$item['image']] ?? 'Imagen del diseño').'" src="'.View::e($image['url']).'">';
            } elseif ($item['kind'] !== 'image') {
                $html .= '<span>'.View::e($item['kind'] === 'field' ? ($context['values'][$item['field']] ?? '') : $item['text']).'</span>';
            }$html .= '</div>';
        }return$html.'</div>';
    }
    public static function css(array $layout): string
    {
        $css = '.badge-canvas{position:relative;width:'.$layout['width'].'mm;height:'.$layout['height'].'mm;background:'.$layout['background'].';overflow:hidden;box-shadow:0 4px 20px #193d6022}.badge-item{position:absolute;display:flex;align-items:center;box-sizing:border-box;overflow:hidden;white-space:pre-wrap;line-height:1.15}.badge-item span{width:100%}.badge-item img{width:100%;height:100%;object-fit:contain}.badge-item img[alt="Fotografía"]{object-fit:cover}';
        foreach ($layout['items'] as $index => $i) {
            $css .= '.badge-item-'.$index.'{left:'.$i['x'].'%;top:'.$i['y'].'%;width:'.$i['w'].'%;height:'.$i['h'].'%;font-size:'.$i['font'].'px;color:'.$i['color'].';background:'.$i['background'].';font-weight:'.($i['bold'] ? 700 : 400).';text-align:'.$i['align'].'}.badge-item-'.$index.' img{object-fit:'.(($i['fit'] ?? 'contain') === 'fill' ? 'fill' : 'contain').'}';
        }return$css.'.badge-canvas .badge-image-dark{background:#142134}@media print{@page{size:'.$layout['width'].'mm '.$layout['height'].'mm;margin:0}.badge-canvas{box-shadow:none;margin:0!important}.badge-print-sheet{margin:0!important}body .sidebar,body .topbar,body footer,body .page-heading{display:none!important}body main,body .workspace{padding:0!important;margin:0!important}body .shell{display:block!important}}';
    }
    public static function upload(Kernel $k, array $u, int $edition, array $file): array
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador carga recursos de acreditación.', 403);
        return$k->tx(function () use ($k, $u, $edition, $file) {
            $e = $k->one('SELECT settings FROM editions WHERE id=? FOR UPDATE', [$edition]);
            Kernel::require($e !== null, 'Edición no encontrada.', 404);
            $name = Upload::store($file, true, 'identidad/acreditaciones');
            $k->onRollback(static function () use ($name) {
                $p = Storage::path($name);
                if (is_file($p)) {
                    unlink($p);
                }
            });
            $settings = json_decode($e['settings'], true);
            $item = ['file' => $name,'title' => DocumentRules::original($file)];
            $settings['badge_assets'][] = $item;
            $k->run('UPDATE editions SET settings=? WHERE id=?', [Kernel::json($settings),$edition]);
            $k->audit((int)$u['id'], 'badge.asset', 'edition:'.$edition, ['file' => $name]);
            return$item;
        });
    }
}
