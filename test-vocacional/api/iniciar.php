<?php
/**
 * POST api/iniciar.php
 * Cuerpo (opcional): {"nombre": "Ana"}
 * Respuesta: {"pregunta": "...", "estado": {...}}
 *
 * Reinicia la sesión y devuelve la primera pregunta. No llama a la IA (costo cero).
 */
require __DIR__ . '/_bootstrap.php';
exigirMetodo('POST');

$entrada = leerEntrada();
$nombre = trim(preg_replace('/[^\p{L} \-]/u', '', (string) ($entrada['nombre'] ?? '')));
$nombre = mb_substr($nombre, 0, 30);

$_SESSION['tv'] = estadoNuevo($nombre);
$tv = &$_SESSION['tv'];

$saludo = $nombre !== '' ? "¡Hola, $nombre!" : '¡Hola!';
$pregunta = "$saludo Vamos a conversar un rato para descubrir qué caminos podrían ir contigo. No hay respuestas buenas ni malas, y mientras más me cuentes, mejor.\n\nPara empezar: imagina que tienes un sábado completamente libre y sin pendientes. ¿Qué harías desde que te levantas hasta la noche?";

// La API exige que el historial empiece con un mensaje del usuario.
$tv['historial'][] = ['role' => 'user', 'content' => 'Quiero empezar el test vocacional.' . ($nombre !== '' ? " Me llamo $nombre." : '')];
$tv['historial'][] = ['role' => 'assistant', 'content' => $pregunta];

responder(200, ['pregunta' => $pregunta, 'estado' => resumenParaCliente($tv, $CONFIG)]);
