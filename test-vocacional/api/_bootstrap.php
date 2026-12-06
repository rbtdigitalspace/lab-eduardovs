<?php
/**
 * _bootstrap.php — Se incluye al inicio de cada endpoint.
 *
 * Bloques:
 *   1. Cabeceras y sesión (el estado del test vive en la sesión, no en base de datos).
 *   2. Carga de configuración con la "regla del espejo": public_html → private_html.
 *   3. Funciones comunes: responder JSON, leer el cuerpo, estado del test, límites.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
session_name('test_vocacional');
session_start();

const DIMENSIONES = ['R', 'I', 'A', 'S', 'E', 'C'];
const RAIZ_PUBLICA = __DIR__ . '/..';

$CONFIG = cargarConfig();

// ---------------------------------------------------------------------
// Configuración
// ---------------------------------------------------------------------

/**
 * Regla del espejo: esta carpeta está en
 *   .../public_html/eduardovs/test-vocacional
 * y su configuración secreta en
 *   .../private_html/eduardovs/test-vocacional/config.php
 * Para desarrollo local se acepta config.local.php junto al proyecto (no se sube a GitHub).
 */
function cargarConfig(): array
{
    $raiz = realpath(RAIZ_PUBLICA) ?: RAIZ_PUBLICA;
    $raiz = str_replace('\\', '/', $raiz);
    $candidatos = [];

    $pos = strpos($raiz, '/public_html/');
    if ($pos !== false) {
        $candidatos[] = substr_replace($raiz, '/private_html/', $pos, strlen('/public_html/')) . '/config.php';
    }
    $candidatos[] = $raiz . '/config.local.php';

    foreach ($candidatos as $ruta) {
        if (is_file($ruta)) {
            $config = require $ruta;
            if (is_array($config)) return $config;
        }
    }
    error_log('Test vocacional: no se encontró config. Rutas probadas: ' . implode(', ', $candidatos));
    responder(500, ['error' => 'El test no está configurado todavía.']);
}

// ---------------------------------------------------------------------
// Utilidades HTTP
// ---------------------------------------------------------------------

function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function exigirMetodo(string $metodo): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $metodo) {
        header('Allow: ' . $metodo);
        responder(405, ['error' => "Usa el método $metodo en este endpoint."]);
    }
}

function leerEntrada(): array
{
    $datos = json_decode((string) file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

// ---------------------------------------------------------------------
// Estado del test (en sesión)
// ---------------------------------------------------------------------

function estadoNuevo(string $nombre): array
{
    return [
        'nombre'     => $nombre,
        'historial'  => [],   // [{role, content}] en formato de la API
        'evidencias' => [],   // [{dimension, intensidad, frase, turno}]
        'turnos'     => 0,
        'terminado'  => false,
        'informe'    => null,
    ];
}

function &estado(): array
{
    if (!isset($_SESSION['tv'])) {
        responder(409, ['error' => 'No hay un test en curso. Llama primero a api/iniciar.php.']);
    }
    return $_SESSION['tv'];
}

/** Suma de intensidades y número de evidencias por dimensión. */
function calcularPuntajes(array $evidencias): array
{
    $res = [];
    foreach (DIMENSIONES as $d) $res[$d] = ['puntaje' => 0, 'evidencias' => 0];
    foreach ($evidencias as $e) {
        $res[$e['dimension']]['puntaje'] += $e['intensidad'];
        $res[$e['dimension']]['evidencias']++;
    }
    return $res;
}

/** Código RIASEC: las 3 dimensiones con mayor puntaje. */
function codigoRiasec(array $puntajes): string
{
    $orden = $puntajes;
    uksort($orden, function ($a, $b) use ($puntajes) {
        return $puntajes[$b]['puntaje'] <=> $puntajes[$a]['puntaje'] ?: strcmp($a, $b);
    });
    return implode('', array_slice(array_keys($orden), 0, 3));
}

/** Avance de 0 a 100: cuántas dimensiones tienen evidencia suficiente. */
function calcularAvance(array $puntajes, int $turnos, array $config): int
{
    $minimo = (int) ($config['min_evidencias_por_dimension'] ?? 2);
    $suma = 0;
    foreach ($puntajes as $p) $suma += min($p['evidencias'], $minimo) / $minimo;
    $porCobertura = $suma / count(DIMENSIONES);
    $porMinimo = $turnos / max(1, (int) $config['min_turnos']);
    $porMaximo = $turnos / max(1, (int) $config['max_turnos']);
    // Avanza por cobertura, pero nunca más rápido que los turnos mínimos; al llegar al máximo, 100%.
    return (int) round(100 * min(1, max(min($porCobertura, $porMinimo), $porMaximo)));
}

function resumenParaCliente(array $tv, array $config): array
{
    $puntajes = calcularPuntajes($tv['evidencias']);
    return [
        'turnos'    => $tv['turnos'],
        'avance'    => calcularAvance($puntajes, $tv['turnos'], $config),
        'puntajes'  => $puntajes,
        'codigo'    => codigoRiasec($puntajes),
        'terminado' => $tv['terminado'],
    ];
}

// ---------------------------------------------------------------------
// Límites de uso (cuidan el saldo de la API)
// ---------------------------------------------------------------------

function controlarLimites(array $config): void
{
    $_SESSION['llamadas'] = ($_SESSION['llamadas'] ?? 0) + 1;
    if ($_SESSION['llamadas'] > (int) $config['max_llamadas_sesion']) {
        responder(429, ['error' => 'Llegaste al límite de uso de esta sesión. Intenta más tarde.']);
    }
    $archivo = sys_get_temp_dir() . '/test_vocacional_' . date('Ymd') . '.cnt';
    $h = @fopen($archivo, 'c+');
    if (!$h) return;
    flock($h, LOCK_EX);
    $n = (int) stream_get_contents($h) + 1;
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, (string) $n);
    flock($h, LOCK_UN);
    fclose($h);
    if ($n > (int) $config['max_llamadas_dia']) {
        responder(429, ['error' => 'El test llegó a su límite de uso de hoy. Vuelve mañana.']);
    }
}

function leerJsonDatos(string $archivo): array
{
    $datos = json_decode((string) @file_get_contents(RAIZ_PUBLICA . '/data/' . $archivo), true);
    return is_array($datos) ? $datos : [];
}
