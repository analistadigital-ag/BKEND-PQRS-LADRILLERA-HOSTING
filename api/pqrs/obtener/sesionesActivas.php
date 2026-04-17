<?php
header('Content-Type: application/json');
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

try {
    // Consulta para obtener sesiones activas (activo = 1 y no expiradas)
    $query = "SELECT us.id_usuario, us.last_activity, us.created_at, us.expires_at,
                     u.nombre, u.id_roles, u.id_area
              FROM usuarios_sesion us
              JOIN usuario u ON us.id_usuario = u.id
              WHERE us.activo = 1 
              AND (us.expires_at IS NULL OR us.expires_at > NOW())
              ORDER BY us.last_activity DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute();
    
    $sesiones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'sesiones' => $sesiones
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al obtener sesiones activas: ' . $e->getMessage()
    ]);
}
?>