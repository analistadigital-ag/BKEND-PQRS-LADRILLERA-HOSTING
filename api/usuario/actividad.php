<?php
require_once '../../conexion.php';
require_once '../cors.php';
require_once '../../auth.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$token = $data['token'] ?? '';

if (!$token) {
    echo json_encode(["success" => false, "message" => "Token no enviado"]);
    exit;
}

$stmt = $pdo->prepare("
    UPDATE usuarios_sesion 
    SET last_activity = NOW() 
    WHERE token = ?
");
$stmt->execute([$token]);

echo json_encode(["success" => true]);
