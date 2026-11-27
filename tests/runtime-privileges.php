<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$queries = ["UPDATE ballots SET kind='valid' WHERE 1=0","DELETE FROM ballots WHERE 1=0","UPDATE rounds SET rules_snapshot=rules_snapshot WHERE 1=0","UPDATE round_voters SET snapshot=snapshot WHERE 1=0","UPDATE audit_log SET action=action WHERE 1=0","DELETE FROM audit_log WHERE 1=0","ALTER TABLE ballots COMMENT='test'","UPDATE solicitudes_inscripcion SET huella=huella WHERE 1=0","DELETE FROM solicitudes_inscripcion WHERE 1=0","UPDATE historial_edicion SET accion=accion WHERE 1=0","DELETE FROM historial_edicion WHERE 1=0"];
$queries=array_merge($queries,["UPDATE payments SET amount_cents=amount_cents WHERE 1=0","DELETE FROM payments WHERE 1=0","UPDATE correos_evento SET mensaje_html=mensaje_html WHERE 1=0","DELETE FROM correos_evento WHERE 1=0"]);
$checks = 0;
array_push($queries,"DELETE FROM documentos_miembro WHERE 1=0","UPDATE documentos_miembro SET archivo=archivo WHERE 1=0");
array_push($queries,"DELETE FROM papelera WHERE 1=0","UPDATE papelera SET vence_el=vence_el WHERE 1=0","UPDATE papelera SET datos=datos WHERE 1=0");
array_push($queries,"DELETE FROM recuperaciones_acceso WHERE 1=0","UPDATE recuperaciones_acceso SET huella=huella WHERE 1=0","UPDATE recuperaciones_acceso SET vence_el=vence_el WHERE 1=0");
array_push($queries,"DELETE FROM pantallas_edicion WHERE 1=0","UPDATE pantallas_edicion SET token_publico=token_publico WHERE 1=0","UPDATE pantallas_edicion SET edicion_id=edicion_id WHERE 1=0");
array_push($queries,"DELETE FROM codigos_acceso WHERE 1=0","UPDATE codigos_acceso SET huella_codigo=huella_codigo WHERE 1=0","UPDATE codigos_acceso SET vence_el=vence_el WHERE 1=0","UPDATE codigos_acceso SET cuenta_id=cuenta_id WHERE 1=0");
foreach ($queries as $sql) {
    try {
        $k->db->exec(Concilio\Schema::sql($sql));
        throw new RuntimeException('Privilegio excesivo: '.$sql);
    } catch (PDOException $e) {
        if (!in_array($e->errorInfo[1] ?? 0, [1142,1143], true)) {
            throw $e;
        }$checks++;
    }
}
file_put_contents(dirname(__DIR__).'/storage/privileges-report.json', json_encode(['passed' => $checks,'at' => gmdate('c')]));
echo "PASS $checks operaciones prohibidas al usuario de ejecución.\n";
