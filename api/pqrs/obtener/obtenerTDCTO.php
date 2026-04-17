<?php
header('Content-Type: application/json');

require_once '../../cors.php';

require_once '../../../conexion.php';

// require_once '../../../auth.php';
try {
    $query = "SELECT id, nombre FROM tipo_documento ORDER BY id";
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    
    $tipos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'tiposDocumento' => $tipos
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al obtener los tipos de documento: ' . $e->getMessage()
    ]);
}
?>