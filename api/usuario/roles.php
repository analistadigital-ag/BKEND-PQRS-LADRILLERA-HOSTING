<?php
header('Content-Type: application/json');
require_once '../cors.php';
require_once '../../conexion.php';
require_once '../../auth.php';

$stmt = $pdo->query("SELECT id, nombre FROM roles WHERE id NOT IN (1)");

echo json_encode([
    'success' => true,
    'roles' => $stmt->fetchAll(PDO::FETCH_ASSOC)
]);
