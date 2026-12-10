<?php

declare(strict_types=1);

namespace Concilio;

final class Controller
{
    public readonly Auth $auth;
    public readonly Events $events;
    public readonly Registry $registry;
    public readonly Elections $elections;
    public function __construct(public readonly Kernel $k)
    {
        $this->auth = new Auth($k);
        $this->events = new Events($k);
        $this->registry = new Registry($k);
        $this->elections = new Elections($k);
    }
    public function action(string $action, ?array $u, #[\SensitiveParameter] array $d): array
    {
        if ($action === 'code_request') {
            (new EmailCode($this->k))->request((string)($d['email'] ?? ''));
            return ['message' => 'Si el correo corresponde a una cuenta activa, recibirás un código de seis dígitos.'];
        }
        if ($action === 'code_verify') {
            (new EmailCode($this->k))->verify((string)($d['code'] ?? ''));
            return ['page' => 'portal'];
        }
        if ($action === 'recover_request') {
            (new ParticipantAccess($this->k))->request((string)($d['com'] ?? ''), (string)($d['email'] ?? ''));
            $_SESSION['flash'] = 'Si los datos coinciden, recibirás un enlace de recuperación. Si no llega, solicita ayuda a administración.';
            return ['page' => 'recover_access','message' => 'Si los datos coinciden, recibirás un enlace de recuperación. Si no llega, solicita ayuda a administración.'];
        }
        if ($action === 'recover_complete') {
            (new ParticipantAccess($this->k))->recover((string)($_SESSION['access_recovery_token'] ?? ''), (string)($d['password'] ?? ''), (string)($d['password_confirm'] ?? ''));
            unset($_SESSION['access_recovery_token'],$_SESSION['uid'],$_SESSION['version'],$_SESSION['seen']);
            if (PHP_SAPI !== 'cli') {
                session_regenerate_id(true);
            }
            $_SESSION['flash'] = 'Contraseña actualizada. Inicia sesión con tu acceso personal.';
            return ['page' => 'login','message' => 'Contraseña actualizada. Inicia sesión con tu acceso personal.'];
        }
        if ($action === 'login') {
            $r = $this->auth->login(Kernel::text($d, 'username'), (string)($d['password'] ?? ''));
            Kernel::require(empty($r['error']), 'Usuario o contraseña incorrectos.', 401);
            unset($_SESSION['flash']);
            return ['page' => $r['must_reset'] ? 'account' : ($r['role'] === 'user' ? 'portal' : 'dashboard')];
        }
        if ($action === 'signup') {
            $this->signup($d);
            return ['page' => 'login','message' => 'Si los datos coinciden con un miembro activo, recibirás un enlace en su correo registrado.'];
        }
        if ($action === 'verify') {
            $this->verify((string)($_SESSION['verification_token'] ?? ''));
            unset($_SESSION['verification_token']);
            return ['page' => 'login','message' => 'Correo confirmado. Ya puedes iniciar sesión.'];
        }
        Kernel::require($u !== null, 'Inicia sesión.', 401);
        if ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            return ['page' => 'login'];
        }
        if ($action === 'password') {
            Kernel::require(password_verify((string)($d['current'] ?? ''), $u['password_hash']), 'Contraseña actual incorrecta.');
            $p = (string)($d['password'] ?? '');
            PasswordPolicy::validate($p, (string)($d['password_confirm'] ?? ''));
            $this->k->tx(function () use ($u, $p) {
                $this->k->run('UPDATE accounts SET password_hash=?,must_reset=0,session_version=session_version+1 WHERE id=?', [password_hash($p, PASSWORD_DEFAULT),$u['id']]);
                (new ParticipantAccess($this->k))->invalidate((int)$u['id']);
                $this->k->audit((int)$u['id'], 'password.change', 'account:'.$u['id']);
            });
            session_regenerate_id(true);
            $_SESSION['version'] = (int)$u['session_version'] + 1;
            return ['page' => 'account','message' => 'Contraseña actualizada.'];
        }
        Kernel::require(!$u['must_reset'], 'Cambia tu contraseña desde Mi cuenta antes de continuar.', 403);
        $ed = (int)($d['edition'] ?? 0);
        $id = (int)($d['id'] ?? 0);
        switch ($action) {
            case 'member_image_save':
                $kind = (string)($d['image_kind']??'');
                Kernel::require(in_array($kind,['photo','signature'],true),'Selecciona el tipo de imagen.');
                (new MemberDocuments($this->k))->saveImage($u,$id,$kind,(array)($d['member_image']??[]));
                return ['page'=>'member_view','edition'=>$ed,'id'=>$id,'message'=>$kind==='signature'?'Firma guardada.':'Fotografía guardada.'];
            case 'directory_review_resolve':
                $resolved = (new PastoralDirectory($this->k))->resolveImportIssue($u,$id);
                $type = is_string($d['tipo']??null) ? mb_substr($d['tipo'],0,80) : '';
                return ['page'=>'directory_review','edition'=>$ed,'tipo'=>$type,
                    'p'=>max(1,(int)($d['p']??1)),
                    'message'=>$resolved ? 'Incidencia marcada como resuelta. Puedes consultarla en Historial.' : 'La incidencia ya estaba resuelta.'];
            case 'grade_save': case 'grade_toggle': case 'grade_delete': case 'church_save': case 'church_document': case 'church_remove_document': case 'church_toggle': case 'church_trash': case 'church_observations': case 'church_legal':
                $saved = (new PastoralDirectory($this->k))->save($u,$action,$d);
                $page = str_starts_with($action,'grade_') ? 'grades' : 'churches';
                return ['page'=>$page,'edition'=>$ed,'id'=>in_array($action,['church_toggle','church_trash'],true) ? 0 : $saved,'message'=>'Cambios guardados.'];
            case 'pastoral_save':
                (new PastoralDirectory($this->k))->saveProfile($u,$id,$d);
                return ['page'=>'member_view','edition'=>$ed,'id'=>$id,'message'=>'Datos pastorales guardados.'];
            case 'pastoral_experience':
                (new PastoralDirectory($this->k))->saveExperience($u,$id,$d);
                return ['page'=>'member_view','edition'=>$ed,'id'=>$id,'message'=>'Experiencia pastoral guardada.'];
            case 'smtp_test':
                (new SmtpTest($this->k))->send($u, $ed, (string)($d['recipient'] ?? ''));
                return ['message' => 'El servidor SMTP aceptó el correo de prueba. Revisa la bandeja de entrada y el correo no deseado.'];
            case 'voter_restriction':
                $this->elections->restrictVoter($u, $id, !empty($d['restricted']), (string)($d['reason'] ?? ''));
                return ['page'=>'registration','id'=>$id,'edition'=>$ed,'message'=>'Restricción de voto actualizada para futuras rondas.'];
            case 'minutes_upload':
                (new Minutes($this->k))->upload($u, $ed, (string)($d['minute_date'] ?? ''), (array)($d['minute_file'] ?? []));
                return ['page'=>'reports','edition'=>$ed,'message'=>'Minuta guardada.'];
            case 'minutes_remove':
                (new Minutes($this->k))->remove($u, $id, $d);
                return ['page'=>'reports','edition'=>$ed,'message'=>'Minuta retirada con dos autorizaciones; se conserva su historial.'];
            case 'screen_command':
                $change = (new ScreenDisplay($this->k))->command($u, $ed, $id, (string)($d['mode'] ?? ''), isset($d['candidate_id']) ? (int)$d['candidate_id'] : null, isset($d['revision']) ? (int)$d['revision'] : null);
                return $change + ['message' => 'Pantalla actualizada.'];
            case 'participant_reset':
                $credential = (new ParticipantAccess($this->k))->reset($u, $id, trim((string)($d['temporary_password'] ?? '')) ?: null);
                $_SESSION['participant_credential'] = $credential + ['registration_id' => $id,'issued_at' => time()];
                return ['page' => 'registration','id' => $id,'edition' => $ed,'message' => 'Acceso restablecido. Entrega la contraseña temporal al titular.'];
            case 'trash_restore':(new TrashBin($this->k))->restore($u, $id);
                return ['message' => 'Registro restaurado. Los asientos liberados no se recuperan automáticamente.'];
            case 'trash_purge':(new TrashBin($this->k))->purge($u, $id);
                return ['message' => 'El registro ya no puede recuperarse. Se conserva la trazabilidad histórica.'];
            case 'area_remove':(new CatalogSearch($this->k))->removeArea($u, $id);
                return ['page' => 'areas','message' => 'Área eliminada del catálogo activo.'];
            case 'member_document_remove':(new MemberDocuments($this->k))->remove($u, $id, (int)($d['document_id'] ?? 0));
                return ['page' => 'members','message' => 'Documento retirado.'];
            case 'account_remove':(new AccountAdministration($this->k))->remove($u, $id);
                return ['page' => 'users','message' => 'Cuenta eliminada del listado. Se conserva su auditoría.'];
            case 'badge_asset':$asset = BadgeLayouts::upload($this->k, $u, $ed, $d['asset'] ?? []);
                return ['asset' => $asset,'message' => 'Imagen del diseño guardada.'];
            case 'clone_extra':$new = (new EditionCopy($this->k))->create($u, $ed, trim((string)($d['extra_title'] ?? '')));
                return ['page' => 'settings','edition' => $new,'message' => 'Edición extraordinaria creada con una copia de la operación. No se duplicaron votos ni rondas.'];
            case 'profile':(new AccountProfile($this->k))->save($u, $d);
                return ['page' => 'account','edition' => $ed,'message' => 'Datos de contacto actualizados.'];
            case 'mail_receipt':$job = (new MailEvents($this->k))->manual($u, $id, (int)$d['payment_id']);
                return ['page' => 'registration','id' => $id,'edition' => $ed,'message' => 'Recibo encolado para envío al correo del conciliar.'];
            case 'admin_message':(new MailEvents($this->k))->manual($u, $id, null, ['subject' => Kernel::text($d, 'mail_subject', 190),'body' => Kernel::text($d, 'mail_body', 12000)]);
                return ['page' => 'registration','id' => $id,'edition' => $ed,'message' => 'Mensaje encolado para envío.'];
            case 'member_archive':(new Refinements($this->k))->memberArchive($u, $id);
                return ['page' => 'members','edition' => $ed,'message' => 'Miembro retirado del directorio activo. Su historial se conserva.'];
            case 'document_remove':(new Refinements($this->k))->documentRemove($u, $id, (int)($d['document_id'] ?? 0));
                break;
            case 'receipt_remove':(new Refinements($this->k))->receiptRemove($u, $id, (int)($d['payment_id'] ?? 0));
                break;
            case 'seats_bulk':$count = (new Refinements($this->k))->bulkSeats($u, $ed, $d);
                return ['page' => 'seats','edition' => $ed,'message' => $count.' sillas actualizadas.'];
            case 'member_qr':$member = (new Revisions($this->k))->memberCard($u, (int)$d['member_id']);
                Badges::ensure($member['com']);
                return ['page' => 'members','edition' => $ed,'message' => 'Código QR guardado.'];
            case 'qualification':(new Revisions($this->k))->qualification($u, $d);
                return ['page' => 'positions','edition' => $ed,'message' => 'Responsabilidad vigente guardada.'];
            case 'staff_retire':(new Revisions($this->k))->retireStaff($u, $id, !empty($d['restore']));
                return ['page' => 'personnel','edition' => $ed,'message' => 'Equipo actualizado.'];
            case 'layout_change':Layout::change($this->k, $u, $ed, $d);
                return ['page' => 'seats','edition' => $ed,'message' => 'Plano actualizado.'];
            case 'area_personal':(new Revisions($this->k))->areas($u, $d);
                return ['page' => 'areas','edition' => $ed,'message' => 'Área guardada.'];
            case 'seat_random':$assigned = (new Revisions($this->k))->randomSeat($u, $id);
                return ['page' => 'registration','id' => $id,'edition' => $ed,'seat_id' => $assigned,'message' => 'Asiento asignado.'];
            case 'cancel_edition':$this->events->cancel($u, $ed, Kernel::text($d, 'reason', 500));
                return ['page' => 'settings','edition' => $ed,'message' => 'Edición cancelada. Su historial se conserva.'];
            case 'seat_move':SeatPlan::move($this->k, $u, $ed, $d);
                return ['message' => 'Distribución guardada.'];
            case 'reference_layout':SeatPlan::create($this->k, $u, $ed, $d);
                break;
            case 'registration_edit':return ['registration' => $this->registry->editRegistration($u, $id, $d),'message' => 'Datos actualizados.'];
            case 'personnel':case 'guest':
                if ($action === 'personnel') {
                    (new Revisions($this->k))->personnel($u, $ed, $d);
                } else {
                    $this->registry->specialPerson($u, $ed, $d, false);
                }
                return ['page' => $action === 'personnel' ? 'personnel' : 'guests','edition' => $ed,'message' => 'Registro guardado correctamente.'];
            case 'edition':$ed = $this->events->save($u, $d);
                return ['page' => 'settings','edition' => $ed];
            case 'member':
                Kernel::require(array_key_exists('last_name',$d) && array_key_exists('fecha_nacimiento',$d), 'Completa la ficha del miembro.');
                foreach (MemberProfile::REQUIRED as $field) {
                    Kernel::require(trim((string)($d[$field]??''))!=='','Completa '.MemberProfile::FIELDS[$field][0].'.');
                }
                Kernel::require(in_array((string)($d['pastor']??''),['0','1'],true),'Indica si el miembro es pastor.');
                Kernel::require((int)($d['district']??0)>=1 && (int)($d['district']??0)<= Districts::MAX,'Selecciona un distrito.');
                $d['ficha_completa'] = true;
                $this->k->tx(function () use ($u, $d) {
                    $member = $this->registry->member($u, $d);
                    (new MemberDocuments($this->k))->batch($u, $member, $d);
                    if (array_key_exists('impresion_credencial',$d)) {
                        $pastoral = new PastoralDirectory($this->k);
                        $link = $pastoral->rows('SELECT iglesia_id FROM datos_pastorales WHERE miembro_id=?',[$member])[0]['iglesia_id']??null;
                        $status = $pastoral->rows('SELECT numero FROM estatus_ministeriales WHERE nombre=?',[$d['estatus']])[0]['numero']??null;
                        $pastoral->saveProfile($u,$member,array_replace($d,['pastoral_church'=>$link,'pastoral_status'=>$status]));
                    }
                });
                return ['page' => 'members','edition' => $ed];
            case 'user':$this->auth->save($u, $d);
                return ['page' => 'users','edition' => $ed];
            case 'register':
                $this->events->requireCurrent($u, $ed);
                $id = (new Revisions($this->k))->register($u, $ed, $d);
                return ['page' => 'registration','id' => $id,'edition' => $ed];
            case 'staff':$id = (new Revisions($this->k))->personnel($u, $ed, $d);
                return ['page' => 'registration','id' => $id,'edition' => $ed];
            case 'review':$this->registry->review($u, $id, $d);
                break;
            case 'registration_refresh':$this->registry->refresh($u, $id);
                break;
            case 'status':if (($d['status'] ?? '') === (new Refinements($this->k))->state($this->registry->accessible($u, $id, true))) {
                return ['page' => 'registration','id' => $id,'edition' => $ed,'message' => 'El registro conserva su estado actual.'];
            }$this->registry->status($u, $id, $d['status'] ?? '');
                break;
            case 'qr':$this->registry->qr($u, $id);
                break;
            case 'photo':$this->registry->photo($u, $id, $d['photo'] ?? []);
                break;
            case 'pay':$this->registry->pay($u, $id, $d);
                break;
            case 'document':$this->registry->document($u, $id, $d);
                break;
            case 'document_approve':$this->registry->documentApprove($u, $id, (int)$d['document_id']);
                break;
            case 'confirm':$this->registry->confirm($u, (int)$d['payment_id'], $d['status'] ?? '');
                break;
            case 'layout':$this->registry->layout($u, $ed, $d);
                break;
            case 'seat_config':$this->registry->seatConfig($u, $ed, $d);
                break;
            case 'seat':$this->registry->seat($u, $id, (int)$d['seat_id']);
                break;
            case 'scan':return $this->registry->scan($u, $ed, (string)($d['token'] ?? ''), null, (string)($d['reader_mode'] ?? ''));
            case 'position':Auth::demand($u, 'elections');
                Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
                $this->k->tx(function () use ($u, $id, $d) {
                    $months = trim((string)($d['duracion_meses'] ?? ''));
                    Kernel::require($months === '' || ctype_digit($months) && (int)$months >= 1 && (int)$months <= 1200, 'La duración debe estar entre 1 y 1200 meses.');
                    $months = $months === '' ? null : (int)$months;
                    if ($id) {
                        $this->k->run('UPDATE positions SET title=?,description=?,active=?,duracion_meses=? WHERE id=?', [Kernel::text($d, 'title'),mb_substr((string)($d['description'] ?? ''), 0, 10000),(int)!empty($d['active']),$months,$id]);
                    } else {
                        $this->k->run('INSERT INTO positions(title,description,duracion_meses) VALUES(?,?,?)', [Kernel::text($d, 'title'),mb_substr((string)($d['description'] ?? ''), 0, 10000),$months]);
                        $id = $this->k->id();
                    }$this->k->audit((int)$u['id'], 'position.save', 'position:'.$id);
                });
                break;
            case 'election':$id = $this->elections->create($u, $ed, $d);
                return ['page' => 'election','id' => $id,'edition' => $ed];
            case 'rules':$this->elections->rules($u, $id, $d);
                break;
            case 'candidate':$this->elections->candidate($u, $id, $d);
                break;
            case 'candidate_decline':$this->elections->decline($u, $id, (int)($d['candidate_id'] ?? 0));
                return ['page'=>'election','id'=>$id,'edition'=>$ed,'message'=>'Candidatura retirada; se conserva el historial.'];
            case 'candidate_remove':$this->elections->decline($u, $id, (int)($d['candidate_id'] ?? 0), true);
                return ['page'=>'election','id'=>$id,'edition'=>$ed,'message'=>'Candidatura retirada por error; se conserva el historial.'];
            case 'position_remove':
                Auth::demand($u, 'elections');
                Kernel::require($u['district'] === null, 'Requiere alcance nacional.', 403);
                $this->k->tx(function () use ($u, $id) {
                    Kernel::require($this->k->one('SELECT id FROM positions WHERE id=? FOR UPDATE', [$id]) !== null, 'Cargo no encontrado.', 404);
                    $this->k->run('UPDATE positions SET active=0 WHERE id=?', [$id]);
                    $this->k->audit((int)$u['id'], 'position.archive', 'position:'.$id);
                });
                return ['page'=>'positions','edition'=>$ed,'message'=>'Cargo retirado del catálogo activo; se conserva el historial.'];
            case 'open':$this->elections->open($u, $id, (array)($d['candidates'] ?? []));
                break;
            case 'runoff':$this->elections->runoff($u, $id);
                break;
            case 'close':$this->elections->close($u, (int)$d['round_id']);
                break;
            case 'vote':
                $round = $this->k->one('SELECT e.edition_id FROM rounds r JOIN elections e ON e.id=r.election_id WHERE r.id=?', [(int)($d['round_id'] ?? 0)]);
                Kernel::require($round !== null, 'Ronda inexistente.', 404);
                $this->events->requireCurrent($u, (int)$round['edition_id']);
                return $this->elections->vote($u, (int)$d['round_id'], (string)($d['kind'] ?? ''), (array)($d['choices'] ?? []), (string)($d['request_key'] ?? ''));
            case 'archive':$this->elections->archive($u, $id, (string)($d['password'] ?? ''), (string)($d['reason'] ?? ''), empty($d['approval_id']) ? null : (int)$d['approval_id']);
                break;
            case 'archive_together':$this->elections->archiveTogether($u, $id, $d);
                return ['page'=>'elections','edition'=>$ed,'message'=>'Elección archivada con dos autorizaciones; se conserva la trazabilidad.'];
            default:throw new Problem('Acción desconocida.', 404);
        }
        return ['page' => $d['return_page'] ?? 'dashboard','id' => $id,'edition' => $ed,'message' => 'Cambios guardados.'];
    }
    private function signup(array $d): void
    {
        $edition = (int)($d['edition'] ?? 0);
        $e = $this->events->edition($edition);
        Kernel::require($e['registration_enabled'] && $e['self_registration'] && time() >= strtotime($e['registration_start'].' UTC') && time() <= strtotime($e['registration_end'].' UTC'), 'El registro individual no está abierto.');
        $email = mb_strtolower(Kernel::text($d, 'email'));
        $pass = (string)($d['password'] ?? '');
        Kernel::require(filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 'Escribe un correo electrónico válido.');
        PasswordPolicy::validate($pass);
        if (PlaceholderEmail::matches($email)) {
            return;
        }
        $this->k->tx(function () use ($d, $edition, $email, $pass) {
            $m = $this->k->one('SELECT m.*,p.email FROM members m JOIN persons p ON p.id=m.person_id WHERE m.com=? AND m.active=1 FOR UPDATE', [Kernel::text($d, 'com', 60)]);
            if (!$m || mb_strtolower((string)$m['email']) !== $email) {
                return;
            }
            $old = $this->k->one('SELECT * FROM accounts WHERE person_id=?', [$m['person_id']]);
            $named = $this->k->one('SELECT id FROM accounts WHERE username=?', [$email]);
            if ($named && (!$old || (int)$named['id'] !== (int)$old['id'])) {
                return;
            }
            if ($old) {
                $unverified = $this->k->one('SELECT token_hash FROM account_tokens WHERE account_id=? AND consumed_at IS NULL', [$old['id']]);
                if ($old['active'] || $old['role'] !== 'user' || (!str_starts_with($old['username'], 'pending:') && !$unverified)) {
                    return;
                }
                $recent = (int)$this->k->one('SELECT COUNT(*) n FROM account_tokens WHERE account_id=? AND expires_at>DATE_ADD(UTC_TIMESTAMP(),INTERVAL 23 HOUR)', [$old['id']])['n'];
                Kernel::require($recent < 5, 'Se alcanzó el límite de solicitudes. Espera una hora.', 429);
                $id = $old['id'];
                $this->k->run('UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP() WHERE account_id=? AND consumed_at IS NULL', [$id]);
                $this->k->run('UPDATE accounts SET username=?,password_hash=? WHERE id=?', [$email,password_hash($pass, PASSWORD_DEFAULT),$id]);
            } else {
                $this->k->run("INSERT INTO accounts(person_id,username,password_hash,role,capabilities,active) VALUES(?,?,?,'user','[]',0)", [$m['person_id'],$email,password_hash($pass, PASSWORD_DEFAULT)]);
                $id = $this->k->id();
            }$token = bin2hex(random_bytes(32));
            $this->k->run('INSERT INTO account_tokens(token_hash,account_id,expires_at) VALUES(?,?,?)', [hash('sha256', $token),$id,gmdate('Y-m-d H:i:s', time() + 86400)]);
            $url = ($this->k->config['public_origin'] ?? 'http://localhost').$this->k->config['base_url'].'/?page=verify&token='.$token;
            $this->k->run('INSERT INTO notifications(edition_id,recipient,subject,body) VALUES(?,?,?,?)', [$edition,$email,'Confirma tu cuenta del Concilio',"Solicitaste una cuenta para el Concilio. Si fuiste tú, confirma dentro de 24 horas:\n".$url]);
            $this->k->audit(null, 'account.signup', 'account:'.$id);
        });
    }
    public function verify(string $token): void
    {
        $this->k->tx(function () use ($token) {
            $t = $this->k->one('SELECT * FROM account_tokens WHERE token_hash=? FOR UPDATE', [hash('sha256', $token)]);
            Kernel::require($t !== null && !$t['consumed_at'] && strtotime($t['expires_at'].' UTC') > time(), 'Enlace vencido o ya utilizado.');
            $this->k->run('UPDATE accounts SET active=1 WHERE id=?', [$t['account_id']]);
            $this->k->run('UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP() WHERE token_hash=?', [$t['token_hash']]);
            $this->k->audit(null, 'account.verify', 'account:'.$t['account_id']);
        });
    }
}
