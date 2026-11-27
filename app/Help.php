<?php

declare(strict_types=1);

namespace Concilio;

final class Help
{
    public static function text(string $field): string
    {
        if ($field === 'candidate_requirement') {
            return 'Restringe candidaturas a una responsabilidad vigente registrada en Cargos. Sobreveedor y Ministro asociado son responsabilidades, no grados: ser Ministro por sí solo no las acredita.';
        }
        return match($field) {
            'method' => 'Mayoría: una candidatura necesita superar el umbral aprobado. Pluralidad: ganan quienes tengan más votos hasta cubrir los puestos; un empate en el último puesto requiere desempate. Ratificación: se aprueba o rechaza una persona o planilla con Sí/No.',
            'denominator' => 'Define N. Ejemplo: 30 habilitados, 25 boletas emitidas y 22 válidas. El padrón usa 30; emitidos usa 25 (incluye nulos y abstenciones explícitas); válidos usa 22. Con mayoría absoluta los mínimos son 16, 13 y 12 respectivamente. Ajustes puede incluir quienes no votaron en la base de emitidos. La regla se congela al abrir la ronda.',
            'privacy' => 'Identificable conserva la relación entre cuenta y voto y permite consultarla sólo con el permiso nominal y la opción de ajustes habilitados. La otra opción elimina ese vínculo de consulta en la boleta, pero no constituye una garantía de anonimato criptográfico.',
            'threshold' => 'Mayoría absoluta calcula ⌊N/2⌋ + 1. Dos tercios, 75 % y porcentaje personalizado se redondean hacia arriba: con 25 votos, dos tercios requieren 17 y 75 % requieren 19. En pluralidad no se utiliza este umbral.',
            'nonvoter_policy' => 'Esta regla se conserva al abrir cada ronda. Afecta al umbral cuando la base elegida es votos emitidos; no crea boletas ni modifica rondas anteriores. En votos válidos y padrón habilitado se conserva su base propia.',
            'fixed_votes' => 'Sólo aplica al umbral de número fijo. Ejemplo: 201 significa que una candidatura necesita al menos 201 votos, independientemente de la participación. Requiere aprobación previa.',
            'source_election' => 'Limita las candidaturas de esta elección a personas que ya fueron electas en otra elección de esta misma edición. Ejemplo: elegir presidente entre los dos miembros del CEG previamente electos. No asigna cargos automáticamente ni crea candidaturas.',
            'ratification_scope' => 'Sólo se usa en votación por ratificación. Planilla completa somete a todos los integrantes a una única decisión Sí/No; individual somete a una persona. El sistema no combina votos de elecciones distintas.',
            'approval_reference' => 'Registro de quién aprobó las reglas y dónde consta el acuerdo (por ejemplo, sesión y punto del acta). No es un archivo adjunto ni cambia la fórmula; queda conservado en la fotografía de cada ronda.',
            'allow_abstain' => 'Añade el botón Abstenerme a la boleta. Se registra como voto emitido sin candidatura. La abstención por no votar se registra por separado según Ajustes.',
            'max_choices' => 'Cuántas candidaturas distintas puede marcar una persona en una misma boleta. En mayoría es 1. En pluralidad puede ser menor o igual al número de candidaturas; una persona no puede marcar dos veces al mismo candidato.',
            'seats' => 'Número de puestos que resuelve esta ronda por pluralidad. No es el número de marcas por votante. Mayoría y ratificación resuelven una decisión por ronda.',
            'total_winners' => 'Para elecciones consecutivas por mayoría, indica cuántas personas deben resultar electas en total. En la renovación del CEG son dos; cada integrante necesita ganar su propia ronda.',
            'district' => 'Distrito de pertenencia. En una elección, vacío significa votación nacional: todos los distritos votan por cada sobreveedor.',
            'quorum_minimum' => 'Número de asistentes necesario para cumplir quórum. El semáforo compara asistentes de cada día con este mínimo: rojo <75%, amarillo desde 75% hasta menos de 100%, verde desde 100%. No cancela automáticamente la edición.',
            'tipo_administrador' => 'El tipo fija el alcance operativo. Administrador, Secretaría y Tesorería inscriben a nivel nacional; Sobreveedor se limita a su distrito. Mesa conciliar consulta asistencia y quórum. Elecciones requiere además su permiso específico.',
            'request_key' => 'Identificador de reintento para evitar inscripciones duplicadas.',
            default => ''
        };
    }
    public static function html(string $field): string
    {
        $text = self::text($field);
        return $text === '' ? '' : '<small class="field-help">'.Icons::html('circle-info').' '.htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</small>';
    }
}
