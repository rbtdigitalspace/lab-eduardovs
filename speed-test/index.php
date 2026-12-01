<?php
/* =============================================================================
   SPEED TEST LIGERO · RBT Digital Space
   Un solo archivo: el mismo index.php muestra la página y atiende las mediciones.

   Cómo responde según la "acción" que le piden:
     (sin acción)        → muestra la página (HTML + CSS + JavaScript)
     ?accion=iniciar     → entrega un BOLETO para hacer una prueba (o la rechaza)
     ?accion=ping        → responde vacío y rápido (mide la latencia)
     ?accion=descarga    → envía datos aleatorios (mide la descarga)
     ?accion=carga       → recibe datos y los descarta (mide la carga)
     ?accion=finalizar   → cierra el boleto y anota la prueba en el registro

   Importante: mide la velocidad entre TU equipo y ESTE hosting, no "tu internet"
   en general. Sin librerías: solo PHP, fetch, XMLHttpRequest y canvas.
   ============================================================================= */
declare(strict_types=1);

/* ---------- 1. CONFIGURACIÓN (todo se ajusta aquí, sin tocar la lógica) ---------- */
const INTEGRANTE = 'eduardovs';     // carpeta del integrante dentro de private_html
const PROYECTO   = 'speed-test';    // subcarpeta de este proyecto
const MB = 1048576;

// Fases de la prueba ligera: unas 30 mediciones válidas en cada fase principal
// 'mb' = tope de MB de cada fase: si la conexión es muy rápida, la fase termina antes
const FASES = [
    ['id' => 'descarga1', 'tipo' => 'descarga', 'nombre' => 'Descarga · 1 conexión',  'conexiones' => 1, 'duracion' => 4, 'descarte' => 1.0, 'mb' => 30],
    ['id' => 'descarga',  'tipo' => 'descarga', 'nombre' => 'Descarga · 4 conexiones', 'conexiones' => 4, 'duracion' => 8, 'descarte' => 2.0, 'mb' => 80],
    ['id' => 'carga',     'tipo' => 'carga',    'nombre' => 'Carga · 4 conexiones',    'conexiones' => 4, 'duracion' => 6, 'descarte' => 1.5, 'mb' => 40],
];
const PINGS          = 10;          // cantidad de pings (el primero se descarta)
const MUESTRA_MS     = 200;         // una medición cada 200 milisegundos
const TAM_DESCARGA   = 4 * MB;      // tamaño de cada petición de descarga
const TAM_CARGA      = 1 * MB;      // tamaño de cada envío de carga

// Protección del hosting (los límites los pone el SERVIDOR, no el navegador)
const MB_MAX_BOLETO        = 150;   // tope de MB por prueba (suma de los topes de cada fase)
const BOLETO_VIGENCIA      = 90;    // segundos que dura un boleto
const ESPERA_ENTRE_PRUEBAS = 60;    // segundos entre pruebas del mismo visitante
const PRUEBAS_POR_HORA     = 10;    // máximo de pruebas por visitante por hora
const SIMULTANEAS_MAX      = 3;     // máximo de pruebas al mismo tiempo en todo el sitio

/* ---------- 2. CARPETA PRIVADA (fuera de public_html) ---------- */
/* Busca private_html subiendo carpetas desde aquí. Ahí van el interruptor de apagado,
   los boletos y el registro de uso: no se ven desde la web y GitHub no los pisa. */
