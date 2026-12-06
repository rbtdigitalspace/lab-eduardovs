<?php
/**
 * claude.php — Cliente mínimo de la API de Claude (Messages API).
 * Reutilizable en otros proyectos del hub: solo necesita la configuración.
 */
declare(strict_types=1);

/**
 * Llama a POST /v1/messages y devuelve la respuesta decodificada (objetos), o null si falla.
 *
 * @param array       $config      Configuración con api_key (y opcionalmente api_url).
 * @param string      $modelo      Id del modelo, por ejemplo claude-haiku-5-5.
 * @param string      $system      Instrucciones del sistema.
 * @param array       $mensajes    Historial [{role, content}] que empieza con 'user'.
 * @param array       $herramientas Definiciones de tools (puede ir vacío).
 * @param array|null  $forzar      tool_choice, por ejemplo ['type' => 'tool', 'name' => 'x'].
 */
function llamarClaude(array $config, string $modelo, string $system, array $mensajes, array $herramientas = [], ?array $forzar = null, int $maxTokens = 1024)
{
    $cuerpo = [
        'model'      => $modelo,
        'max_tokens' => $maxTokens,
        'system'     => $system,
        'messages'   => $mensajes,
    ];
    if ($herramientas) $cuerpo['tools'] = $herramientas;
    if ($forzar) $cuerpo['tool_choice'] = $forzar;

    $ch = curl_init($config['api_url'] ?? 'https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_HTTPHEADER     => [
            'content-type: application/json',
            'x-api-key: ' . $config['api_key'],
            'anthropic-version: 2023-06-01',
        ],
        CURLOPT_POSTFIELDS     => json_encode($cuerpo, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $codigo >= 400) {
        error_log("Test vocacional: la API respondió $codigo $error " . substr((string) $raw, 0, 500));
        return null;
    }
    return json_decode($raw);
}

/** Devuelve el input del primer bloque tool_use con ese nombre, como arreglo. */
function extraerHerramienta($respuesta, string $nombre): ?array
{
    if (!$respuesta || !isset($respuesta->content)) return null;
    foreach ($respuesta->content as $bloque) {
        if (($bloque->type ?? '') === 'tool_use' && $bloque->name === $nombre) {
            return json_decode(json_encode($bloque->input), true);
        }
    }
    return null;
}
