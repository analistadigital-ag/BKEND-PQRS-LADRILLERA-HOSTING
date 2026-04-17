<?php
header('Content-Type: application/json');

require_once '../../cors.php';

require_once '../../../conexion.php';

require_once '../../../auth.php';
try {
    // Consulta para obtener los tipos de PQRS
    $query = "SELECT u.id, u.nombre, r.nombre AS rol  
        FROM usuario u
        INNER JOIN roles r ON u.id_roles = r.id
        WHERE id_roles != 1 AND id_roles != 2"
    ;
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'usuarios' => $usuarios
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al obtener tipos de PQRS: ' . $e->getMessage()
    ]);
}
?>