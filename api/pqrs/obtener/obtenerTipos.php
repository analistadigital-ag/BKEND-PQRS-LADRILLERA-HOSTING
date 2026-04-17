<?php
header('Content-Type: application/json');

require_once '../../cors.php';

require_once '../../../conexion.php';
// require_once '../../../auth.php';

try {
    // Consulta para obtener los tipos de PQRS
    $query = "SELECT id, nombre FROM tipo_pqrs ORDER BY id";
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    
    $tipos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'tipos' => $tipos
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al obtener tipos de PQRS: ' . $e->getMessage()
    ]);
}
?>