function carpetaDatos(): array
{
    static $res = null;
    if ($res !== null) return $res;
    $dir = __DIR__;
    for ($i = 0; $i < 6; $i++) {
        if (@is_dir($dir . '/private_html')) {
            $res = [$dir . '/private_html/' . INTEGRANTE . '/' . PROYECTO, false];
            break;
        }
        $padre = dirname($dir);
        if ($padre === $dir) break;
        $dir = $padre;
    }
    if ($res === null) {
        // Respaldo (por ejemplo, en una PC local): carpeta _datos bloqueada a la web
        $res = [__DIR__ . '/_datos', true];
    }
    foreach (['', '/boletos', '/limites'] as $sub) {
        if (!is_dir($res[0] . $sub)) @mkdir($res[0] . $sub, 0750, true);
    }
    if ($res[1] && !file_exists($res[0] . '/.htaccess')) {
        file_put_contents($res[0] . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    return $res;
}
function ruta(string $archivo): string { return carpetaDatos()[0] . '/' . $archivo; }

/* ---------- 3. UTILIDADES ---------- */
function config(): array
{
    // config.json es el INTERRUPTOR: cambia "habilitado" a false para apagar la prueba
    $f = ruta('config.json');
    if (!file_exists($f)) {
        file_put_contents($f, json_encode([
            'habilitado' => true,
            'sal'        => bin2hex(random_bytes(16)),   // para anonimizar la IP
        ], JSON_PRETTY_PRINT));
    }
    $c = json_decode((string)file_get_contents($f), true) ?: [];
    return $c + ['habilitado' => true, 'sal' => 'rbt'];
}

function visitante(): string
{
    // Nunca guardamos la IP: solo un código derivado que no se puede revertir
    return substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0') . config()['sal']), 0, 16);
}

function responderJson(array $datos, int $codigo = 200): never
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

/* Lee y modifica un JSON con candado (flock): evita que dos peticiones
   simultáneas pisen el mismo archivo. */
function modificarJson(string $archivo, callable $cambio): mixed
{
    $fp = fopen($archivo, 'c+');
    if (!$fp) return null;
    flock($fp, LOCK_EX);
    $datos = json_decode((string)stream_get_contents($fp), true) ?: [];
    [$datos, $resultado] = $cambio($datos);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($datos));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $resultado;
}

function archivoBoleto(string $id): ?string
{
    return preg_match('/^[a-f0-9]{32}$/', $id) ? ruta('boletos/' . $id . '.json') : null;
}

function boletoValido(string $id): ?array
{
    $f = archivoBoleto($id);
    if (!$f || !file_exists($f)) return null;
    $fp = fopen($f, 'r');
    if (!$fp) return null;
    flock($fp, LOCK_SH);             // espera si otra petición lo está escribiendo
    $b = json_decode((string)stream_get_contents($fp), true);
    flock($fp, LOCK_UN);
    fclose($fp);
    if (!$b || $b['cerrado'] || $b['expira'] < time()) return null;
    return $b;
}

/* Reserva bytes del boleto ANTES de enviarlos o recibirlos.
   Si el boleto llegó a su tope, devuelve 0 y la petición se rechaza. */
function reservarBytes(string $id, int $pedidos, string $tipo, string $fase): int
{
    $f = archivoBoleto($id);
    $topeFase = 0;
    foreach (FASES as $x) if ($x['id'] === $fase && $x['tipo'] === $tipo) $topeFase = $x['mb'] * MB;
    if (!$f || !file_exists($f) || !$topeFase) return 0;
    return (int)modificarJson($f, function (array $b) use ($pedidos, $tipo, $fase, $topeFase) {
        if (!$b || $b['cerrado'] || $b['expira'] < time()) return [$b, 0];
        $usadosTotal = $b['bytes_descarga'] + $b['bytes_carga'];
        $usadosFase  = $b['fases'][$fase] ?? 0;
        $libres = max(0, min(MB_MAX_BOLETO * MB - $usadosTotal, $topeFase - $usadosFase));
        $asignados = min($pedidos, $libres);
        $b['bytes_' . $tipo] += $asignados;
        $b['fases'][$fase] = $usadosFase + $asignados;
        return [$b, $asignados];
    });
}

function anotarUso(array $fila): void
{
    $f = ruta('uso.csv');
    if (file_exists($f) && filesize($f) > 5 * MB) return;   // el registro tampoco crece sin límite
    $nuevo = !file_exists($f);
    $fp = fopen($f, 'a');
    flock($fp, LOCK_EX);
    if ($nuevo) fputcsv($fp, ['fecha', 'hora', 'visitante', 'estado', 'modo', 'mb_descarga', 'mb_carga', 'ping_ms', 'descarga_mbps', 'carga_mbps'], ',', '"', '');
    fputcsv($fp, $fila, ',', '"', '');
    flock($fp, LOCK_UN);
    fclose($fp);
}

function usoDeHoy(): array
{
    $f = ruta('uso.csv');
    $hoy = date('Y-m-d');
    $pruebas = 0; $mb = 0.0;
    if (file_exists($f) && ($fp = fopen($f, 'r'))) {
        while (($l = fgetcsv($fp, 0, ',', '"', '')) !== false) {
            if (($l[0] ?? '') === $hoy && ($l[3] ?? '') === 'completa') {
                $pruebas++;
                $mb += (float)$l[5] + (float)$l[6];
            }
        }
        fclose($fp);
    }
    return ['pruebas' => $pruebas, 'mb' => round($mb, 1)];
}

function limpiarViejos(): void
{
    foreach (glob(ruta('boletos/*.json')) ?: [] as $f) if (filemtime($f) < time() - 600) @unlink($f);
    foreach (glob(ruta('limites/*.json')) ?: [] as $f) if (filemtime($f) < time() - 7200) @unlink($f);
}

/* ---------- 4. ACCIONES ---------- */
date_default_timezone_set('America/Lima');
header('X-Robots-Tag: noindex, nofollow');   // que los buscadores no la indexen
$accion = $_GET['accion'] ?? '';
$boleto = (string)($_GET['b'] ?? '');
$fase   = (string)($_GET['f'] ?? '');   // fase a la que se cobra el consumo

if ($accion !== '' && !config()['habilitado']) {
    responderJson(['ok' => false, 'mensaje' => 'La prueba está desactivada temporalmente.'], 503);
}

switch ($accion) {

    /* --- 4.1 Entregar un boleto (aquí actúan los límites contra bots) --- */
    case 'iniciar':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') responderJson(['ok' => false], 405);
        limpiarViejos();
        $quien = visitante();
        $ahora = time();
        $entrada = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $modo = (!empty($entrada['comp']) || !empty($entrada['cache'])) ? 'laboratorio' : 'normal';

        // a) Límite por visitante: espera entre pruebas y máximo por hora
        $rechazo = modificarJson(ruta('limites/' . $quien . '.json'), function (array $l) use ($ahora) {
            $l = array_values(array_filter($l, fn($t) => $t > $ahora - 3600));
            if ($l && end($l) > $ahora - ESPERA_ENTRE_PRUEBAS) {
                return [$l, 'Espera ' . (end($l) + ESPERA_ENTRE_PRUEBAS - $ahora) . ' segundos antes de otra prueba.'];
            }
            if (count($l) >= PRUEBAS_POR_HORA) {
                $min = (int)ceil(($l[0] + 3600 - $ahora) / 60);
                return [$l, 'Llegaste al máximo de ' . PRUEBAS_POR_HORA . " pruebas por hora. Intenta en $min minutos."];
            }
            $l[] = $ahora;
            return [$l, null];
        });
        if ($rechazo) {
            anotarUso([date('Y-m-d'), date('H:i:s'), $quien, 'rechazada', $modo, 0, 0, '', '', '']);
            responderJson(['ok' => false, 'mensaje' => $rechazo], 429);
        }

        // b) Límite global: pocas pruebas al mismo tiempo en todo el laboratorio
        $activas = 0;
        foreach (glob(ruta('boletos/*.json')) ?: [] as $f) {
            $b = json_decode((string)file_get_contents($f), true);
            if ($b && !$b['cerrado'] && $b['expira'] > $ahora) $activas++;
        }
        if ($activas >= SIMULTANEAS_MAX) {
            responderJson(['ok' => false, 'mensaje' => 'El servidor está ocupado con otras pruebas. Intenta en un momento.'], 429);
        }

        // c) Crear el boleto
        $id = bin2hex(random_bytes(16));
        file_put_contents(archivoBoleto($id), json_encode([
            'id' => $id, 'visitante' => $quien, 'modo' => $modo,
            'creado' => $ahora, 'expira' => $ahora + BOLETO_VIGENCIA, 'cerrado' => false,
            'bytes_descarga' => 0, 'bytes_carga' => 0, 'fases' => [],
        ]));
        responderJson(['ok' => true, 'boleto' => $id]);

    /* --- 4.2 Ping: responder vacío lo más rápido posible --- */
    case 'ping':
        if (!boletoValido($boleto)) responderJson(['ok' => false], 403);
        header('Cache-Control: no-store');
        http_response_code(204);
        exit;

    /* --- 4.3 Descarga: enviar datos --- */
    case 'descarga':
        if (!boletoValido($boleto)) responderJson(['ok' => false, 'mensaje' => 'Boleto inválido o vencido.'], 403);
        $tam = max(65536, min(8 * MB, (int)($_GET['tam'] ?? TAM_DESCARGA)));
        $labCompresion = !empty($_GET['comp']);
        $labCache = empty($_GET['r']);   // sin código único = el navegador puede usar su caché

        @ini_set('zlib.output_compression', 'Off');
        if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
        while (ob_get_level()) ob_end_clean();
        set_time_limit(60);

        if ($labCache) {
            header('Cache-Control: public, max-age=120');     // MODO LABORATORIO: se permite guardar
        } else {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-LiteSpeed-Cache-Control: no-cache');
        }

        if ($labCompresion) {
            // MODO LABORATORIO: datos repetidos ("AAAA…") que se comprimen muchísimo
            $datos = gzencode(str_repeat('A', $tam), 6);
            $asignados = reservarBytes($boleto, strlen($datos), 'descarga', $fase);
            if ($asignados < strlen($datos)) responderJson(['ok' => false, 'mensaje' => 'Tope de MB de la fase alcanzado.'], 429);
            header('Content-Type: text/plain');
            header('Content-Encoding: gzip');
            header('Content-Length: ' . strlen($datos));
            echo $datos;
            exit;
        }

        // NORMAL: datos aleatorios, imposibles de comprimir
        $asignados = reservarBytes($boleto, $tam, 'descarga', $fase);
        if ($asignados <= 0) responderJson(['ok' => false, 'mensaje' => 'Tope de MB de la fase alcanzado.'], 429);
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . $asignados);
        $restante = $asignados;
        while ($restante > 0) {
            $n = min(MB, $restante);
            echo random_bytes($n);    // se genera en memoria: no se lee nada del disco
            flush();
            $restante -= $n;
            if (connection_aborted()) break;
        }
        exit;

    /* --- 4.4 Carga: recibir datos y descartarlos --- */
    case 'carga':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') responderJson(['ok' => false], 405);
        if (!boletoValido($boleto)) responderJson(['ok' => false, 'mensaje' => 'Boleto inválido o vencido.'], 403);
        $largo = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($largo <= 0 || $largo > 2 * MB) responderJson(['ok' => false, 'mensaje' => 'Envío demasiado grande.'], 413);
        if (reservarBytes($boleto, $largo, 'carga', $fase) < $largo) responderJson(['ok' => false, 'mensaje' => 'Tope de MB de la fase alcanzado.'], 429);
        $entrada = fopen('php://input', 'rb');
        while (!feof($entrada)) fread($entrada, 65536);   // se lee y se descarta: no se guarda nada
        fclose($entrada);
        responderJson(['ok' => true]);

    /* --- 4.5 Finalizar: cerrar el boleto y anotar el uso --- */
    case 'finalizar':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') responderJson(['ok' => false], 405);
        $f = archivoBoleto($boleto);
        if (!$f || !file_exists($f)) responderJson(['ok' => false], 404);
        $r = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $b = modificarJson($f, function (array $b) {
            $yaCerrado = $b['cerrado'];
            $b['cerrado'] = true;
            return [$b, $b + ['ya_cerrado' => $yaCerrado]];
        });
        $mbD = round($b['bytes_descarga'] / MB, 1);
        $mbC = round($b['bytes_carga'] / MB, 1);
        if (!$b['ya_cerrado']) {
            $num = fn($v) => is_numeric($v) ? round((float)$v, 1) : '';
            anotarUso([date('Y-m-d'), date('H:i:s'), $b['visitante'], 'completa', $b['modo'],
                $mbD, $mbC, $num($r['ping'] ?? ''), $num($r['descarga'] ?? ''), $num($r['carga'] ?? '')]);
        }
        responderJson(['ok' => true, 'mb_descarga' => $mbD, 'mb_carga' => $mbC, 'hoy' => usoDeHoy()]);

    case '':
        break;   // sigue abajo: mostrar la página

    default:
        responderJson(['ok' => false], 404);
}

