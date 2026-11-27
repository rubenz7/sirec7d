<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Concilio\{Kernel,Registry,Events,Elections,ScreenDisplay,Revisions,Controller,Problem};

$db = getenv('SIREC_ENSAYO_DB');
if (!$db || !preg_match('/^concilio_ensayo_[0-9]{8}$/', $db)) { throw new RuntimeException('Se requiere una base aislada concilio_ensayo_AAAAMMDD.'); }
$config = require dirname(__DIR__).'/config/local.php';
$config['dsn'] = 'mysql:host=127.0.0.1;dbname='.$db.';charset=utf8mb4';
$config['db_user'] = 'root'; $config['db_password'] = '';
$k = new Kernel($config);
if ($k->one('SELECT DATABASE() n')['n'] !== $db) throw new RuntimeException('Base incorrecta');
$u = $k->one("SELECT * FROM accounts WHERE role='superadmin' AND active=1 LIMIT 1");
$reg = new Registry($k); $ev = new Events($k); $elect = new Elections($k); $screen = new ScreenDisplay($k);
$edition=2; $day=date('Y-m-d');
function verify($condition,$message) { if (!$condition) throw new RuntimeException('FALLO: '.$message); echo "OK: $message\n"; }
function rejected($fn,$message) { try {$fn();} catch (Problem $e) { verify(true,$message); return; } throw new RuntimeException('FALLO: '.$message); }
verify((int)$k->one('SELECT COUNT(*) n FROM attendance a JOIN registrations r ON r.id=a.registration_id WHERE r.edition_id=? AND a.attended_on=?',[$edition,$day])['n']===0,'Copia sin asistencias previas para el día del ensayo');
$settings=$ev->edition($edition)['settings']; $settings['quorum_minimum']=30; $settings['duration_seconds']=1800; $settings['allow_null']=true;
$k->run('UPDATE editions SET settings=?,registration_enabled=1,registration_start=?,registration_end=? WHERE id=?',[Kernel::json($settings),gmdate('Y-m-d H:i:s',time()-3600),gmdate('Y-m-d H:i:s',time()+86400),$edition]);
$members=[]; $users=[];
for($i=1;$i<=30;$i++) {
  $key='QAENSAYO-'.sprintf('%03d',$i);
  $m=$reg->member($u,['com'=>$key,'first_name'=>'Ensayo '.$i,'last_name'=>'Electoral','country'=>'MX','district'=>1,'grade'=>'ministro','active'=>1,'email'=>'ensayo'.$i.'@example.invalid']);
  $pid=$k->one('SELECT person_id FROM members WHERE id=?',[$m])['person_id'];
  $k->run("INSERT INTO accounts(person_id,username,password_hash,role,capabilities,must_reset) VALUES(?,?,?,'user','[]',0)",[$pid,'qa-ensayo-'.$i,password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT)]);
  $r=$reg->registration($u,$edition,$m); $reg->status($u,$r,'approved');
  $reg->scan($u,$edition,$key,null);
  $members[]=$m; $users[]=$k->one('SELECT * FROM accounts WHERE person_id=?',[$pid]);
}
$q=(new Revisions($k))->quorum($u,$edition,$day);
verify($q['attended']===30 && $q['minimum']===30 && $q['signal']==='verde','Treinta asistencias y quórum configurado en 30');
$token=$screen->channel($edition)['public_token'];
foreach (['majority','plurality','ratification'] as $method) {
  $k->run('INSERT INTO positions(title,description) VALUES(?,?)',['ENSAYO 30 - '.$method,'Prueba aislada sin validez electoral']); $pos=$k->id();
  $id=$elect->create($u,$edition,['position_id'=>$pos,'method'=>$method]);
  $rules=['approved'=>1,'approval_reference'=>'Ensayo técnico sin validez','denominator'=>'cast','privacy'=>'identifiable','max_choices'=>1,'seats'=>$method==='plurality'?2:1,'total_winners'=>1,'threshold'=>'absolute','ratification_scope'=>'slate','public_enabled'=>1];
  $elect->rules($u,$id,$rules);
  foreach(array_slice($members,0,3) as $m) $elect->candidate($u,$id,['member_id'=>$m,'bio'=>'Candidatura de ensayo']);
  $ids=array_map('intval',array_column($k->all('SELECT id FROM candidates WHERE election_id=? ORDER BY id',[$id]),'id'));
  $screen->command($u,$edition,$id,'candidatos');
  verify(count($screen->publicState($edition,$token)['election']['round']['candidates'])===3,"$method: presentación de tres candidaturas");
  foreach($ids as $cid) { $screen->command($u,$edition,$id,'candidato',$cid); $state=$screen->publicState($edition,$token); verify(count($state['election']['round']['candidates'])===1 && (int)$state['election']['round']['candidates'][0]['id']===$cid,"$method: presentación individual $cid"); }
  $round=$elect->open($u,$id,$ids);
  verify((int)$k->one('SELECT COUNT(*) n FROM round_voters WHERE round_id=?',[$round])['n']===30,"$method: padrón congelado de 30");
  rejected(fn()=>$screen->command($u,$edition,$id,'resultados'),"$method: resultados bloqueados durante votación");
  $screen->command($u,$edition,$id,'participacion');
  foreach($users as $i=>$voter) {
    $kind=$method==='ratification'?($i<20?'yes':'no'):'valid';
    $choice=$method==='ratification'?[]:[$ids[$i<15?0:($i<24?1:2)]];
    if($method==='majority') $choice=[$ids[$i<17?0:1]];
    $key='ensayo-'.$method.'-'.sprintf('%04d',$i).'-'.str_repeat('a',20);
    $result=(new Controller($k))->action('vote',$voter,['round_id'=>$round,'kind'=>$kind,'choices'=>$choice,'request_key'=>$key]);
    if($i===0) {
      $again=(new Controller($k))->action('vote',$voter,['round_id'=>$round,'kind'=>$kind,'choices'=>$choice,'request_key'=>$key]);
      verify($again['replayed']===true,"$method: reintento idempotente");
      rejected(fn()=>(new Controller($k))->action('vote',$voter,['round_id'=>$round,'kind'=>$kind,'choices'=>$choice,'request_key'=>$key.'x']),"$method: segundo voto rechazado");
      $state=$screen->publicState($edition,$token); verify(count(array_filter($state['participation'],fn($p)=>$p['voted']))===1,"$method: participación refleja el primer voto");
    }
  }
  $row=$k->one('SELECT * FROM rounds WHERE id=?',[$round]); $out=json_decode($row['result'],true);
  verify($row['status']==='closed' && (int)$k->one('SELECT COUNT(*) n FROM ballots WHERE round_id=?',[$round])['n']===30,"$method: cierre automático con 30 votos únicos");
  $state=$screen->publicState($edition,$token); verify($state['election']['round']['result']===null,"$method: resultado oculto hasta publicación");
  $screen->command($u,$edition,$id,'resultados'); $state=$screen->publicState($edition,$token);
  verify($state['election']['round']['result']!==null,"$method: publicación de resultados");
  echo 'RESULTADO '.Kernel::json(['metodo'=>$method,'eleccion'=>$id,'ronda'=>$round,'resultado'=>$out])."\n";
}
$screen->command($u,$edition,0,'logo');
echo "ENSAYO COMPLETADO EN BASE AISLADA $db\n";
