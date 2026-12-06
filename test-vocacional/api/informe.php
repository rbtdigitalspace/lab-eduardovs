<?php
/**
 * POST api/informe.php
 * Respuesta: {"informe": {...}, "estado": {...}}
 *
 * Genera el informe final con el modelo de informes (por defecto Sonnet).
 * El código RIASEC y los puntajes los calcula PHP; la IA solo redacta e interpreta.
 * Si ya se generó, devuelve el mismo informe sin volver a gastar.
 */
require __DIR__ . '/_bootstrap.php';
require __DIR__ . '/claude.php';
exigirMetodo('POST');

$tv = &estado();
if ($tv['informe']) responder(200, ['informe' => $tv['informe'], 'estado' => resumenParaCliente($tv, $CONFIG)]);

$minimoTurnos = (int) ($CONFIG['turnos_para_informe'] ?? 5);
if ($tv['turnos'] < $minimoTurnos) {
    responder(409, ['error' => "Responde al menos $minimoTurnos preguntas para poder generar tu informe."]);
}

controlarLimites($CONFIG);

$puntajes = calcularPuntajes($tv['evidencias']);
$codigo = codigoRiasec($puntajes);
$riasec = leerJsonDatos('riasec.json');

$datos = [
    'nombre'          => $tv['nombre'] ?: null,
    'codigo_riasec'   => $codigo,
    'puntajes'        => $puntajes,
    'evidencias'      => array_map(fn($e) => ['dimension' => $e['dimension'], 'intensidad' => $e['intensidad'], 'frase' => $e['frase']], $tv['evidencias']),
    'referencia_riasec' => $riasec['dimensiones'] ?? [],
];

$system = <<<TXT
Eres un orientador vocacional que escribe un informe para un joven peruano que acaba de terminar el colegio. Recibirás sus puntajes RIASEC (calculados por el sistema), su código de tres letras y las frases que dijo durante la conversación.

Reglas:
- El código RIASEC ya está calculado: úsalo tal cual, no lo cambies.
- Sustenta cada conclusión con las frases del joven. No inventes gustos ni datos que no dijo.
- Tutea, con tono cálido, claro y motivador, sin exagerar.
- Sugiere entre 6 y 8 rutas variadas y realistas para Perú: carreras universitarias, carreras técnicas de instituto, cursos cortos u oficios. Puedes usar la referencia de carreras, pero adapta.
- No inventes costos, puntajes de ingreso, fechas ni nombres de becas.
- Si la evidencia es escasa o pareja entre dimensiones, dilo con honestidad y sugiere explorar más.
- Entrega el resultado solo con la herramienta entregar_informe.
TXT;

$herramienta = [
    'name' => 'entregar_informe',
    'description' => 'Entrega el informe vocacional estructurado.',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'titulo'      => ['type' => 'string', 'description' => 'Título corto y personal del perfil, por ejemplo "Creativa con vocación de servicio".'],
            'resumen'     => ['type' => 'string', 'description' => 'Dos o tres oraciones que describen su perfil.'],
            'dimensiones' => [
                'type' => 'array',
                'description' => 'Comentario de las 3 dimensiones principales, en orden.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'codigo'     => ['type' => 'string', 'enum' => DIMENSIONES],
                        'comentario' => ['type' => 'string', 'description' => 'Qué significa en su caso, citando alguna frase suya.'],
                    ],
                    'required' => ['codigo', 'comentario'],
                ],
            ],
            'fortalezas' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '3 a 5 fortalezas que mostró.'],
            'rutas' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'nombre'  => ['type' => 'string'],
                        'tipo'    => ['type' => 'string', 'enum' => ['universidad', 'instituto', 'curso corto', 'oficio']],
                        'por_que' => ['type' => 'string', 'description' => 'Una oración que conecte la ruta con su perfil.'],
                    ],
                    'required' => ['nombre', 'tipo', 'por_que'],
                ],
            ],
            'siguientes_pasos' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '3 a 5 acciones concretas para explorar estas opciones.'],
            'nota_confianza'   => ['type' => 'string', 'description' => 'Una oración sobre qué tan sólida es la evidencia y qué conviene explorar más.'],
        ],
        'required' => ['titulo', 'resumen', 'dimensiones', 'fortalezas', 'rutas', 'siguientes_pasos', 'nota_confianza'],
    ],
];

$resp = llamarClaude(
    $CONFIG,
    $CONFIG['modelo_informe'],
    $system,
    [['role' => 'user', 'content' => json_encode($datos, JSON_UNESCAPED_UNICODE)]],
    [$herramienta],
    ['type' => 'tool', 'name' => 'entregar_informe'],
    3000
);
$informe = extraerHerramienta($resp, 'entregar_informe');
if (!$informe) responder(502, ['error' => 'No pude generar el informe. Intenta de nuevo en un momento.']);

$informe['codigo'] = $codigo;
$informe['nombre'] = $tv['nombre'];
$informe['fecha'] = date('d/m/Y');
$tv['informe'] = $informe;
$tv['terminado'] = true;

responder(200, ['informe' => $informe, 'estado' => resumenParaCliente($tv, $CONFIG)]);
