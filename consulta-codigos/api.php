<?php
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

// Ajusta el nivel de dirname según la raíz exacta de tu cuenta en Hostinger
$rootHostinger = dirname(__DIR__, 3);
$configPath = $rootHostinger . '/private_html/eduardovs/consulta-codigos/config.php';

if (!file_exists($configPath)) {
    http_response_code(500);
    echo json_encode(['error' => 'No se encontró config.php en private_html: ' . $configPath]);
    exit;
}

require_once $configPath;

if (!defined('CLAUDE_API_KEY') || empty(CLAUDE_API_KEY) || strpos(CLAUDE_API_KEY, 'TU_API_KEY') !== false) {
    http_response_code(500);
    echo json_encode(['error' => 'API Key no configurada en config.php']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$codigo = trim($input['codigo'] ?? '');
$pregunta = trim($input['pregunta'] ?? '');
$modelo = trim($input['modelo'] ?? 'claude-sonnet-4-6');

$modelosPermitidos = [
    'claude-sonnet-4-6',
    'claude-haiku-4-5-20251001',
    'claude-opus-4-6'
];
if (!in_array($modelo, $modelosPermitidos, true)) {
    $modelo = 'claude-sonnet-4-6';
}

if ($codigo === '' || $pregunta === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Debes enviar el código y la pregunta.']);
    exit;
}

$promptCompleto = "Aquí tienes el siguiente código como contexto:\n\n```\n" . $codigo . "\n```\n\nCon base en este código, responde a la siguiente consulta:\n" . $pregunta;

$payload = [
    'model' => $modelo,
    'max_tokens' => 2048,
    'system' => 'Eres un desarrollador senior experto. Analiza el código proporcionado y responde a las dudas del usuario de forma clara, didáctica y precisa en español.',
    'messages' => [
        ['role' => 'user', 'content' => $promptCompleto]
    ]
];

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-api-key: ' . CLAUDE_API_KEY,
        'anthropic-version: 2023-06-01'
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_TIMEOUT => 60
]);

$rawResponse = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($curlError) {
    http_response_code(502);
    echo json_encode(['error' => 'Error de conexión cURL: ' . $curlError]);
    exit;
}

$data = json_decode($rawResponse, true);

if ($httpCode < 200 || $httpCode >= 300) {
    http_response_code($httpCode ?: 500);
    echo json_encode(['error' => $data['error']['message'] ?? 'Error de la API de Anthropic']);
    exit;
}

echo json_encode([
    'respuesta' => $data['content'][0]['text'] ?? ''
]);