/* ---------- 5. DATOS PARA LA PÁGINA ---------- */
$paginaDatos = [
    'habilitado' => (bool)config()['habilitado'],
    'hoy'        => usoDeHoy(),
    'respaldo'   => carpetaDatos()[1],
    'conf'       => [
        'fases' => FASES, 'pings' => PINGS, 'muestraMs' => MUESTRA_MS,
        'tamDescarga' => TAM_DESCARGA, 'tamCarga' => TAM_CARGA,
        'mbMax' => MB_MAX_BOLETO, 'espera' => ESPERA_ENTRE_PRUEBAS,
        'porHora' => PRUEBAS_POR_HORA, 'simultaneas' => SIMULTANEAS_MAX,
    ],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Speed Test ligero · RBT Digital Space</title>
<style>
/* ---------- Estilos ---------- */
:root{
  --fondo:#f3f5f9; --tarjeta:#fff; --borde:#e2e6ee; --texto:#1f2937; --suave:#6b7280;
  --acento:#2563eb; --acento-suave:#e8efff;
  --valida:#16a34a; --arranque:#9ca3af; --atipica:#f59e0b; --compresion:#7c3aed; --cache:#dc2626;
}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--fondo);color:var(--texto);line-height:1.5}
.cabecera{display:flex;align-items:center;gap:14px;padding:10px 18px;background:#fff;border-bottom:1px solid var(--borde)}
.cabecera a{color:var(--acento);text-decoration:none;font-weight:600;font-size:14px}
.cabecera h1{font-size:16px}
main{max-width:1000px;margin:0 auto;padding:18px 14px 40px}
.tarjeta{background:var(--tarjeta);border:1px solid var(--borde);border-radius:16px;padding:20px;margin-bottom:16px}
h2{font-size:17px;margin-bottom:10px}
h3{font-size:15px;margin:14px 0 8px}
p.suave,.suave{color:var(--suave);font-size:13px}
.oculto{display:none!important}

/* Panel principal */
.principal{text-align:center}
.fase-vivo{font-size:14px;color:var(--suave);min-height:21px}
.numero{font-size:64px;font-weight:800;letter-spacing:-2px;line-height:1.1;margin:6px 0 0}
.unidad{font-size:16px;color:var(--suave);margin-bottom:12px}
.progreso{height:8px;background:#eef1f6;border-radius:99px;overflow:hidden;margin:10px auto 16px;max-width:520px}
.progreso div{height:100%;width:0;background:var(--acento);transition:width .2s}
.btn{border:none;border-radius:12px;padding:13px 28px;font:inherit;font-weight:700;font-size:16px;background:var(--acento);color:#fff;cursor:pointer}
.btn:disabled{opacity:.45;cursor:default}
.mensaje{margin-top:12px;font-size:14px;color:#b91c1c;min-height:20px}
.mini{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:18px}
.mini div{background:#f8fafc;border:1px solid var(--borde);border-radius:12px;padding:10px}
.mini b{display:block;font-size:22px}
.mini span{font-size:12px;color:var(--suave)}

details.lab{margin-top:16px;text-align:left;background:#faf8ff;border:1px dashed #c4b5fd;border-radius:12px;padding:10px 14px}
details.lab summary{cursor:pointer;font-weight:600;font-size:14px;color:#5b21b6}
details.lab label{display:flex;gap:8px;align-items:flex-start;margin-top:10px;font-size:14px;cursor:pointer}
details.lab label small{display:block;color:var(--suave)}

/* Resultados */
.resumen{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px}
.resumen div{border:1px solid var(--borde);border-radius:12px;padding:12px}
.resumen b{font-size:26px;display:block}
.resumen span{font-size:12px;color:var(--suave)}
ul.conclusiones{padding-left:20px;font-size:14px}
ul.conclusiones li{margin:6px 0}
.nota{background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:12px;font-size:13px;margin-top:12px}

canvas#grafico{width:100%;height:280px;display:block}
.leyenda{display:flex;flex-wrap:wrap;gap:12px;font-size:12px;margin-top:8px}
.leyenda i{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:4px;vertical-align:middle}

.tabla-scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{padding:6px 8px;border-bottom:1px solid var(--borde);text-align:right;white-space:nowrap}
th:first-child,td:first-child{text-align:left}
th{background:#f8fafc;font-weight:600}
.estado{display:inline-block;padding:1px 8px;border-radius:99px;font-size:12px;color:#fff}
.e-valida{background:var(--valida)} .e-arranque{background:var(--arranque)} .e-atipica{background:var(--atipica)}
.e-compresion{background:var(--compresion)} .e-cache{background:var(--cache)}
details.mediciones summary{cursor:pointer;font-weight:600;margin-bottom:8px}
.mediciones-tabla{max-height:420px;overflow:auto}

.fast{display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:14px}
.fast input{width:110px;padding:8px;border:1px solid var(--borde);border-radius:8px;font:inherit}
.fast button{padding:8px 14px;border:1px solid var(--acento);background:var(--acento-suave);color:var(--acento);border-radius:8px;font:inherit;font-weight:600;cursor:pointer}
ol.detras{padding-left:20px;font-size:14px}
ol.detras li{margin:8px 0}
footer{text-align:center;font-size:12px;color:var(--suave);padding:10px}
@media (max-width:600px){ .numero{font-size:48px} .mini b{font-size:18px} }
</style>
</head>
<body>
<header class="cabecera">
  <a href="../">← Volver al portafolio</a>
  <h1>Speed Test · versión ligera</h1>
</header>

<main>
  <!-- PANEL PRINCIPAL -->
  <section class="tarjeta principal">
    <div class="fase-vivo" id="faseVivo">Mide la velocidad entre tu equipo y este servidor</div>
    <div class="numero" id="numero">—</div>
    <div class="unidad" id="unidad">Mbps</div>
    <div class="progreso"><div id="barra"></div></div>
    <button class="btn" id="btnIniciar">Iniciar prueba</button>
    <div class="mensaje" id="mensaje"></div>
    <div class="mini">
      <div><b id="miniPing">—</b><span>Ping (ms)</span></div>
      <div><b id="miniDesc">—</b><span>Descarga (Mbps)</span></div>
      <div><b id="miniCarga">—</b><span>Carga (Mbps)</span></div>
    </div>

    <details class="lab">
      <summary>Modo laboratorio: arruinar la prueba a propósito</summary>
      <p class="suave" style="margin-top:6px">Sirve para ver que los filtros funcionan. Los resultados saldrán inflados y la app debe detectarlos y descartarlos.</p>
      <label><input type="checkbox" id="labComp">
        <span>Permitir compresión<small>El servidor envía datos repetidos ("AAAA…") comprimidos: viaja muy poco, pero llega mucho.</small></span></label>
      <label><input type="checkbox" id="labCache">
        <span>Permitir caché<small>Se pide siempre la misma dirección: desde la segunda vez, el navegador la saca de su memoria.</small></span></label>
    </details>
  </section>

  <!-- RESULTADOS (aparecen al terminar) -->
  <section id="resultados" class="oculto">
    <div class="tarjeta">
      <h2>Resultado</h2>
      <div class="resumen" id="resumen"></div>
      <h3>Conclusiones</h3>
      <ul class="conclusiones" id="conclusiones"></ul>
      <div class="nota">Esta es una prueba ligera de unas 30 mediciones por fase, pensada para mostrar el proceso más que un valor exacto. Mide la velocidad hasta este hosting, no "tu internet" en general. Servicios como Speedtest o Fast.com pueden hacer pruebas más largas porque reparten la carga entre miles de servidores en todo el mundo.</div>
    </div>

    <div class="tarjeta">
      <h2>Cada medición en el tiempo</h2>
      <p class="suave">Una medición cada <?= MUESTRA_MS ?> ms. La línea punteada es la mediana de las válidas. Los valores fuera de escala se marcan con ▲ arriba.</p>
      <canvas id="grafico"></canvas>
      <div class="leyenda">
        <span><i style="background:var(--valida)"></i>Válida</span>
        <span><i style="background:var(--arranque)"></i>Descartada: arranque</span>
        <span><i style="background:var(--atipica)"></i>Atípica (fuera del rango IQR)</span>
        <span><i style="background:var(--compresion)"></i>Compresión detectada</span>
        <span><i style="background:var(--cache)"></i>Vino de la caché</span>
      </div>
    </div>

    <div class="tarjeta">
      <h2>Estadística por fase</h2>
      <p class="suave">Calculada solo con las mediciones válidas. El resultado oficial es la mediana: los valores extremos no la mueven.</p>
      <div class="tabla-scroll"><table id="tablaEstadistica"></table></div>
    </div>

    <div class="tarjeta">
      <details class="mediciones">
        <summary id="resumenMediciones">Ver todas las mediciones</summary>
        <div class="mediciones-tabla tabla-scroll"><table id="tablaMediciones"></table></div>
      </details>
    </div>

    <div class="tarjeta">
      <h2>Compara con Fast.com</h2>
      <p class="suave" style="margin-bottom:8px">Abre <a href="https://fast.com" target="_blank" rel="noopener">fast.com</a>, haz la prueba y escribe aquí su resultado de descarga.</p>
      <div class="fast">
        <input type="number" id="fastValor" min="0" step="0.1" placeholder="Mbps">
        <button id="btnComparar">Comparar</button>
        <span id="fastResultado"></span>
      </div>
    </div>
  </section>

  <!-- QUÉ HAY DETRÁS -->
  <section class="tarjeta">
    <h2>¿Qué hay detrás de una prueba de velocidad?</h2>
    <ol class="detras">
      <li><b>Ping:</b> se pide una respuesta vacía <?= PINGS ?> veces y se mide cuánto tarda en volver. El primero se descarta porque incluye abrir la conexión.</li>
      <li><b>Por tiempo, no por tamaño:</b> cada fase dura unos segundos y se mide cada <?= MUESTRA_MS ?> ms cuántos bytes llegaron.</li>
      <li><b>Descartar el arranque:</b> la conexión tarda en llegar a su máxima velocidad, así que los primeros segundos no cuentan.</li>
      <li><b>Varias conexiones:</b> una sola conexión casi nunca llena la línea. Por eso se compara 1 contra 4. Con HTTP/2 las 4 viajan por una misma conexión, pero en paralelo.</li>
      <li><b>Sin compresión ni caché:</b> los datos son aleatorios (no se pueden comprimir) y cada petición lleva un código único (no se puede reutilizar). Si algo falla, el navegador lo delata: compara los bytes que viajaron por la red con los que llegaron.</li>
      <li><b>Mediana y valores atípicos:</b> un corte del WiFi puede hundir una medición; la mediana no se deja arrastrar por esos extremos.</li>
    </ol>
  </section>

  <footer id="pie"></footer>
</main>

<script>
/* =========================================================================
   JAVASCRIPT · cómo está organizado
   1. Datos del servidor y utilidades
   2. Fase de ping
   3. Fase de descarga (fetch + lector de flujo + Resource Timing)
   4. Fase de carga (XMLHttpRequest + progreso de subida)
   5. Clasificar mediciones (arranque, caché, compresión, atípica, válida)
   6. Estadística
   7. Orquestar la prueba completa
   8. Mostrar resultados: resumen, conclusiones, gráfico y tablas
   ========================================================================= */

/* ---------- 1. DATOS DEL SERVIDOR Y UTILIDADES ---------- */
const PAGINA = <?= json_encode($paginaDatos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
const CONF = PAGINA.conf;
const $ = id => document.getElementById(id);
const esperar = ms => new Promise(r => setTimeout(r, ms));
const azar = () => Math.random().toString(36).slice(2) + Date.now().toString(36);
const fmt = (n, d = 1) => (n == null || isNaN(n)) ? '—' : Number(n).toFixed(d);
const mbps = (bytes, seg) => seg > 0 ? (bytes * 8) / seg / 1e6 : 0;


/* ---------- 2. FASE DE PING ---------- */
async function fasePing(boleto){
  const filas = [];
  for (let i = 0; i < CONF.pings; i++) {
    const t = performance.now();
    const r = await fetch(`?accion=ping&b=${boleto}&r=${azar()}`, { cache: 'no-store' });
    const ms = performance.now() - t;
    if (!r.ok) throw new Error('El servidor rechazó el ping');
    filas.push({ fase: 'ping', i, valor: ms, estado: i === 0 ? 'arranque' : null });
    $('faseVivo').textContent = `Ping ${i + 1} de ${CONF.pings}`;
    $('numero').textContent = fmt(ms, 0);
    $('unidad').textContent = 'ms';
    await esperar(60);
  }
  return filas;
}

/* ---------- 3. FASE DE DESCARGA ---------- */
/* Varias "conexiones" piden bloques de datos en bucle. Un reloj toma una medición
   cada 200 ms: cuántos bytes llegaron en ese intervalo y de qué petición vinieron. */
async function faseDescarga(fase, boleto, lab, alAvanzar){
  const muestras = [], peticiones = [];
  const controles = new Set();
  let parar = false, bytes = 0, porPeticion = new Map();
  let avisarFin;
  const fin = new Promise(r => avisarFin = r);   // se cumple si el servidor dice "tope"
  const t0 = performance.now();
  let tAnterior = t0;

  performance.clearResourceTimings();
  if (performance.setResourceTimingBufferSize) performance.setResourceTimingBufferSize(2000);

  const reloj = setInterval(() => {
    const ahora = performance.now();
    muestras.push({ fase: fase.id, t: (ahora - t0) / 1000, seg: (ahora - tAnterior) / 1000,
                    bytes, porPeticion, conexiones: fase.conexiones });
    bytes = 0; porPeticion = new Map(); tAnterior = ahora;
    alAvanzar(muestras[muestras.length - 1], (ahora - t0) / 1000);
  }, CONF.muestraMs);

  async function conexion(){
    while (!parar) {
      // Normal: código único (r=...) para que el navegador NO use su caché.
      // Laboratorio caché: sin código único, la dirección es siempre la misma.
      let url = `?accion=descarga&b=${boleto}&f=${fase.id}&tam=${CONF.tamDescarga}`;
      if (lab.comp) url += '&comp=1';
      if (!lab.cache) url += `&r=${azar()}`;
      const p = { id: peticiones.length, url: new URL(url, location.href).href,
                  recibidos: 0, codificacion: null, completa: false };
      peticiones.push(p);
      const ctrl = new AbortController();
      controles.add(ctrl);
      try {
        const r = await fetch(url, { cache: lab.cache ? 'default' : 'no-store', signal: ctrl.signal });
        if (r.status === 429) { fase.tope = (performance.now() - t0) / 1000; parar = true; avisarFin(); break; }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        p.codificacion = r.headers.get('content-encoding');
        const lector = r.body.getReader();
        for (;;) {
          const { done, value } = await lector.read();
          if (done) break;
          p.recibidos += value.length;
          bytes += value.length;
          porPeticion.set(p.id, (porPeticion.get(p.id) || 0) + value.length);
        }
        p.completa = true;
      } catch (e) {
        if (e.name !== 'AbortError') await esperar(150);
      } finally {
        controles.delete(ctrl);
      }
    }
  }

  const tareas = Array.from({ length: fase.conexiones }, conexion);
  await Promise.race([esperar(fase.duracion * 1000), fin]);
  parar = true;
  clearInterval(reloj);
  // Última medición parcial (útil si la fase terminó antes por el tope)
  const tFin = performance.now();
  if (fase.tope && bytes > 0 && tFin - tAnterior > 50) {
    muestras.push({ fase: fase.id, t: (tFin - t0) / 1000, seg: (tFin - tAnterior) / 1000,
                    bytes, porPeticion, conexiones: fase.conexiones });
  }
  controles.forEach(c => c.abort());
  await Promise.allSettled(tareas);

  /* Resource Timing: el navegador anota, por cada petición terminada,
     transferSize (bytes que viajaron por la red) y decodedBodySize (bytes que llegaron).
     - transferSize = 0 con datos → vino de la caché
     - encodedBodySize mucho menor que decodedBodySize → vino comprimido */
  const porNombre = {};
  performance.getEntriesByType('resource').forEach(e => (porNombre[e.name] ||= []).push(e));
  const usadas = {};
  let razonesComp = [];
  peticiones.forEach(p => {
    p.razon = 1;   // bytes por la red / bytes recibidos
    if (p.completa) {
      const lista = porNombre[p.url] || [];
      const k = usadas[p.url] = (usadas[p.url] || 0);
      const e = lista[k];
      usadas[p.url] = k + 1;
      if (e && e.decodedBodySize > 0) {
        if (e.transferSize === 0) { p.cache = true; p.razon = 0; }
        else if (e.encodedBodySize > 0 && e.encodedBodySize < e.decodedBodySize * 0.9) {
          p.comp = true; p.razon = e.encodedBodySize / e.decodedBodySize; razonesComp.push(p.razon);
        }
      }
    } else if (p.codificacion && p.codificacion !== 'identity') {
      p.comp = true; p.razon = null;   // se cortó antes de terminar: se estima abajo
    }
  });
  const razonComp = razonesComp.length ? razonesComp.reduce((a, b) => a + b) / razonesComp.length : 0.01;

  // Cada medición hereda las marcas de las peticiones que aportaron sus bytes
  muestras.forEach(m => {
    let red = 0, enCache = 0, enComp = 0;
    m.porPeticion.forEach((b, id) => {
      const p = peticiones[id];
      red += b * (p.razon ?? razonComp);
      if (p.cache) enCache += b;
      if (p.comp) enComp += b;
    });
    m.bytesRed = red;
    m.parteCache = m.bytes ? enCache / m.bytes : 0;
    m.parteComp = m.bytes ? enComp / m.bytes : 0;
    m.valor = mbps(m.bytes, m.seg);
    delete m.porPeticion;
  });
  return { muestras, peticiones };
}

/* ---------- 4. FASE DE CARGA ---------- */
/* fetch no informa el avance de una subida; XMLHttpRequest sí (upload.onprogress). */
function datosAleatorios(tam){
  const datos = new Uint8Array(tam);
  for (let i = 0; i < tam; i += 65536) crypto.getRandomValues(datos.subarray(i, Math.min(i + 65536, tam)));
  return new Blob([datos], { type: 'application/octet-stream' });
}
let bloqueCarga = null;

async function faseCarga(fase, boleto, alAvanzar){
  bloqueCarga ||= datosAleatorios(CONF.tamCarga);
  const muestras = [], xhrs = new Set();
  let parar = false, bytes = 0;
  let avisarFin;
  const fin = new Promise(r => avisarFin = r);
  const t0 = performance.now();
  let tAnterior = t0;

  const reloj = setInterval(() => {
    const ahora = performance.now();
    const seg = (ahora - tAnterior) / 1000;
    muestras.push({ fase: fase.id, t: (ahora - t0) / 1000, seg, bytes, bytesRed: bytes,
                    parteCache: 0, parteComp: 0, conexiones: fase.conexiones, valor: mbps(bytes, seg) });
    bytes = 0; tAnterior = ahora;
    alAvanzar(muestras[muestras.length - 1], (ahora - t0) / 1000);
  }, CONF.muestraMs);

  async function conexion(){
    while (!parar) {
      await new Promise(listo => {
        const x = new XMLHttpRequest();
        xhrs.add(x);
        let previo = 0;
        x.upload.onprogress = e => { bytes += e.loaded - previo; previo = e.loaded; };
        x.onload = () => {
          if (x.status === 429) { fase.tope ??= (performance.now() - t0) / 1000; parar = true; avisarFin(); }
          listo();
        };
        x.onerror = x.onabort = () => listo();
        x.onloadend = () => xhrs.delete(x);
        x.open('POST', `?accion=carga&b=${boleto}&f=${fase.id}&r=${azar()}`);
        x.setRequestHeader('Content-Type', 'application/octet-stream');
        x.send(bloqueCarga);
      });
    }
  }

  const tareas = Array.from({ length: fase.conexiones }, conexion);
  await Promise.race([esperar(fase.duracion * 1000), fin]);
  parar = true;
  clearInterval(reloj);
  const tFin = performance.now(), segFin = (tFin - tAnterior) / 1000;
  if (fase.tope && bytes > 0 && segFin > 0.05) {
    muestras.push({ fase: fase.id, t: (tFin - t0) / 1000, seg: segFin, bytes, bytesRed: bytes,
                    parteCache: 0, parteComp: 0, conexiones: fase.conexiones, valor: mbps(bytes, segFin) });
  }
  xhrs.forEach(x => x.abort());
  await Promise.allSettled(tareas);
  return { muestras };
}

/* ---------- 5. CLASIFICAR MEDICIONES ---------- */
/* Orden de las reglas: arranque → caché → compresión → atípica (IQR) → válida */
function clasificar(muestras, descarte){
  /* Si la fase terminó antes por el tope de MB (conexión muy rápida), quedarían muy pocas
     mediciones después del arranque: en ese caso se descarta solo el primer 25 %. */
  if (muestras.filter(m => m.t > descarte).length < 5) {
    descarte = muestras.length ? muestras[Math.ceil(muestras.length * 0.25) - 1].t : 0;
  }
  muestras.forEach(m => {
    if (m.t <= descarte) m.estado = 'arranque';
    else if (m.parteCache > 0.5) m.estado = 'cache';
    else if (m.parteComp > 0.5) m.estado = 'compresion';
    else m.estado = null;
  });
  marcarAtipicas(muestras.filter(m => !m.estado));
}
function marcarAtipicas(lista){
  // Rango intercuartílico: fuera de [Q1 − 1.5·IQR , Q3 + 1.5·IQR] es atípico
  const v = lista.map(m => m.valor).sort((a, b) => a - b);
  const q1 = percentil(v, 25), q3 = percentil(v, 75), iqr = q3 - q1, med = percentil(v, 50);
  lista.forEach(m => {
    const fueraIQR = m.valor < q1 - 1.5 * iqr || m.valor > q3 + 1.5 * iqr;
    // Regla práctica: si los datos casi no varían, el IQR es diminuto; solo cuenta si además se aleja >10 % de la mediana
    const lejos = Math.abs(m.valor - med) > 0.1 * med;
    m.estado = (v.length >= 8 && fueraIQR && lejos) ? 'atipica' : 'valida';
  });
}

/* ---------- 6. ESTADÍSTICA ---------- */
function percentil(ordenados, p){
  if (!ordenados.length) return NaN;
  const pos = (ordenados.length - 1) * p / 100, base = Math.floor(pos), resto = pos - base;
  return ordenados[base + 1] !== undefined ? ordenados[base] + resto * (ordenados[base + 1] - ordenados[base]) : ordenados[base];
}
function estadistica(valores){
  const v = [...valores].sort((a, b) => a - b), n = v.length;
  if (!n) return { n: 0 };
  const media = v.reduce((a, b) => a + b) / n;
  const desv = n > 1 ? Math.sqrt(v.reduce((a, x) => a + (x - media) ** 2, 0) / (n - 1)) : 0;
  return { n, media, mediana: percentil(v, 50), min: v[0], max: v[n - 1], desv,
           cv: media ? desv / media * 100 : 0, p10: percentil(v, 10), p90: percentil(v, 90) };
}
function jitter(valores){
  // Variación promedio entre pings consecutivos
  if (valores.length < 2) return NaN;
  let s = 0;
  for (let i = 1; i < valores.length; i++) s += Math.abs(valores[i] - valores[i - 1]);
  return s / (valores.length - 1);
}

/* ---------- 7. ORQUESTAR LA PRUEBA COMPLETA ---------- */
const DURACION_TOTAL = 1.5 + CONF.fases.reduce((a, f) => a + f.duracion, 0);

async function iniciar(){
  const lab = { comp: $('labComp').checked, cache: $('labCache').checked };
  $('btnIniciar').disabled = true;
  $('mensaje').textContent = '';
  $('resultados').classList.add('oculto');

  // 1) Pedir boleto (aquí el servidor aplica los límites)
  let boleto;
  try {
    const r = await fetch('?accion=iniciar', { method: 'POST', body: JSON.stringify(lab), cache: 'no-store' });
    const d = await r.json();
    if (!d.ok) throw new Error(d.mensaje || 'No se pudo iniciar la prueba.');
    boleto = d.boleto;
  } catch (e) {
    $('mensaje').textContent = e.message;
    $('btnIniciar').disabled = false;
    return;
  }

  const res = { lab, pings: [], fases: [] };
  let acumulado = 0;
  const avance = seg => $('barra').style.width = Math.min(100, (acumulado + seg) / DURACION_TOTAL * 100) + '%';

  try {
    // 2) Ping
    res.pings = await fasePing(boleto);
    marcarAtipicas(res.pings.filter(p => !p.estado));
    acumulado = 1.5; avance(0);

    // 3) Fases de descarga y carga
    for (const fase of CONF.fases) {
      $('faseVivo').textContent = fase.nombre;
      $('unidad').textContent = 'Mbps';
      const alAvanzar = (m, seg) => {
        $('numero').textContent = fmt(m.valor);
        $('faseVivo').textContent = `${fase.nombre} · ${fmt(seg)} s de ${fase.duracion} s` + (seg <= fase.descarte ? ' · arrancando' : '');
        avance(seg);
      };
      const r = fase.tipo === 'descarga'
        ? await faseDescarga(fase, boleto, lab, alAvanzar)
        : await faseCarga(fase, boleto, alAvanzar);
      clasificar(r.muestras, fase.descarte);
      res.fases.push({ ...fase, tope: fase.tope, muestras: r.muestras });
      delete fase.tope;
      acumulado += fase.duracion;
      const st = estadistica(r.muestras.filter(m => m.estado === 'valida').map(m => m.valor));
      if (fase.id === 'descarga') $('miniDesc').textContent = fmt(st.mediana);
      if (fase.id === 'carga') $('miniCarga').textContent = fmt(st.mediana);
    }
  } catch (e) {
    $('mensaje').textContent = 'La prueba se interrumpió: ' + e.message;
  }

  // 4) Finalizar: el servidor cierra el boleto, anota el uso y devuelve el consumo real
  const pingVal = estadistica(res.pings.filter(p => p.estado === 'valida').map(p => p.valor));
  const med = id => { const f = res.fases.find(x => x.id === id);
    return f ? estadistica(f.muestras.filter(m => m.estado === 'valida').map(m => m.valor)).mediana : null; };
  $('miniPing').textContent = fmt(pingVal.mediana, 0);
  try {
    const r = await fetch(`?accion=finalizar&b=${boleto}`, { method: 'POST', cache: 'no-store',
      body: JSON.stringify({ ping: pingVal.mediana, descarga: med('descarga'), carga: med('carga') }) });
    res.consumo = await r.json();
  } catch (e) { res.consumo = null; }

  $('faseVivo').textContent = 'Prueba terminada';
  $('numero').textContent = fmt(med('descarga'));
  $('unidad').textContent = 'Mbps de descarga (mediana)';
  $('barra').style.width = '100%';
  mostrarResultados(res);
  // Cuenta regresiva: el servidor tampoco aceptaría otra prueba antes de tiempo
  let falta = CONF.espera;
  const cuenta = setInterval(() => {
    falta--;
    $('mensaje').textContent = falta > 0 ? `Podrás repetir la prueba en ${falta} s` : '';
    if (falta <= 0) { clearInterval(cuenta); $('btnIniciar').disabled = false; }
  }, 1000);
  $('btnIniciar').textContent = 'Repetir prueba';
}

/* ---------- 8. MOSTRAR RESULTADOS ---------- */
const NOMBRE_ESTADO = { valida: 'Válida', arranque: 'Arranque', atipica: 'Atípica', compresion: 'Compresión', cache: 'Caché' };

function mostrarResultados(res){
  $('resultados').classList.remove('oculto');
  const fase = id => res.fases.find(f => f.id === id);
  const validas = f => f ? f.muestras.filter(m => m.estado === 'valida').map(m => m.valor) : [];
  const stPing = estadistica(res.pings.filter(p => p.estado === 'valida').map(p => p.valor));
  const st1 = estadistica(validas(fase('descarga1')));
  const st4 = estadistica(validas(fase('descarga')));
  const stC = estadistica(validas(fase('carga')));
  const c = res.consumo;

  // Resumen
  $('resumen').innerHTML = `
    <div><b>${fmt(st4.mediana)}</b><span>Descarga (Mbps) · rango ${fmt(st4.p10)}–${fmt(st4.p90)}</span></div>
    <div><b>${fmt(stC.mediana)}</b><span>Carga (Mbps) · rango ${fmt(stC.p10)}–${fmt(stC.p90)}</span></div>
    <div><b>${fmt(stPing.mediana, 0)}</b><span>Ping (ms) · jitter ${fmt(jitter(res.pings.slice(1).map(p => p.valor)), 1)} ms</span></div>
    <div><b>${c && c.ok ? fmt(c.mb_descarga + c.mb_carga) : '—'}</b><span>MB que movió esta prueba${c && c.ok ? ` (descarga ${fmt(c.mb_descarga)} · carga ${fmt(c.mb_carga)})` : ''}</span></div>`;

  // Conclusiones automáticas
  const li = [];
  if (st4.n) li.push(`<b>Descarga:</b> ${fmt(st4.mediana)} Mbps, mediana de ${st4.n} mediciones válidas. El 80 % central estuvo entre ${fmt(st4.p10)} y ${fmt(st4.p90)} Mbps.`);
  else li.push('<b>Descarga:</b> no quedó ninguna medición válida; los filtros las descartaron todas. Por eso no se informa un resultado: es mejor no dar un número que dar uno falso.');
  if (st1.n && st4.n) {
    const dif = (st4.mediana / st1.mediana - 1) * 100;
    li.push(`<b>1 conexión contra 4:</b> ${fmt(st1.mediana)} contra ${fmt(st4.mediana)} Mbps. ${dif > 5 ? `Usar 4 conexiones aumentó la medición en ${fmt(dif, 0)} %: una sola no llenaba la línea.` : 'Casi no hubo diferencia: con una sola conexión ya se llenaba la línea.'}`);
  }
  res.fases.forEach(f => {
    const n = e => f.muestras.filter(m => m.estado === e).length;
    const todas = f.muestras.map(m => m.valor);
    const ingenuo = todas.length ? todas.reduce((a, b) => a + b) / todas.length : 0;
    const desc = [];
    if (n('arranque')) desc.push(`${n('arranque')} por arranque`);
    if (n('cache')) desc.push(`${n('cache')} por caché`);
    if (n('compresion')) desc.push(`${n('compresion')} por compresión`);
    if (n('atipica')) desc.push(`${n('atipica')} atípicas`);
    if (desc.length) li.push(`<b>${f.nombre}:</b> de ${f.muestras.length} mediciones se descartaron ${desc.join(', ')}. Sin filtrar, el promedio habría sido ${fmt(ingenuo)} Mbps.`);
    if (n('compresion')) {
      const red = f.muestras.filter(m => m.estado === 'compresion').reduce((a, m) => a + m.bytesRed, 0);
      const lleg = f.muestras.filter(m => m.estado === 'compresion').reduce((a, m) => a + m.bytes, 0);
      li.push(`<b>Compresión detectada:</b> por la red viajaron ${fmt(red / 1024, 0)} KB, pero llegaron ${fmt(lleg / 1048576)} MB. Esas velocidades son falsas.`);
    }
    if (n('cache')) li.push(`<b>Caché detectada:</b> ${n('cache')} mediciones no tocaron la red; el navegador las sacó de su memoria.`);
  });
  const st = estadistica(validas(fase('descarga')));
  if (st.n && Math.abs(st.media - st.mediana) / st.mediana > 0.05) {
    li.push(`<b>¿Por qué la mediana?</b> El promedio (${fmt(st.media)}) y la mediana (${fmt(st.mediana)}) difieren más de 5 %: hay valores que jalan el promedio.`);
  }
  res.fases.filter(f => f.tope).forEach(f => li.push(`<b>${f.nombre}:</b> tu conexión es rápida y llegó al tope de ${f.mb} MB de la fase en ${fmt(f.tope)} s, así que terminó antes para no gastar más ancho de banda del servidor.`));
  if (!res.lab.comp && !res.lab.cache) li.push('No se detectó compresión ni caché: el servidor está entregando los datos limpios.');
  $('conclusiones').innerHTML = li.map(x => `<li>${x}</li>`).join('');

  // Tabla estadística
  const filaSt = (nombre, s, d = 1, u = 'Mbps') => `<tr><td>${nombre}</td><td>${s.n}</td><td><b>${fmt(s.mediana, d)}</b></td><td>${fmt(s.media, d)}</td><td>${fmt(s.min, d)}</td><td>${fmt(s.max, d)}</td><td>${fmt(s.desv, d)}</td><td>${fmt(s.cv, 0)} %</td><td>${fmt(s.p10, d)} – ${fmt(s.p90, d)}</td><td>${u}</td></tr>`;
  $('tablaEstadistica').innerHTML = `<tr><th>Fase</th><th>Válidas</th><th>Mediana</th><th>Promedio</th><th>Mín.</th><th>Máx.</th><th>Desv. est.</th><th>CV</th><th>P10 – P90</th><th>Unidad</th></tr>`
    + filaSt('Ping', stPing, 0, 'ms')
    + res.fases.map(f => filaSt(f.nombre, estadistica(validas(f)))).join('');

  // Tabla de todas las mediciones
  let num = 0;
  const filas = res.pings.map(p => `<tr><td>${++num}</td><td>Ping</td><td>—</td><td>1</td><td>—</td><td>—</td><td>${fmt(p.valor, 0)} ms</td><td><span class="estado e-${p.estado}">${NOMBRE_ESTADO[p.estado]}</span></td></tr>`);
  res.fases.forEach(f => f.muestras.forEach(m => filas.push(
    `<tr><td>${++num}</td><td>${f.nombre}</td><td>${fmt(m.t)}</td><td>${m.conexiones}</td><td>${fmt(m.bytes / 1024, 0)}</td><td>${fmt(m.bytesRed / 1024, 0)}</td><td>${fmt(m.valor)} Mbps</td><td><span class="estado e-${m.estado}">${NOMBRE_ESTADO[m.estado]}</span></td></tr>`)));
  $('tablaMediciones').innerHTML = `<tr><th>#</th><th>Fase</th><th>Seg.</th><th>Conex.</th><th>Llegaron (KB)</th><th>Por la red (KB)</th><th>Valor</th><th>Estado</th></tr>` + filas.join('');
  $('resumenMediciones').textContent = `Ver las ${num} mediciones una por una`;

  dibujarGrafico(res);
  window.ultimoResultado = { descarga: st4.mediana };
  if (c && c.ok) pie(c.hoy);
}

/* Gráfico hecho a mano con canvas: las tres fases una tras otra */
function dibujarGrafico(res){
  const cv = $('grafico'), d = window.devicePixelRatio || 1;
  const W = cv.clientWidth, H = cv.clientHeight;
  cv.width = W * d; cv.height = H * d;
  const g = cv.getContext('2d');
  g.setTransform(d, 0, 0, d, 0, 0);
  g.clearRect(0, 0, W, H);
  const m = { izq: 44, der: 10, arr: 24, aba: 22 };
  const todas = res.fases.flatMap(f => f.muestras);
  if (!todas.length) return;
  const validas = todas.filter(x => x.estado === 'valida').map(x => x.valor);
  // Escala: hasta 1.6 veces el máximo válido; lo que se pase se dibuja como ▲ arriba
  const yMax = Math.max(1, (validas.length ? Math.max(...validas) : Math.max(...todas.map(x => x.valor))) * 1.6);
  const x = i => m.izq + i / Math.max(1, todas.length - 1) * (W - m.izq - m.der);
  const y = v => H - m.aba - Math.min(v, yMax) / yMax * (H - m.arr - m.aba);
  const css = n => getComputedStyle(document.documentElement).getPropertyValue('--' + n).trim();

  // Ejes y guías
  g.font = '11px system-ui'; g.fillStyle = '#6b7280'; g.strokeStyle = '#eef1f6'; g.lineWidth = 1;
  for (let k = 0; k <= 4; k++) {
    const v = yMax * k / 4, yy = y(v);
    g.beginPath(); g.moveTo(m.izq, yy); g.lineTo(W - m.der, yy); g.stroke();
    g.fillText(fmt(v, 0), 4, yy + 4);
  }
  g.fillText('Mbps', 4, 12);

  // Fases: separador, nombre y mediana
  let i0 = 0;
  res.fases.forEach(f => {
    const i1 = i0 + f.muestras.length - 1;
    if (i0 > 0) { g.strokeStyle = '#cbd5e1'; g.setLineDash([2, 3]); g.beginPath(); g.moveTo(x(i0 - 0.5), m.arr - 10); g.lineTo(x(i0 - 0.5), H - m.aba); g.stroke(); }
    g.setLineDash([]); g.fillStyle = '#374151'; g.fillText(f.nombre, x(i0) + 4, m.arr - 8);
    const st = estadistica(f.muestras.filter(z => z.estado === 'valida').map(z => z.valor));
    if (st.n) { g.strokeStyle = '#111827'; g.setLineDash([5, 4]); g.beginPath(); g.moveTo(x(i0), y(st.mediana)); g.lineTo(x(i1), y(st.mediana)); g.stroke(); g.setLineDash([]); }
    i0 = i1 + 1;
  });

  // Puntos coloreados por estado
  todas.forEach((p, i) => {
    g.fillStyle = css(p.estado);
    if (p.valor > yMax) {
      g.beginPath(); g.moveTo(x(i), m.arr - 2); g.lineTo(x(i) - 4, m.arr + 6); g.lineTo(x(i) + 4, m.arr + 6); g.fill();
    } else {
      g.beginPath(); g.arc(x(i), y(p.valor), 3.5, 0, Math.PI * 2); g.fill();
    }
  });
}

// Comparar con Fast.com
$('btnComparar').onclick = () => {
  const f = parseFloat($('fastValor').value), mio = window.ultimoResultado?.descarga;
  if (!f || !mio) { $('fastResultado').textContent = 'Primero haz la prueba y escribe el valor de Fast.com.'; return; }
  const dif = (mio / f - 1) * 100;
  $('fastResultado').innerHTML = `Este hosting midió <b>${fmt(mio)}</b> Mbps y Fast.com <b>${fmt(f)}</b> Mbps: diferencia de <b>${fmt(dif, 0)} %</b>. `
    + (dif < -10 ? 'Fast.com usa servidores dentro de tu proveedor; este hosting está en otro país, y la distancia o el servidor ponen el tope.'
       : 'Muy parecidos: aquí el tramo más lento es tu propia conexión.');
};

function pie(hoy){
  $('pie').innerHTML = `Hoy: ${hoy.pruebas} pruebas · ${fmt(hoy.mb)} MB usados del servidor<br>`
    + `Límites: ${CONF.mbMax} MB por prueba · 1 prueba cada ${CONF.espera} s · ${CONF.porHora} por hora · máx. ${CONF.simultaneas} al mismo tiempo`
    + (PAGINA.respaldo ? '<br>⚠ No se encontró private_html: los datos se guardan en la carpeta _datos.' : '');
}

// Arranque de la página
pie(PAGINA.hoy);
$('btnIniciar').onclick = iniciar;
if (!PAGINA.habilitado) {
  $('btnIniciar').disabled = true;
  $('mensaje').textContent = 'La prueba está desactivada temporalmente.';
}
</script>
</body>
</html>
