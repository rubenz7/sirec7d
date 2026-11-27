<?php

declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$config = require $argv[1];
$k = new Concilio\Kernel($config);
$d = json_decode(base64_decode($argv[2]), true);
$u = $k->one('SELECT * FROM accounts WHERE id=?', [$d['user']]);
try {
    switch ($d['task']) {
        case 'screen_command':$r=(new Concilio\ScreenDisplay($k))->command($u,(int)$d['edition'],(int)$d['election'],$d['mode'],isset($d['candidate'])?(int)$d['candidate']:null,(int)$d['revision']);
            break;
        case 'code_verify': $_SESSION=['otp_challenge'=>$d['nonce']]; (new Concilio\EmailCode($k))->verify($d['code']); $r=['ok'=>1]; break;
        case 'recover_access':(new Concilio\ParticipantAccess($k))->recover($d['token'],$d['password'],$d['password']);
            $r=['ok'=>1];
            break;
        case 'trash_restore':(new Concilio\TrashBin($k))->restore($u,(int)$d['trash']);
            $r=['ok'=>1];
            break;
        case 'pay':$r=['id'=>(new Concilio\Ledger($k))->pay($u,(int)$d['reg'],$d['data'])];
            break;
        case 'member':$id = (new Concilio\Registry($k))->member($u, $d['data']);
            $r = $k->one('SELECT id,com FROM members WHERE id=?', [$id]);
            break;
        case 'vote':$r = (new Concilio\Elections($k))->vote($u, $d['round'], 'valid', [$d['candidate']], $d['key']);
            break;
        case 'close':$r = (new Concilio\Elections($k))->close($u, $d['round']);
            break;
        case 'seat':(new Concilio\Registry($k))->seat($u, $d['reg'], $d['seat']);
            $r = ['ok' => 1];
            break;
    }echo json_encode(['success' => true,'data' => $r]);
} catch (Concilio\Problem $e) {
    echo json_encode(['success' => false,'status' => $e->status,'message' => $e->getMessage()]);
}
