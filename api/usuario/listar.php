<?php
header('Content-Type: application/json');
require_once '../cors.php';
require_once '../../conexion.php';
require_once '../../auth.php';

try {
    $sql = "
        SELECT DISTINCT
            u.id,
            u.nombre,
            u.correo,
            u.id_roles,
            r.nombre AS rol,
            u.id_area,
            a.nombre AS area,

            CASE 
                WHEN us.id_usuario IS NOT NULL THEN 1
                ELSE 0
            END AS activo

        FROM usuario u
        INNER JOIN roles r ON r.id = u.id_roles
        INNER JOIN areas a ON a.id = u.id_area
        LEFT JOIN usuarios_sesion us 
            ON us.id_usuario = u.id
            
        WHERE u.id_roles NOT IN (1)
        ORDER BY u.id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    echo json_encode([
        'success' => true,
        'usuarios' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
