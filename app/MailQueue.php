<?php

declare(strict_types=1);

namespace Concilio;

final class MailQueue
{
    public static function process(Kernel $k, int $limit = 25): array
    {
        $out = ['sent' => 0,'cancelled' => 0,'failed' => 0,'unconfigured' => 0];
        if (!$k->one("SELECT GET_LOCK(CONCAT(DATABASE(),':event_mail'),0) acquired")['acquired']) {
            return$out;
        }
        try {
            foreach ($k->all("SELECT * FROM correos_evento WHERE estado IN ('pending','failed') AND intentos<3 ORDER BY id LIMIT ".max(1, min(100, $limit))) as $job) {
                $settings = (new Events($k))->edition((int)$job['edition_id'])['settings'];
                if (empty($settings['smtp_host']) || empty($settings['smtp_from'])) {
                    $out['unconfigured']++;
                    continue;
                }
                try {
                    if ((new MailEvents($k))->deliver($job)) {
                        $out['sent']++;
                    } else {
                        $out['cancelled']++;
                    }
                } catch (\Throwable $e) {
                    $k->run("UPDATE correos_evento SET estado='failed',intentos=intentos+1,ultimo_error='No se pudo entregar por SMTP; verifica servidor, remitente y conectividad.' WHERE id=?", [$job['id']]);
                    $out['failed']++;
                }
            }
        } finally {
            $k->one("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':event_mail'))");
        }
        return$out;
    }
}
