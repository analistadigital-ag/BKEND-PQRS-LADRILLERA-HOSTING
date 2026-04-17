<?php

require_once 'conexion.php';

// Habilitar logging para debugging
// error_log("Auth.php - Headers recibidos: " . print_r(getallheaders(), true));
// error_log("Auth.php - SERVER: " . print_r($_SERVER, true));

$headers = getallheaders();
$authHeader = $headers['Authorization'] ?? $headers['HTTP_AUTHORIZATION'] ?? null;

if (!$authHeader && isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
}

if (!$authHeader && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
    $authHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
}

error_log("Auth.php - Auth Header: " . $authHeader);

if (!$authHeader) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Token requerido"]);
    exit;
}

if (str_starts_with($authHeader, 'Bearer ')) {
    $token = substr($authHeader, 7);
} else {
    $token = $authHeader;
}

error_log("Auth.php - Token extraído: " . $token);

if (!$token) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Token inválido"]);
    exit;
}


// ===== VALIDAR SESIÓN =====

$stmt = $pdo->prepare("SELECT * FROM usuarios_sesion WHERE token = ?");
$stmt->execute([$token]);
$sesion = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sesion) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Sesión inválida"]);
    exit;
}

// Validar expiración
if (strtotime($sesion['expires_at']) <= time()) {

    $pdo->prepare("DELETE FROM usuarios_sesion WHERE token = ?")
        ->execute([$token]);

    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Sesión expirada"]);
    exit;
}

// ===== ACTUALIZAR ACTIVIDAD =====

$pdo->prepare("
    UPDATE usuarios_sesion
    SET last_activity = NOW(),
        expires_at = DATE_ADD(NOW(), INTERVAL 120 MINUTE)
    WHERE token = ?
")->execute([$token]);

// Exponer ID de usuario para los endpoints
$GLOBALS['id_usuario'] = $sesion['id_usuario'];
