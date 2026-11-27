<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
use Concilio\{Kernel,Events};

function legacyUtc(string $local): string
{
    return (new DateTimeImmutable($local, new DateTimeZone('America/Mexico_City')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

$opt = getopt('', ['apply','source::','source-user::','source-password-env::','report::']);
$source = $opt['source'] ?? 'concilioserver';
Kernel::require((bool)preg_match('/^[a-zA-Z0-9_]+$/', $source), 'Base de origen inválida.');
$legacy = new PDO('mysql:host=127.0.0.1;dbname='.$source.';charset=utf8mb4', $opt['source-user'] ?? 'root', getenv($opt['source-password-env'] ?? 'CONCILIO_LEGACY_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$legacy->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$legacy->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
$tables = $legacy->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$data = [];
$manifest = [];
$issues = [];
foreach ($tables as $t) {
    $rows = $legacy->query("SELECT * FROM `$t`")->fetchAll();
    foreach ($rows as &$row) {
        foreach (array_keys($row) as $key) {
            if (preg_match('/pass|password|contras|clave$/i', $key) && !in_array($key, ['claveStaff'], true)) {
                unset($row[$key]);
            }
        }
    }unset($row);
    $data[$t] = $rows;
    $manifest[$t] = ['count' => count($rows),'sha256' => hash('sha256', Kernel::json($rows))];
}
$legacy->commit();
foreach ($data['miembros'] ?? [] as $m) {
    if (!in_array(strtoupper(trim($m['grado'])), ['MIN','DIAC','OI'], true)) {
        $issues[] = ['table' => 'miembros','id' => $m['id_miembro'],'issue' => 'Grado no reconocido; sólo archivo histórico.'];
    }
}
$seen = [];
foreach ($data['miembros'] ?? [] as $m) {
    $com = strtoupper(trim($m['com']));
    if (isset($seen[$com])) {
        $issues[] = ['table' => 'miembros','id' => $m['id_miembro'],'issue' => 'COM duplicada; revisar antes de activar.','com' => $com];
    }$seen[$com] = true;
}
$report = ['source' => $source,'mode' => isset($opt['apply']) ? 'apply' : 'dry-run','manifest' => $manifest,'issues' => $issues];
if (!isset($opt['apply'])) {
    echo Kernel::json($report)."\n";
    exit;
}
Kernel::require(!$k->one('SELECT id FROM legacy_imports WHERE source_db=?', [$source]), 'La fuente ya fue importada. No se duplicaron datos.');
$actor = $k->one("SELECT * FROM accounts WHERE role='superadmin' ORDER BY id LIMIT 1");
Kernel::require($actor !== null, 'Instala primero el superadministrador.');
$id = $k->tx(function () use ($k, $data, $manifest, $source, $actor, &$issues) {
    $dates = array_values(array_filter(array_column($data['conciliares'] ?? [], 'fechaRegistro')));
    sort($dates);
    $attendanceDates = [];
    foreach ($data['asistencia'] ?? [] as $a) {
        for ($d = 1;$d <= 7;$d++) {
            if (!empty($a['dia'.$d])) {
                $attendanceDates[] = $a['dia'.$d];
            }
        }
    }sort($attendanceDates);
    Kernel::require(count($dates) > 0 && count($attendanceDates) > 0, 'No hay fechas suficientes para determinar la edición histórica.');
    $year = substr($attendanceDates[0], 0, 4);
    $starts = $attendanceDates[0];
    $ends = end($attendanceDates);
    $event = new Events($k);
    $edition = $event->save($actor, ['title' => 'Concilio Ministerial '.$year,'slogan' => 'Historial importado de '.$source,'kind' => 'ordinario','starts_on' => $starts,'ends_on' => $ends,'registration_start' => $dates[0].'T00:00','registration_end' => end($dates).'T23:59','cost' => '1650.00','capacity_obrero' => 40,'capacity_diacono' => 60,'capacity_ministro' => 330,'max_payments' => 3,'primary_color' => '#142134','secondary_color' => '#425774','smtp_encryption' => 'tls','courtesy_label' => 'Cortesía / invitado','confirmation_message' => 'Hola {nombre}, recibimos tu inscripción a {edicion}.','duration_seconds' => 300]);
    $k->run('INSERT INTO legacy_imports(source_db,edition_id,manifest) VALUES(?,?,?)', [$source,$edition,Kernel::json($manifest)]);
    $import = $k->id();
    $link = function (string $table, string|int $old, int $new) use ($k, $import) {
        $k->run('INSERT INTO legacy_links(import_id,source_table,source_id,target_id) VALUES(?,?,?,?)', [$import,$table,(string)$old,$new]);
    };
    foreach ($data as $table => $rows) {
        foreach ($rows as $i => $row) {
            $pk = $row['id_miembro'] ?? $row['idConciliar'] ?? $row['idStaff'] ?? $row['idUser'] ?? $row['key'] ?? $row['idPago'] ?? ($i + 1);
            $json = Kernel::json($row);
            $k->run('INSERT INTO legacy_records(import_id,source_table,source_id,payload,payload_hash) VALUES(?,?,?,?,?)', [$import,$table,(string)$i,$json,hash('sha256', $json)]);
        }
    }
    $districtMap = [1=>1,2=>1,3=>3,4=>3,5=>3,6=>2,7=>2,8=>4,9=>5,10=>5,11=>4,12=>6,13=>6,14=>4,15=>7,16=>7,17=>4];
    $countries = [98 => ['ZZ','País por confirmar'],99 => ['ZZ','País por confirmar']];
    foreach ($data['distritos'] ?? [] as $dist) {
        $n = (int)$dist['numeroDistrito'];
        if ($n >= 90) {
            $countries[$n] = match($n) {
                90 => ['GT','Guatemala'],91 => ['US','Estados Unidos'],92 => ['HN','Honduras'],93 => ['GB','Reino Unido'],default => ['ZZ',$dist['nombreDistrito']]
            };
            if (in_array($n, [98,99], true)) { $countries[$n] = ['ZZ','País por confirmar']; }
        }
    }
    $memberMap = [];
    $comMap = [];
    $duplicateCom = [];
    $person = function (array $row) use ($k, $countries, $districtMap) {
        $dto = (int)($row['distrito'] ?? 0);
        [$country,$name] = $countries[$dto] ?? ['MX','México'];
        $email = filter_var($row['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $row['email'] : null;
        Kernel::require($country !== 'MX' || $dto === 0 || isset($districtMap[$dto]), 'Distrito histórico no reconocido.');
        $k->run('INSERT INTO persons(first_name,last_name,country,country_name,district,email,phone,tipo_persona) VALUES(?,?,?,?,?,?,?,?)', [trim($row['nombre']),trim($row['apellidos']),$country,$name,$country === 'MX' ? ($districtMap[$dto] ?? null) : null,$email,$row['tel'] ?? null,$country === 'MX' ? 'miembro' : 'invitado']);
        return $k->id();
    };
    $grades = ['MIN' => 'ministro','DIAC' => 'diacono','OI' => 'obrero','1' => 'obrero','2' => 'diacono','3' => 'ministro'];
    foreach ($data['miembros'] ?? [] as $m) {
        $com = strtoupper(trim($m['com']));
        $g = $grades[strtoupper(trim($m['grado']))] ?? null;
        if (!$g || !$com) {
            continue;
        }if (isset($comMap[$com])) {
            $memberMap[$m['id_miembro']] = $comMap[$com];
            $duplicateCom[$com] = true;
            continue;
        }$pid = $person($m);
        $k->run('INSERT INTO members(person_id,com,grade) VALUES(?,?,?)', [$pid,$com,$g]);
        $memberMap[$m['id_miembro']] = $comMap[$com] = $pid;
        $link('miembros', $m['id_miembro'], $pid);
    }
    foreach ($duplicateCom as $com => $_) {
        $k->run('UPDATE members SET active=0 WHERE com=?', [$com]);
    }
    $regMap = [];
    $staffMap = [];
    $seatUsed = [];
    $copyImage = function (?string $name) use (&$issues): ?string {
        if (!$name || $name === '0') {
            return null;
        }$file = dirname(__DIR__, 2).'/concilio25/img/fotos/'.basename($name);
        if (!is_file($file)) {
            return null;
        }$size = @getimagesize($file);
        if (!$size || $size[0] * $size[1] > 24000000) {
            return null;
        }$img = @imagecreatefromstring(file_get_contents($file));
        if (!$img) {
            return null;
        }$new = bin2hex(random_bytes(24)).'.jpg';
        imagejpeg($img, dirname(__DIR__).'/storage/uploads/'.$new, 88);
        imagedestroy($img);
        return $new;
    };
    $addReg = function (array $row, bool $staff) use ($k, $actor, $edition, $grades, $person, $copyImage, &$comMap, &$regMap, &$staffMap, &$seatUsed, &$issues, $link) {
        $com = strtoupper(trim($row[$staff ? 'claveStaff' : 'com']));
        $pid = $staff ? $person($row) : ($comMap[$com] ?? null);
        $grade = $grades[(string)$row['grado']] ?? 'obrero';
        if (!$pid) {
            $pid = $person($row);
            if (!$staff) {
                $k->run('INSERT INTO members(person_id,com,grade,pastor) VALUES(?,?,?,?)', [$pid,$com,$grade,(int)(strtolower($row['pastor'] ?? '') === 'si')]);
                $comMap[$com] = $pid;
            }
        }
        $p = $k->one('SELECT * FROM persons WHERE id=?', [$pid]);
        $photo = $copyImage($row['foto'] ?? null);
        if ($photo) {
            $k->run('UPDATE persons SET photo=? WHERE id=?', [$photo,$pid]);
        }
        $old = $k->one('SELECT id FROM registrations WHERE edition_id=? AND person_id=?', [$edition,$pid]);
        if ($old) {
            $issues[] = ['table' => 'conciliares','id' => $row['idConciliar'],'issue' => 'Inscripción duplicada conservada en archivo.'];
            $regMap[$row['idConciliar']] = $old['id'];
            return;
        }
        $k->run("INSERT INTO registrations(edition_id,person_id,participant_type,status,grade,district,country,courtesy,cost_cents,qr_token,snapshot,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)", [$edition,$pid,$staff ? 'staff' : 'conciliar',$staff || !empty($row['validado']) || (int)($row['statusRegistro'] ?? 0) === 4 ? 'approved' : 'pending',$grade,$p['district'],$p['country'],(int)($p['country'] !== 'MX'),$p['country'] === 'MX' ? 165000 : 0,bin2hex(random_bytes(24)),Kernel::json($row),$actor['id'],legacyUtc(($row['fechaRegistro'] ?: date('Y-m-d')).' 12:00:00')]);
        $rid = $k->id();
        (new Concilio\Registry($k))->pendingAccount($pid);
        $oldid = $row[$staff ? 'claveStaff' : 'idConciliar'];
        if ($staff) {
            $staffMap[$oldid] = $rid;
        } else {
            $regMap[$oldid] = $rid;
        }$link($staff ? 'staff' : 'conciliares', $staff ? $row['idStaff'] : $oldid, $rid);
        $seat = (int)($row['asiento'] ?? 0);
        if ($seat > 0) {
            $k->run("INSERT IGNORE INTO seats(edition_id,table_label,label) VALUES(?,'Legado',?)", [$edition,(string)$seat]);
            $s = $k->one("SELECT id FROM seats WHERE edition_id=? AND table_label='Legado' AND label=?", [$edition,(string)$seat]);
            if (!isset($seatUsed[$seat])) {
                $k->run('INSERT INTO seat_assignments(seat_id,edition_id,registration_id) VALUES(?,?,?)', [$s['id'],$edition,$rid]);
                $seatUsed[$seat] = true;
            } else {
                $issues[] = ['table' => 'conciliares','id' => $oldid,'issue' => 'Asiento duplicado; conservado en archivo sin asignar.'];
            }
        }
    };
    foreach ($data['conciliares'] ?? [] as $r) {
        $addReg($r, false);
    }foreach ($data['staff'] ?? [] as $r) {
        $addReg($r, true);
    }
    foreach ($data['pagos'] ?? [] as $p) {
        $reg = $regMap[$p['idConciliar']] ?? null;
        if (!$reg) {
            continue;
        }for ($i = 1;$i <= 3;$i++) {
            if ((int)($p['total'.$i] ?? 0) <= 0) {
                continue;
            }$val = null;
            foreach ($data['validacionregistro'] ?? [] as $v) {
                if ($v['idConciliar'] == $p['idConciliar']) {
                    $val = $v;
                    break;
                }
            }$status = !empty($val['valPago'.$i]) ? 'confirmed' : 'pending';
            $k->run('INSERT INTO payments(registration_id,amount_cents,reference,status,idempotency_key,created_by,created_at) VALUES(?,?,?,?,?,?,?)', [$reg,(int)$p['total'.$i] * 100,(string)($p['ref'.$i] ?? 'Importado'),$status,'legacy-'.$p['idPago'].'-'.$i,$actor['id'],legacyUtc(($p['fechaPago'.$i] ?: date('Y-m-d')).' 12:00:00')]);
        }
    }
    foreach ($data['asistencia'] ?? [] as $a) {
        $rid = $regMap[$a['idConciliar']] ?? null;
        if (!$rid) {
            continue;
        }for ($d = 1;$d <= 7;$d++) {
            if (!empty($a['dia'.$d])) {
                $k->run('INSERT IGNORE INTO attendance(registration_id,attended_on,scanned_by,created_at) VALUES(?,?,?,?)', [$rid,$a['dia'.$d],$actor['id'],legacyUtc($a['dia'.$d].' '.($a['hora'.$d] ?: '00:00:00'))]);
            }
        }
    }
    $serviceMap = [];
    foreach (['comidas' => ['conciliar','Comida'], 'desayunostaff' => ['staff','Desayuno'],'comidastaff' => ['staff','Comida'],'cenastaff' => ['staff','Cena']] as $table => [$aud,$title]) {
        foreach ($data[$table] ?? [] as $m) {
            $rid = $aud === 'staff' ? ($staffMap[$m['claveStaff']] ?? null) : ($regMap[$m['idConciliar']] ?? null);
            if (!$rid) {
                continue;
            }for ($d = 1;$d <= 7;$d++) {
                if (empty($m['dia'.$d])) {
                    continue;
                }$day = $m['dia'.$d];
                $key = $table.$day;
                if (!isset($serviceMap[$key])) {
                    $k->run('INSERT INTO meal_services(edition_id,title,audience,starts_at,ends_at) VALUES(?,?,?,?,?)', [$edition,$title.' (histórico)',$aud,legacyUtc($day.' 00:00:00'),legacyUtc($day.' 23:59:59')]);
                    $serviceMap[$key] = $k->id();
                }$k->run('INSERT IGNORE INTO meal_claims(service_id,registration_id,edition_id,scanned_by,created_at) VALUES(?,?,?,?,?)', [$serviceMap[$key],$rid,$edition,$actor['id'],legacyUtc($day.' '.($m['hora'.$d] ?: '00:00:00'))]);
            }
        }
    }
    foreach ($data['usuarios'] ?? [] as $a) {
        $name = 'legacy:'.$a['usuario'];
        if ($k->one('SELECT id FROM accounts WHERE username=?', [$name])) {
            continue;
        }$caps = (int)$a['nivel'] === 3 ? ['registrations','payments','seats'] : ['members','registrations','payments','seats','scan','users'];
        $oldDistrict = (int)$a['distrito'];
        Kernel::require((int)$a['nivel'] !== 3 || isset($districtMap[$oldDistrict]), 'Distrito histórico de administrador no reconocido.');
        $k->run("INSERT INTO accounts(username,password_hash,role,district,capabilities,active,must_reset) VALUES(?,?,'admin',?,?,0,1)", [$name,password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),(int)$a['nivel'] === 3 ? $districtMap[$oldDistrict] : null,Kernel::json($caps)]);
        $link('usuarios', $a['idUser'], $k->id());
    }
    $k->audit((int)$actor['id'], 'legacy.import', 'import:'.$import, ['source' => $source,'edition' => $edition,'manifest' => $manifest,'issues' => count($issues),'timezone_normalized' => true]);
    return $import;
});
$report['import_id'] = $id;
$report['issues'] = $issues;
$report['target'] = ['persons' => (int)$k->one('SELECT COUNT(*) n FROM persons')['n'],'registrations' => (int)$k->one('SELECT COUNT(*) n FROM registrations')['n'],'attendance' => (int)$k->one('SELECT COUNT(*) n FROM attendance')['n'],'meal_claims' => (int)$k->one('SELECT COUNT(*) n FROM meal_claims')['n']];
$reportFile = $opt['report'] ?? dirname(__DIR__).'/storage/import-report.json';
file_put_contents($reportFile, Kernel::json($report));
echo 'Importación terminada. Informe: '.$reportFile."\n";
