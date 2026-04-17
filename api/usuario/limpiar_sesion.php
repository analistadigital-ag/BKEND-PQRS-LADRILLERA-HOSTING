<?php
header('Content-Type: application/json');
require_once '../cors.php';
require_once '../../conexion.php';
require_once '../../auth.php';

$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID de usuario requerido']);
    exit;
}

try {
    $stmt = $pdo->prepare("DELETE FROM usuarios_sesion WHERE id_usuario = ?");
    $stmt->execute([$data['id']]);

    echo json_encode(['success' => true, 'message' => 'Sesión(s) eliminada(s) correctamente']);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
