<?php

declare(strict_types=1);

namespace Concilio;

final class Registry
{
    public function __construct(private Kernel $k)
    {
    }
    public function member(array $u, array $d): int
    {
        Auth::demand($u, 'members');
        $id = (int)($d['id'] ?? 0);
        $hasProfile = array_key_exists('fecha_nacimiento', $d) || array_key_exists('apellido_paterno', $d);
        $profile = $hasProfile ? MemberProfile::validate($d, !$id) : null;
        if ($hasProfile && !array_key_exists('last_name',$d)) {
            $surname = trim(($profile['apellido_paterno'] ?? '').' '.($profile['apellido_materno'] ?? ''));
            if ($surname !== '' || !$id) $d['last_name'] = $surname;
        }
        $old = $id ? $this->k->one('SELECT m.*,p.district,p.last_name FROM members m JOIN persons p ON p.id=m.person_id WHERE m.id=?', [$id]) : null;
        if ($id) {
            Kernel::require($old !== null, 'Miembro inexistente.', 404);
            Kernel::require($old['eliminado_definitivo_el'] === null, 'El miembro fue eliminado definitivamente.', 409);
            Kernel::require(!$this->k->one("SELECT id FROM papelera WHERE tipo='miembro' AND objeto_id=? AND estado='pendiente'", [$id]), 'Restaura el miembro desde la papelera antes de editarlo.', 409);
        }
        if ($old && $u['district'] !== null) {
            Kernel::require((int)$old['district'] === (int)$u['district'], 'Miembro fuera de distrito.', 403);
        }
        if ($old && isset($surname) && $surname === '') $d['last_name'] = $old['last_name'];
        $district = empty($d['district']) ? null : (int)$d['district'];
        $country = strtoupper(Kernel::text($d, 'country', 2));
        $countryName = \Locale::getDisplayRegion('-'.$country, 'es');
        Kernel::require($countryName !== $country, 'País inválido.');
        $d['country_name'] = $countryName;
        Kernel::require((bool)preg_match('/^[A-Z]{2}$/', $country), 'Usa el código ISO del país.');
        Kernel::require($country !== 'MX' || $district !== null && $district >= 1 && $district <= Districts::MAX, 'Selecciona un distrito del 1 al 7.');
        if ($u['district'] !== null) {
            Kernel::require($district === (int)$u['district'], 'Distrito fuera de alcance.', 403);
        }
        $grade = $d['grade'] ?? '';
        $grades = (new PastoralDirectory($this->k))->grades();
        Kernel::require(isset($grades[$grade]) || $old && $grade === $old['grade'], 'Grado inválido.');
        $email = trim((string)($d['email'] ?? ''));
        Kernel::require($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 'Correo inválido.');
        $photo = !empty($d['photo']) ? Upload::store($d['photo'], true, 'fotografias') : null;
        return $this->k->tx(function () use ($u, $d, $id, $old, $district, $country, $grade, $email, $photo, $profile) {
            $com = $old['com'] ?? ($profile ? '' : Kernel::text($d, 'com', 60));
            $church = null;
            if (!empty($d['ficha_completa']) && !empty($d['pastor'])) {
                $number = trim((string)($d['numero_iglesia']??''));
                [$scope,$params] = Auth::scope($u,'i');
                $statement = $this->k->db->prepare('SELECT id,numero_iglesia,nombre FROM iglesias i WHERE i.numero_iglesia=? AND i.activo=1 AND i.eliminado_definitivo_el IS NULL'.PastoralDirectory::outsideTrash().Schema::sql($scope));
                $statement->execute([$number,...$params]);
                $church = $statement->fetch();
                Kernel::require((bool)$church,'Selecciona una iglesia activa del directorio.');
                $profile['numero_iglesia'] = $church['numero_iglesia'];
                $profile['nombre_iglesia'] = $church['nombre'];
            }
            if (!$old && $profile) {
                $sequence = $this->k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='com' FOR UPDATE");
                $next = (int)$sequence['valor'] + 1;
                Kernel::require($next <= 9999, 'Se agotó el consecutivo de cuatro cifras. Solicita una revisión del formato antes de continuar.');
                $this->k->run("UPDATE consecutivos SET numero=? WHERE nombre='com'", [$next]);
                [$firstSurname,$secondSurname] = !empty($profile['apellido_paterno'])
                    ? [$profile['apellido_paterno'],$profile['apellido_materno'] ?? '']
                    : MemberProfile::surnameParts(Kernel::text($d,'last_name',140));
                $com = MemberProfile::com($firstSurname,$secondSurname,Kernel::text($d,'first_name',100),$profile['fecha_nacimiento'],$next);
            }
            $p = [Kernel::text($d, 'first_name', 100),Kernel::text($d, 'last_name', 140),$country,Kernel::text($d, 'country_name', 100),$district,mb_substr((string)($d['phone'] ?? ''), 0, 40),$email];
            if ($old) {
                $pid = $old['person_id'];
                $p[] = $pid;
                $this->k->run('UPDATE persons SET first_name=?,last_name=?,country=?,country_name=?,district=?,phone=?,email=? WHERE id=?', $p);
                $this->k->run('UPDATE members SET grade=?,pastor=?,active=? WHERE id=?', [$grade,(int)!empty($d['pastor']),(int)!empty($d['active']),$id]);
                if (!empty($d['ficha_completa']) && !$old['consecutivo']) {
                    $number = (string)($d['member_sequence']??'');
                    Kernel::require(ctype_digit($number) && (int)$number>0 && (int)$number<=9999,'Completa el consecutivo con un número del 1 al 9999.');
                    $this->k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='com' FOR UPDATE");
                    Kernel::require(!$this->k->one('SELECT id FROM members WHERE consecutivo=? AND id<>?',[(int)$number,$id]),'Ese consecutivo ya está en uso.');
                    $this->k->run('UPDATE members SET consecutivo=? WHERE id=?',[(int)$number,$id]);
                    $this->k->run('UPDATE persons SET consecutivo_miembro=? WHERE id=?',[(int)$number,$pid]);
                    $this->k->run("UPDATE consecutivos SET numero=GREATEST(numero,?) WHERE nombre='com'",[(int)$number]);
                }
            } else {
                $this->k->run('INSERT INTO persons(first_name,last_name,country,country_name,district,phone,email) VALUES(?,?,?,?,?,?,?)', $p);
                $pid = $this->k->id();
                $this->k->run('INSERT INTO members(person_id,com,grade,pastor) VALUES(?,?,?,?)', [$pid,$com,$grade,(int)!empty($d['pastor'])]);
                $id = $this->k->id();
                if ($profile) {
                    $this->k->run('UPDATE members SET consecutivo=? WHERE id=?', [$next,$id]);
                    $this->k->run('UPDATE persons SET consecutivo_miembro=? WHERE id=?', [$next,$pid]);
                }
            }
            if (!empty($d['pastor'])) (new PastoralDirectory($this->k))->assignSequence($id);
            $this->k->run('UPDATE persons SET correo_provisional=? WHERE id=?', [(int)PlaceholderEmail::matches($email),$pid]);
            if ($profile) {
                if (!empty($d['ficha_completa']) && empty($d['pastor'])) unset($profile['numero_iglesia'],$profile['nombre_iglesia']);
                if (!array_key_exists('apellido_paterno',$d)) unset($profile['apellido_paterno'],$profile['apellido_materno']);
                $columns = array_keys($profile);
                $statement = $this->k->db->prepare('INSERT INTO fichas_miembro(miembro_id,'.implode(',', $columns).') VALUES('.implode(',', array_fill(0, count($columns) + 1, '?')).') ON DUPLICATE KEY UPDATE '.implode(',', array_map(static fn ($c) => $c.'=VALUES('.$c.')', $columns)));
                $statement->execute(array_merge([$id], array_values($profile)));
            }
            if ($church) {
                $link = $this->k->db->prepare('INSERT INTO datos_pastorales(miembro_id,iglesia_id) VALUES(?,?) ON DUPLICATE KEY UPDATE iglesia_id=VALUES(iglesia_id)');
                $link->execute([$id,$church['id']]);
            }
            if ($photo) {
                $this->k->run('UPDATE persons SET photo=? WHERE id=?', [$photo,$pid]);
            }
            if (array_key_exists('qualification', $d)) {
                Auth::demand($u, 'members');
                $q = $d['qualification'];
                Kernel::require(in_array($q, ['','overseer','associate'], true), 'Calidad ministerial inválida.');
                $this->k->run('UPDATE member_qualifications SET active=0 WHERE member_id=?', [$id]);
                if ($q !== '') {
                    $evidence = Kernel::text($d, 'qualification_evidence', 500);
                    $this->k->run('INSERT INTO member_qualifications(member_id,kind,evidence,approved_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE evidence=?,active=1,approved_by=?', [$id,$q,$evidence,$u['id'],$evidence,$u['id']]);
                    $this->k->audit((int)$u['id'], 'member.qualification', 'member:'.$id, ['kind' => $q,'evidence' => $evidence]);
                }
            }
            $this->k->audit((int)$u['id'], 'member.save', 'member:'.$id);
            Badges::ensure($com);
            return $id;
        });
    }
    public function registration(array $u, int $edition, int $member, bool $courtesy = false, string $type = 'conciliar'): int
    {
        $self = $u['role'] === 'user';
        if (!$self) {
            Auth::demand($u, 'registrations');
        }
        return $this->k->tx(function () use ($u, $edition, $member, $courtesy, $type, $self) {
            $e = $this->k->one('SELECT * FROM editions WHERE id=? FOR UPDATE', [$edition]);
            Kernel::require($e !== null, 'Edición inexistente.', 404);
            $s = json_decode($e['settings'], true);
            $notice = Events::registrationNotice($e);
            Kernel::require($notice === null, $notice ?? '');
            Kernel::require(!$self || (bool)$e['self_registration'], 'El registro individual está desactivado.', 403);
            $m = $this->k->one('SELECT m.*,p.first_name,p.last_name,p.country,p.country_name,p.district,p.email,p.phone,p.photo FROM members m JOIN persons p ON p.id=m.person_id WHERE m.id=? AND m.active=1', [$member]);
            Kernel::require($m !== null, 'Miembro activo no encontrado.');
            if ($self) {
                Kernel::require((int)$u['person_id'] === (int)$m['person_id'], 'Sólo puedes registrar tu propia persona.', 403);
            } elseif ($u['district'] !== null) {
                Kernel::require((int)$m['district'] === (int)$u['district'], 'Miembro fuera de tu distrito.', 403);
            }
            Kernel::require(in_array($type, ['staff','conciliar'], true), 'Tipo inválido.');
            Kernel::require(!$self || $type === 'conciliar' && !$courtesy, 'Sólo administración asigna staff o cortesías.', 403);
            $cap = (int)($s['capacities'][$m['grade']] ?? 0);
            if ($cap && $type === 'conciliar') {
                $n = $this->k->one("SELECT COUNT(*) n FROM registrations WHERE edition_id=? AND grade=? AND participant_type='conciliar' AND status<>'cancelled'", [$edition,$m['grade']]);
                Kernel::require((int)$n['n'] < $cap, 'Se alcanzó el cupo de este grado.');
            }
            $existing = $this->k->one('SELECT id FROM registrations WHERE edition_id=? AND person_id=?', [$edition,$m['person_id']]);
            if ($existing) {
                return (int)$existing['id'];
            }
            $this->k->run('INSERT INTO registrations(edition_id,person_id,participant_type,grade,district,country,courtesy,cost_cents,qr_token,snapshot,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?)', [$edition,$m['person_id'],$type,$m['grade'],$m['district'],$m['country'],(int)$courtesy,$courtesy ? (int)($s['courtesy_cost_cents'] ?? 0) : $e['cost_cents'],bin2hex(random_bytes(24)),Kernel::json($m),$u['id']]);
            $id = $this->k->id();
            $this->k->run('UPDATE registrations SET consecutivo_miembro=? WHERE id=?', [$m['consecutivo'] ?? null,$id]);
            $credential = (new ParticipantAccess($this->k))->provision((int)$m['person_id'], $u);
            if ($credential && PHP_SAPI !== 'cli') {
                $_SESSION['participant_credential'] = $credential + ['registration_id' => $id,'issued_at' => time()];
                $this->k->onRollback(static function () {
                    unset($_SESSION['participant_credential']);
                });
            }
            Badges::ensure($m['com']);
            (new MailEvents($this->k))->enqueue($u, $id, 'registration');
            $this->k->audit((int)$u['id'], 'registration.create', 'registration:'.$id, ['edition' => $edition,'courtesy' => $courtesy]);
            return $id;
        });
    }
    public function pendingAccount(int $person): void
    {
        if (!$this->k->one('SELECT id FROM accounts WHERE person_id=?', [$person])) {
            $this->k->run("INSERT INTO accounts(person_id,username,password_hash,role,capabilities,active) VALUES(?,?,?,'user','[]',0)", [$person,'pending:'.$person,password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
        }
    }
    public function photo(array $u, int $id, array $file): void
    {
        $r = $this->accessible($u, $id);
        if ($u['role'] !== 'user') {
            Auth::demand($u, 'registrations');
        }
        $this->k->tx(function () use ($u, $r, $file) {
            $filename = Upload::store($file, true, 'fotografias');
            $this->k->onRollback(static function () use ($filename) {
                $path = Storage::path($filename);
                if (is_file($path)) {
                    unlink($path);
                }
            });
            $this->k->run('UPDATE persons SET photo=? WHERE id=?', [$filename,$r['person_id']]);
            $this->k->audit((int)$u['id'], 'photo.upload', 'person:'.$r['person_id']);
        });
    }
    public function document(array $u, int $id, array $d): void
    {
        Kernel::require($this->accessible($u, $id)['participant_type'] !== 'staff', 'El personal no requiere documentos de inscripción.');
        if ($u['role'] !== 'user') {
            Auth::demand($u, 'registrations');
        }$r = $this->accessible($u, $id);
        $settings = (new Events($this->k))->edition((int)$r['edition_id'])['settings'];
        Kernel::require(in_array($d['kind'] ?? '', array_column(DocumentRules::definitions($settings), 'id'), true), 'Este documento no está solicitado para la edición.');
        $file = null;
        try {
            $this->k->tx(function () use ($u, $id, $d, &$file) {
                $this->k->one('SELECT id FROM registrations WHERE id=? FOR UPDATE', [$id]);
                Kernel::require(!$this->k->one('SELECT id FROM registration_documents WHERE registration_id=? AND kind=? AND fecha_eliminacion IS NULL', [$id,$d['kind']]), 'Ya existe este documento. Elimínalo antes de adjuntar otro.', 409);
                $file = Upload::store($d['document'] ?? [], false, DocumentRules::category($d['kind']));
                $this->k->onRollback(static function () use ($file) {
                    $path = Storage::path($file);
                    if (is_file($path)) {
                        unlink($path);
                    }
                });
                $this->k->run('INSERT INTO registration_documents(registration_id,kind,filename,uploaded_by,nombre_original) VALUES(?,?,?,?,?)', [$id,$d['kind'],$file,$u['id'],DocumentRules::original($d['document'])]);
                $this->k->audit((int)$u['id'], 'document.upload', 'registration:'.$id, ['kind' => $d['kind']]);
            });
        } catch (\Throwable $e) {
            if ($file && is_file(Storage::path($file))) {
                unlink(Storage::path($file));
            }throw $e;
        }
    }
    public function documentApprove(array $u, int $id, int $document): void
    {
        $this->accessible($u, $id, true);
        $this->k->tx(function () use ($u, $id, $document) {
            $this->k->run('UPDATE registration_documents SET approved=1 WHERE id=? AND registration_id=? AND fecha_eliminacion IS NULL', [$document,$id]);
            $this->k->audit((int)$u['id'], 'document.approve', 'document:'.$document);
        });
    }
    public function review(array $u, int $id, array $d): void
    {
        (new Ledger($this->k))->review($u, $id, $d);
    }
    public function staff(array $u, int $edition, array $d): int
    {
        Auth::demand($u, 'registrations');
        Kernel::require($u['district'] === null, 'Registro de staff requiere alcance nacional.', 403);
        $e = (new Events($this->k))->edition($edition);
        return $this->k->tx(function () use ($u, $edition, $d, $e) {
            $this->k->run("INSERT INTO persons(first_name,last_name,country,country_name,email,phone) VALUES(?,?,'MX','México',?,?)", [Kernel::text($d, 'first_name', 100),Kernel::text($d, 'last_name', 140),mb_substr((string)($d['email'] ?? ''), 0, 190),mb_substr((string)($d['phone'] ?? ''), 0, 40)]);
            $pid = $this->k->id();
            $sequence = $this->k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='staff' FOR UPDATE");
            $next = (int)$sequence['valor'] + 1;
            $this->k->run("UPDATE consecutivos SET numero=? WHERE nombre='staff'", [$next]);
            $this->k->run("UPDATE persons SET tipo_persona='personal',clave_personal=? WHERE id=?", ['STAFF'.str_pad((string)$next, 4, '0', STR_PAD_LEFT),$pid]);
            $this->k->run("INSERT INTO registrations(edition_id,person_id,participant_type,grade,country,courtesy,cost_cents,qr_token,snapshot,created_by) VALUES(?,?,'staff','obrero','MX',1,0,?,?,?)", [$edition,$pid,bin2hex(random_bytes(24)),Kernel::json(['staff_role' => Kernel::text($d, 'staff_role', 100)]),$u['id']]);
            $id = $this->k->id();
            $this->pendingAccount($pid);
            $this->k->run("UPDATE registrations SET status='approved' WHERE id=?", [$id]);
            $this->k->audit((int)$u['id'], 'staff.register', 'registration:'.$id);
            Badges::ensure(Badges::person($this->k, $pid));
            return $id;
        });
    }
    public function specialPerson(array $u, int $edition, array $d, bool $staff): int
    {
        Auth::demand($u, 'registrations');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        if (empty($d['id'])) {
            Kernel::require((new Events($this->k))->edition($edition)['estado_evento'] !== 'cancelado', 'La edición está cancelada.');
        }
        return $this->k->tx(function () use ($u, $edition, $d, $staff) {
            $email = trim((string)($d['email'] ?? ''));
            Kernel::require($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL), 'Correo inválido.');
            $id = (int)($d['id'] ?? 0);
            if ($id) {
                $r = $this->accessible($u, $id, true);
                Kernel::require((int)$r['edition_id'] === $edition && ($staff ? $r['participant_type'] === 'staff' : $this->k->one("SELECT id FROM persons WHERE id=? AND tipo_persona='invitado'", [$r['person_id']]) !== null), 'Participante fuera de alcance.', 403);
                $pid = $r['person_id'];
                $this->k->run('UPDATE persons SET first_name=?,last_name=?,email=?,phone=? WHERE id=?', [Kernel::text($d, 'first_name', 100),Kernel::text($d, 'last_name', 140),trim((string)($d['email'] ?? '')),mb_substr((string)($d['phone'] ?? ''), 0, 40),$pid]);
                if (!$staff) {
                    $grade = $d['grade'] ?? $r['grade'];
                    Kernel::require($grade === $r['grade'] || isset((new PastoralDirectory($this->k))->grades()[$grade]), 'Grado inválido.');
                    $country = strtoupper(Kernel::text($d, 'country', 2));
                    $countryName = \Locale::getDisplayRegion('-'.$country, 'es');
                    Kernel::require((bool)preg_match('/^[A-Z]{2}$/', $country) && $countryName !== $country, 'País inválido.');
                    $this->k->run('UPDATE persons SET country=?,country_name=? WHERE id=?', [$country,$countryName,$pid]);
                    $this->k->run('UPDATE registrations SET country=?,grade=? WHERE id=?', [$country,$grade,$id]);
                }
                if ($staff) {
                    $snapshot = json_decode($r['snapshot'], true);
                    $snapshot['staff_role'] = Kernel::text($d, 'staff_role', 100);
                    $this->k->run('UPDATE registrations SET snapshot=? WHERE id=?', [Kernel::json($snapshot),$id]);
                }
            } elseif ($staff) {
                $id = $this->staff($u, $edition, $d);
                $pid = $this->accessible($u, $id)['person_id'];
            } else {
                $grade = $d['grade'] ?? 'ministro';
                Kernel::require(isset((new PastoralDirectory($this->k))->grades()[$grade]), 'Grado inválido.');
                $country = strtoupper(Kernel::text($d, 'country', 2));
                $countryName = \Locale::getDisplayRegion('-'.$country, 'es');
                Kernel::require((bool)preg_match('/^[A-Z]{2}$/', $country) && $countryName !== $country, 'País inválido.');
                $this->k->run("INSERT INTO persons(first_name,last_name,country,country_name,email,phone,tipo_persona) VALUES(?,?,?,?,?,?,'invitado')", [Kernel::text($d, 'first_name', 100),Kernel::text($d, 'last_name', 140),$country,$countryName,trim((string)($d['email'] ?? '')),mb_substr((string)($d['phone'] ?? ''), 0, 40)]);
                $pid = $this->k->id();
                $this->k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='staff' FOR UPDATE");
                $guestKey = Badges::guest($this->k, $d);
                $this->k->run('UPDATE persons SET clave_personal=? WHERE id=?', [$guestKey,$pid]);
                Badges::ensure($guestKey);
                $this->k->run("INSERT INTO registrations(edition_id,person_id,participant_type,grade,country,courtesy,cost_cents,qr_token,snapshot,created_by) VALUES(?,?,'conciliar',?,?,1,0,?,'{}',?)", [$edition,$pid,$grade,$country,bin2hex(random_bytes(24)),$u['id']]);
                $id = $this->k->id();
            }
            if (!$staff && empty($d['id'])) {
                $credential = (new ParticipantAccess($this->k))->provision((int)$pid, $u);
                if ($credential && PHP_SAPI !== 'cli') {
                    $_SESSION['participant_credential'] = $credential + ['registration_id' => $id,'issued_at' => time()];
                    $this->k->onRollback(static function () {
                        unset($_SESSION['participant_credential']);
                    });
                }
            }
            if (!empty($d['operator_username'])) {
                Kernel::require($staff && $u['role'] === 'superadmin', 'Sólo el superadministrador asigna cuentas de lectores.', 403);
                $existing = $this->k->one('SELECT * FROM accounts WHERE person_id=?', [$pid]);
                $caps = ['scan'];
                foreach (['scan_attendance','scan_conciliar','scan_staff'] as $cap) {
                    if (!empty($d[$cap])) {
                        $caps[] = $cap;
                    }
                }
                Kernel::require(count($caps) > 1, 'Selecciona al menos un lector.');
                (new Auth($this->k))->save($u, ['id' => $existing['id'] ?? 0,'person_id' => $pid,'username' => $d['operator_username'],'password' => $d['operator_password'] ?? '','role' => 'admin','capabilities' => $caps,'active' => 1]);
            }
            $this->k->audit((int)$u['id'], 'participant.save', 'registration:'.$id, ['type' => $staff ? 'staff' : 'guest']);
            if (empty($d['id'])) {
                (new MailEvents($this->k))->enqueue($u, $id, 'registration');
            }
            return $id;
        });
    }
    public function accessible(array $u, int $id, bool $manage = false): array
    {
        $r = $this->k->one('SELECT r.*,p.first_name,p.last_name,p.photo,p.country_name,COALESCE(m.com,p.clave_personal,\'INVITADO\') com FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id WHERE r.id=?', [$id]);
        Kernel::require($r !== null, 'Inscripción inexistente.', 404);
        if ($manage) {
            Kernel::require($r['eliminado_definitivo_el'] === null, 'La inscripción fue eliminada definitivamente.', 409);
        }
        if ($u['role'] === 'user') {
            Kernel::require((int)$u['person_id'] === (int)$r['person_id'] && !$manage, 'Inscripción ajena.', 403);
        } else {
            if ($manage) {
                Auth::demand($u, 'registrations');
            }if ($u['district'] !== null) {
                Kernel::require((int)$r['district'] === (int)$u['district'], 'Inscripción fuera de distrito.', 403);
            }
        }
        $r['com'] = Badges::person($this->k, (int)$r['person_id']);
        $r['qr_token'] = $r['com'];
        return $r;
    }
    public function editRegistration(array $u, int $id, array $d): array
    {
        $r = $this->accessible($u, $id, true);
        $email = trim((string)($d['email'] ?? ''));
        Kernel::require($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL), 'Correo inválido.');
        $this->k->tx(function () use ($u, $id, $d, $r, $email) {
            $this->k->one('SELECT id FROM registrations WHERE id=? FOR UPDATE', [$id]);
            $this->k->run('UPDATE persons SET first_name=?,last_name=?,email=?,phone=? WHERE id=?', [Kernel::text($d, 'first_name', 100),Kernel::text($d, 'last_name', 140),$email,mb_substr((string)($d['phone'] ?? ''), 0, 40),$r['person_id']]);
            $this->k->audit((int)$u['id'], 'registration.edit', 'registration:'.$id, ['fields' => ['first_name','last_name','email','phone']]);
        });
        return $this->accessible($u, $id, true);
    }
    public function refresh(array $u, int $id): void
    {
        $r = $this->accessible($u, $id, true);
        $this->k->tx(function () use ($u, $id, $r) {
            $this->k->one('SELECT id FROM registrations WHERE id=? FOR UPDATE', [$id]);
            $m = $this->k->one('SELECT m.*,p.country,p.country_name,p.district,p.first_name,p.last_name,p.email,p.photo FROM members m JOIN persons p ON p.id=m.person_id WHERE m.person_id=? AND m.active=1', [$r['person_id']]);
            Kernel::require($u['role'] === 'superadmin' || $u['role'] === 'admin' && ($u['tipo_administrador'] ?? '') !== 'sobreveedor' && $u['district'] === null || !$this->k->one('SELECT registration_id FROM registration_reviews WHERE registration_id=? AND approved=1', [$id]), 'Sólo administración nacional puede reabrir validaciones ya aprobadas.', 403);
            Kernel::require($m !== null && $r['status'] !== 'cancelled', 'Se requiere una inscripción vigente de un miembro activo.');
            if ($u['district'] !== null) {
                Kernel::require((int)$u['district'] === (int)$m['district'], 'Los datos actuales están fuera de tu distrito.', 403);
            }
            $this->k->run("UPDATE registrations SET grade=?,country=?,district=?,snapshot=?,status='pending' WHERE id=?", [$m['grade'],$m['country'],$m['district'],Kernel::json($m),$id]);
            $this->k->run('UPDATE registration_reviews SET approved=0,version_revision=version_revision+1 WHERE registration_id=?', [$id]);
            $this->k->audit((int)$u['id'], 'registration.refresh', 'registration:'.$id, ['previous' => json_decode($r['snapshot'], true),'current' => $m,'requires_review' => true]);
        });
    }
    public function status(array $u, int $id, string $status): void
    {
        $current = $this->accessible($u, $id, true);
        Kernel::require($current['eliminado_definitivo_el'] === null, 'La inscripción fue eliminada definitivamente.', 409);
        if ($current['participant_type'] === 'staff') {
            Kernel::require($status === 'approved' && $current['status'] === 'approved', 'El personal se administra desde Personal.');
            return;
        }
        if ($status === 'in_progress') {
            Kernel::require((new Refinements($this->k))->state($current) === 'in_progress', 'En proceso se obtiene con la validación de Secretaría o Tesorería. Usa los botones de validación.');
            return;
        }
        Kernel::require(in_array($status, ['pending','approved','cancelled'], true), 'Estado inválido.');
        Kernel::require($current['status'] !== 'cancelled' || $status === 'cancelled' || $u['role'] === 'superadmin', 'Sólo el superadministrador puede reabrir una inscripción cancelada.', 403);
        if ($status === 'approved') {
            Auth::demand($u, 'secretariat');
            Auth::demand($u, 'treasury');
            $this->k->tx(function () use ($u, $id) {
                foreach (['secretariat','treasury'] as $area) {
                    $this->review($u, $id, ['area' => $area,'approved' => 1,'evidence' => 'Validación conjunta explícita por cuenta autorizada para ambas áreas.']);
                }
            });
            return;
        }$this->k->tx(function () use ($u, $id, $status) {
            $before = $this->k->one('SELECT * FROM registrations WHERE id=? FOR UPDATE', [$id]);
            if ($status === 'cancelled') {
                (new TrashBin($this->k))->remember($u, 'inscripcion', $id, $before);
            }
            if ($status === 'pending') {
                if ($before['status'] === 'cancelled') {
                    $trash = $this->k->one("SELECT id,vence_el FROM papelera WHERE tipo='inscripcion' AND objeto_id=? AND estado='pendiente'", [$id]);
                    if ($trash) {
                        Kernel::require(strtotime($trash['vence_el'].' UTC') > time(), 'El plazo de recuperación terminó.', 409);
                        $this->k->run("UPDATE papelera SET estado='restaurado',resuelto_el=UTC_TIMESTAMP(),resuelto_por=? WHERE id=?", [$u['id'],$trash['id']]);
                    }
                }
                Kernel::require($u['role'] === 'superadmin' || $u['role'] === 'admin' && ($u['tipo_administrador'] ?? '') !== 'sobreveedor' && $u['district'] === null || !$this->k->one('SELECT registration_id FROM registration_reviews WHERE registration_id=? AND approved=1', [$id]), 'Sólo administración nacional puede reabrir validaciones aprobadas.', 403);
                $this->k->run('UPDATE registration_reviews SET approved=0,version_revision=version_revision+1 WHERE registration_id=?', [$id]);
            }
            $this->k->run('UPDATE registrations SET status=? WHERE id=?', [$status,$id]);
            if ($status === 'cancelled') {
                $this->k->run('DELETE FROM seat_assignments WHERE registration_id=?', [$id]);
            }$this->k->audit((int)$u['id'], 'registration.status', 'registration:'.$id, ['status' => $status]);
        });
    }
    public function qr(array $u, int $id): void
    {
        $r = $this->accessible($u, $id);
        if ($u['role'] !== 'user') {
            Auth::demand($u, 'registrations');
        }
        Badges::ensure($r['com']);
        $this->k->audit((int)$u['id'], 'qr.ensure', 'registration:'.$id);
    }
    public function pay(array $u, int $id, array $d): int
    {
        return (new Ledger($this->k))->pay($u, $id, $d);
    }
    public function confirm(array $u, int $id, string $status): void
    {
        (new Ledger($this->k))->confirm($u, $id, $status);
    }
    public function layout(array $u, int $edition, array $d): void
    {
        Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador cambia la distribución.', 403);
        Auth::demand($u, 'seats');
        Kernel::require($u['district'] === null, 'La distribución requiere alcance nacional.', 403);
        $tables = (int)($d['tables'] ?? 0);
        $chairs = (int)($d['chairs'] ?? 0);
        Kernel::require($tables >= 1 && $chairs >= 1 && $tables * $chairs <= 2000, 'Distribución de 1 a 2000 asientos.');
        $this->k->tx(function () use ($u, $edition, $tables, $chairs) {
            $this->k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
            for ($t = 1;$t <= $tables;$t++) {
                for ($c = 1;$c <= $chairs;$c++) {
                    $this->k->run('INSERT IGNORE INTO seats(edition_id,table_label,label,x,y) VALUES(?,?,?,?,?)', [$edition,(string)$t,(string)$c,($t - 1) % 5,intdiv($t - 1, 5)]);
                }
            }$this->k->audit((int)$u['id'], 'seats.layout', 'edition:'.$edition, ['tables' => $tables,'chairs' => $chairs]);
        });
    }
    public function seatConfig(array $u, int $edition, array $d): void
    {
        Auth::demand($u, 'seats');
        Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
        $id = (int)($d['seat_id'] ?? 0);
        $this->k->tx(function () use ($u, $edition, $id, $d) {
            $this->k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
            $label = Kernel::text($d, 'label', 40);
            $table = Kernel::text($d, 'table_label', 40);
            $disabled = (int)!empty($d['disabled']);
            $grade = trim((string)($d['grado_permitido'] ?? ''));
            Kernel::require($grade==='' || isset((new PastoralDirectory($this->k))->grades()[$grade]), 'Grado de asiento inválido.');
            if ($id) {
                $currentSeat = $this->k->one('SELECT * FROM seats WHERE id=? AND edition_id=? FOR UPDATE', [$id,$edition]);
                Kernel::require($currentSeat !== null, 'Asiento fuera de edición.', 403);
                if ($u['role'] !== 'superadmin') {
                    Kernel::require($table === $currentSeat['table_label'] && $label === $currentSeat['label'] && $grade === ($currentSeat['grado_permitido'] ?? ''), 'Sólo el superadministrador modifica la silla; puedes bloquearla o liberarla.', 403);
                }
                Kernel::require(!$disabled || !$this->k->one('SELECT * FROM seat_assignments WHERE seat_id=?', [$id]), 'Libera o reasigna el asiento antes de deshabilitarlo.');
                if ($grade !== '' && $grade !== ($currentSeat['grado_permitido'] ?? '')) {
                    $occupant = $this->k->one('SELECT r.grade FROM registrations r JOIN seat_assignments a ON a.registration_id=r.id WHERE a.seat_id=?', [$id]);
                    Kernel::require(!$occupant || $occupant['grade'] === $grade, 'El asiento está reservado por una persona de otro grado.', 409);
                }
                $this->k->run('UPDATE seats SET table_label=?,label=?,disabled=? WHERE id=? AND edition_id=?', [$table,$label,$disabled,$id,$edition]);
            } else {
                Kernel::require($u['role'] === 'superadmin', 'Sólo el superadministrador añade sillas.', 403);
                $this->k->run('INSERT INTO seats(edition_id,table_label,label,disabled) VALUES(?,?,?,?)', [$edition,$table,$label,$disabled]);
            }
            if (!$id) {
                $id = $this->k->id();
            }
            $this->k->run('UPDATE seats SET grado_permitido=? WHERE id=? AND edition_id=?', [$grade ?: null,$id,$edition]);
            $this->k->audit((int)$u['id'], 'seat.configure', 'edition:'.$edition, ['seat' => $id,'table' => $table,'label' => $label,'disabled' => $disabled]);
        });
    }
    public function seat(array $u, int $reg, int $seat): void
    {
        $r = $this->accessible($u, $reg);
        if ($u['role'] !== 'user') {
            Kernel::require(Auth::assignSeats($u), 'Sin permiso para asignar asientos.', 403);
        }Kernel::require($r['status'] !== 'cancelled' && $r['participant_type'] === 'conciliar', 'Sólo conciliares activos tienen asiento.');
        $this->k->tx(function () use ($u, $reg, $seat, $r) {
            $this->k->one('SELECT id FROM registrations WHERE id=? FOR UPDATE', [$reg]);
            $assigned = $this->k->one('SELECT seat_id FROM seat_assignments WHERE registration_id=?', [$reg]);
            if ($assigned) {
                Kernel::require((int)$assigned['seat_id'] === $seat, 'El conciliar ya tiene un asiento asignado y no puede elegir otro.', 409);
                return;
            }
            $s = $this->k->one('SELECT * FROM seats WHERE id=? AND edition_id=? FOR UPDATE', [$seat,$r['edition_id']]);
            Kernel::require($s !== null && !$s['disabled'] && ($s['visible'] ?? 1) && !($s['bloqueo_fuera_rango'] ?? 0), 'Asiento no disponible.');
            Kernel::require(empty($s['grado_permitido']) || $s['grado_permitido'] === $r['grade'], 'Este asiento corresponde a otro grado ministerial.', 403);
            $other = $this->k->one('SELECT * FROM seat_assignments WHERE seat_id=? FOR UPDATE', [$seat]);
            Kernel::require(!$other || (int)$other['registration_id'] === $reg, 'Otra persona acaba de ocupar este asiento.', 409);
            $this->k->run('DELETE FROM seat_assignments WHERE registration_id=?', [$reg]);
            $this->k->run('INSERT INTO seat_assignments(seat_id,edition_id,registration_id) VALUES(?,?,?)', [$seat,$r['edition_id'],$reg]);
            $this->k->audit((int)$u['id'], 'seat.assign', 'registration:'.$reg, ['seat' => $seat]);
        });
    }
    public function scan(array $u, int $edition, string $token, ?int $service, ?string $mode = null): array
    {
        Auth::demand($u, 'scan');
        return $this->k->tx(function () use ($u, $edition, $token, $service, $mode) {
            if ($mode !== null) $this->k->one('SELECT id FROM editions WHERE id=? FOR UPDATE', [$edition]);
            $r = $this->k->one("SELECT r.* FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id WHERE r.edition_id=? AND (m.com=? OR p.clave_personal=? OR r.qr_token=?) FOR UPDATE", [$edition,$token,$token,$token]);
            Kernel::require($r !== null, 'QR no válido para esta edición.', 404);
            $this->accessible($u, (int)$r['id']);
            Kernel::require($r['participant_type'] === 'staff' ? $r['status'] !== 'cancelled' : $r['status'] === 'approved', 'La inscripción no está habilitada.');
            $now = new \DateTimeImmutable();
            $date = $now->format('Y-m-d');
            $e = (new Events($this->k))->edition($edition);
            Kernel::require($e['estado_evento'] !== 'cancelado', 'La edición está cancelada.');
            Kernel::require($date >= $e['starts_on'] && $date <= $e['ends_on'], 'Fuera de las fechas del evento.');
            if ($mode !== null) {
                Kernel::require(EventReaders::allowed($u,$mode), 'Tu cuenta no tiene acceso a este lector.', 403);
                Kernel::require($r['participant_type'] === ($mode === 'staff' ? 'staff' : 'conciliar'), 'Este lector corresponde a otro tipo de participante.');
                $service = EventReaders::resolve($this->k,$u,$e,$mode,$now);
            }
            if ($service) {
                $s = $this->k->one('SELECT * FROM meal_services WHERE id=? AND edition_id=?', [$service,$edition]);
                $caps = json_decode($u['capabilities'], true);
                $restricted = (bool)array_intersect($caps, ['scan_attendance','scan_staff','scan_conciliar']);
                Kernel::require(!$restricted || $u['role'] === 'superadmin' || in_array('scan_'.($s['audience'] ?? ''), $caps, true), 'Tu cuenta no tiene acceso a este lector de comidas.', 403);
                Kernel::require($s !== null && $s['audience'] === $r['participant_type'], 'Servicio no válido para este participante.');
                Kernel::require($mode !== null || time() >= strtotime($s['starts_at'].' UTC'), 'El horario de '.$s['title'].' aún no comienza.');
                Kernel::require($mode !== null || time() <= strtotime($s['ends_at'].' UTC'), 'El horario de '.$s['title'].' ha terminado.');
                $n = $this->k->run('INSERT IGNORE INTO meal_claims(service_id,registration_id,edition_id,scanned_by) VALUES(?,?,?,?)', [$service,$r['id'],$edition,$u['id']]);
            } else {
                $caps = json_decode($u['capabilities'], true);
                $restricted = (bool)array_intersect($caps, ['scan_attendance','scan_staff','scan_conciliar']);
                Kernel::require(!$restricted || $u['role'] === 'superadmin' || in_array('scan_attendance', $caps, true), 'Tu cuenta no tiene acceso al lector de asistencia.', 403);
                $n = $this->k->run('INSERT IGNORE INTO attendance(registration_id,attended_on,scanned_by) VALUES(?,?,?)', [$r['id'],$date,$u['id']]);
            }
            $this->k->audit((int)$u['id'], $service ? 'meal.scan' : 'attendance.scan', 'registration:'.$r['id'], ['duplicate' => $n === 0,'service' => $service]);
            $p = $this->k->one('SELECT first_name,last_name FROM persons WHERE id=?', [$r['person_id']]);
            return ['duplicate' => $n === 0,'name' => $p['first_name'].' '.$p['last_name']];
        });
    }
}
