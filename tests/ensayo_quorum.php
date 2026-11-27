<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Concilio\{Kernel,Events,Elections,Revisions};
$db=getenv('SIREC_ENSAYO_DB');
if (!$db || !preg_match('/^concilio_ensayo_[0-9]{8}$/',$db)) throw new RuntimeException('Base de ensayo requerida.');
$c=require dirname(__DIR__).'/config/local.php'; $c['dsn']='mysql:host=127.0.0.1;dbname='.$db.';charset=utf8mb4'; $c['db_user']='root'; $c['db_password']='';
$k=new Kernel($c); $u=$k->one("SELECT * FROM accounts WHERE role='superadmin' AND active=1 LIMIT 1");
$settings=(new Events($k))->edition(2)['settings']; $settings['quorum_minimum']=31;
$k->run('UPDATE editions SET settings=? WHERE id=?',[Kernel::json($settings),2]);
$q=(new Revisions($k))->quorum($u,2,date('Y-m-d'));
$el=new Elections($k); $position=$k->one("SELECT id FROM positions WHERE title='ENSAYO 30 - majority'")['id'];
$id=$el->create($u,2,['position_id'=>$position,'method'=>'majority']);
$el->rules($u,$id,['approved'=>1,'approval_reference'=>'Ensayo sin validez','denominator'=>'cast','privacy'=>'identifiable','max_choices'=>1,'seats'=>1,'threshold'=>'absolute','ratification_scope'=>'slate']);
$member=$k->one("SELECT id FROM members WHERE com='QAENSAYO-001'")['id']; $el->candidate($u,$id,['member_id'=>$member,'bio'=>'Ensayo']);
$cid=$k->one('SELECT id FROM candidates WHERE election_id=?',[$id])['id'];
$round=$el->open($u,$id,[$cid]);
echo 'QUORUM='.Kernel::json(['asistencia'=>$q['attended'],'minimo'=>$q['minimum'],'semaforo'=>$q['signal'],'ronda_abierta'=>$round])."\n";
