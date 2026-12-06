<?php
/**
 * PLANTILLA de configuración (esta sí va a GitHub, sin la clave).
 *
 * Cómo usarla:
 *   1. Copia este archivo a:  private_html/eduardovs/test-vocacional/config.php
 *      (la misma ruta que el proyecto, pero cambiando public_html por private_html)
 *   2. Pega tu clave real en 'api_key'.
 *   3. Nunca subas config.php a GitHub.
 *
 * Para probar en tu computadora (sin private_html), puedes copiarla como
 * config.local.php en la raíz del proyecto; .gitignore ya la excluye.
 */
return [
    'api_key'           => 'sk-ant-PEGA-AQUI-TU-CLAVE',

    // Modelos: la conversación usa uno rápido y barato; el informe, uno que redacta mejor.
    'modelo_entrevista' => 'claude-haiku-5-5',
    'modelo_informe'    => 'claude-sonnet-5-5',   // cambia a claude-haiku-5-5 para gastar menos

    // Reglas del test
    'min_turnos'                   => 8,   // preguntas mínimas antes de terminar
    'max_turnos'                   => 15,  // preguntas máximas
    'min_evidencias_por_dimension' => 2,   // evidencias para considerar cubierta una dimensión
    'turnos_para_informe'          => 5,   // mínimo para pedir el informe antes de terminar

    // Límites de uso (cuidan tu saldo)
    'max_llamadas_sesion' => 40,
    'max_llamadas_dia'    => 500,
];
