<?php
require_once '../cors.php';
require_once '../../conexion.php';

$input = json_decode(file_get_contents('php://input'), true);
$token = $input['token'] ?? null;

if (!$token) {
    echo json_encode([
        'success' => false,
        'message' => 'Token no recibido'
    ]);
    exit;
}

try {
    $stmt = $pdo->prepare("DELETE FROM usuarios_sesion WHERE token = ?");
    $stmt->execute([$token]);

    echo json_encode([
        'success' => true,
        'message' => 'Sesión cerrada correctamente',
        'rows_deleted' => $stmt->rowCount()
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al cerrar sesión: ' . $e->getMessage()
    ]);
}