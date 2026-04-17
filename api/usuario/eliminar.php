<?php
header('Content-Type: application/json');
require_once '../cors.php';
require_once '../../conexion.php';
require_once '../../auth.php';

$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID requerido']);
    exit;
}

try {
    // eliminar sesiones
    $pdo->prepare("DELETE FROM usuarios_sesion WHERE id_usuario = ?")
        ->execute([$data['id']]);

    // eliminar usuario
    $pdo->prepare("DELETE FROM usuario WHERE id = ?")
        ->execute([$data['id']]);

    echo json_encode(['success' => true]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
