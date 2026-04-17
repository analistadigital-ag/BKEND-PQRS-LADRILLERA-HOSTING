<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'ID no válido'
    ]);
    exit;
}

try {
    // Primero, verificar si el PQRS existe
    $sqlCheck = "SELECT id FROM pqrs WHERE id = :id";
    $stmtCheck = $pdo->prepare($sqlCheck);
    $stmtCheck->bindValue(':id', $id, PDO::PARAM_INT);
    $stmtCheck->execute();
    
    if (!$stmtCheck->fetch()) {
        echo json_encode([
            'success' => false,
            'message' => 'El PQRS no existe'
        ]);
        exit;
    }
    
    // Obtener información básica del PQRS
    $sqlPqrs = "
        SELECT 
            p.id
        FROM pqrs p
        WHERE p.id = :id
    ";
    
    $stmtPqrs = $pdo->prepare($sqlPqrs);
    $stmtPqrs->bindValue(':id', $id, PDO::PARAM_INT);
    $stmtPqrs->execute();
    $pqrsInfo = $stmtPqrs->fetch(PDO::FETCH_ASSOC);
    
    // Obtener observaciones del PQRS
    $sqlObservaciones = "
        SELECT 
            o.id,
            o.observacion,
            u.nombre AS usuario,
            r.nombre AS rol,
            o.fecha_registro,
            DATE_FORMAT(o.fecha_registro, '%d/%m/%Y %H:%i') AS fecha_formateada
        FROM observaciones o
        INNER JOIN usuario u ON o.id_usuario = u.id
        INNER JOIN roles r ON u.id_roles = r.id
        WHERE o.id_pqrs = :id
        ORDER BY o.fecha_registro DESC
    ";

    $stmtObservaciones = $pdo->prepare($sqlObservaciones);
    $stmtObservaciones->bindValue(':id', $id, PDO::PARAM_INT);
    $stmtObservaciones->execute();
    $observaciones = $stmtObservaciones->fetchAll(PDO::FETCH_ASSOC);
    
    // Devolver respuesta
    echo json_encode([
        'success' => true,
        'pqrs' => $pqrsInfo,
        'observaciones' => $observaciones,
        'total_observaciones' => count($observaciones)
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al obtener información: ' . $e->getMessage()
    ]);
}