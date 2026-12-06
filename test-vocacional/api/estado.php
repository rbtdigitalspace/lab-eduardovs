<?php
/**
 * GET api/estado.php
 * Respuesta: {"estado": {...}, "conversacion": [{rol, texto}], "informe": {...}|null}
 *
 * Sirve para dibujar el radar y para recuperar el test si la persona recarga la página.
 */
require __DIR__ . '/_bootstrap.php';
exigirMetodo('GET');

if (!isset($_SESSION['tv'])) {
    responder(200, ['estado' => null, 'conversacion' => [], 'informe' => null]);
}
$tv = &estado();

$conversacion = [];
foreach (array_slice($tv['historial'], 1) as $m) {   // el primero es el mensaje técnico de inicio
    $conversacion[] = ['rol' => $m['role'] === 'assistant' ? 'ia' : 'joven', 'texto' => $m['content']];
}

responder(200, [
    'estado'       => resumenParaCliente($tv, $CONFIG),
    'conversacion' => $conversacion,
    'informe'      => $tv['informe'],
]);
