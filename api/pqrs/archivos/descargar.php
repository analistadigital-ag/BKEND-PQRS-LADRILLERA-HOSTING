<?php
header("Access-Control-Allow-Origin: http://192.168.0.106:4200");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

$archivo = $_GET['file'] ?? '';

if (empty($archivo)) {
    http_response_code(400);
    echo json_encode(['error' => 'Nombre de archivo no proporcionado']);
    exit;
}

$archivo = urldecode($archivo);

$baseDir = dirname(__DIR__, 3); 
$ruta = $baseDir . '/uploads/' . basename($archivo);

$uploadsDir = realpath($baseDir . '/uploads');
$rutaCompleta = realpath($ruta);

if ($rutaCompleta === false || strpos($rutaCompleta, $uploadsDir) !== 0) {
    http_response_code(404);
    echo json_encode(['error' => 'Archivo no encontrado o acceso denegado']);
    exit;
}

if (file_exists($rutaCompleta) && is_file($rutaCompleta)) {
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($rutaCompleta) . '"');
    header('Content-Length: ' . filesize($rutaCompleta));
    readfile($rutaCompleta);
    exit;
} else {
    http_response_code(404);
    echo json_encode(['error' => 'Archivo no encontrado']);
}
?>