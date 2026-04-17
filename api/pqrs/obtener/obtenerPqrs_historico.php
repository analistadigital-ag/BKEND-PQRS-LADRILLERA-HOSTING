<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$id_responsable = isset($_GET['id_responsable']) ? (int)$_GET['id_responsable'] : null;

if (!$id_responsable) {
    echo json_encode([
        'success' => false,
        'message' => 'Responsable no válido'
    ]);
    exit;
}

try {
    // Obtener el rol del usuario
    $sqlRol = "SELECT r.nombre as rol FROM usuario u 
               INNER JOIN roles r ON u.id_roles = r.id 
               WHERE u.id = :id_usuario";
    $stmtRol = $pdo->prepare($sqlRol);
    $stmtRol->bindValue(':id_usuario', $id_responsable, PDO::PARAM_INT);
    $stmtRol->execute();
    $usuarioRol = $stmtRol->fetch(PDO::FETCH_ASSOC);
    
    if (!$usuarioRol) {
        echo json_encode([
            'success' => false,
            'message' => 'Usuario no encontrado'
        ]);
        exit;
    }
    
    $rol = strtoupper($usuarioRol['rol']);
    
    // Definir roles con acceso total (sin filtros)
    $rolesAccesoTotal = ['DESARROLLO NEGOCIOS', 'GESTION CALIDAD', 'ADMIN'];
    $tieneAccesoTotal = in_array($rol, $rolesAccesoTotal);
    
    $where = "";
    $params = [];

    // Solo aplicamos filtro por responsable si NO tiene acceso total
    if (!$tieneAccesoTotal) {
        if ($rol === 'GERENCIA') {
            // Gerencia solo ve PQRS en estado CONFIRMADO
            $where = "WHERE e.nombre = 'CONFIRMADO'";
        } else {
            // Otros roles ven solo sus PQRS asignadas
            $where = "WHERE p.id_responsable = :id_responsable";
            $params['id_responsable'] = $id_responsable;
        }
    }
    // Roles con acceso total no tienen filtro (ven todas las PQRS)
    
    $offset = ($page - 1) * $limit;

    // Consulta principal
    $sql = "
        SELECT 
            p.id,
            tp.nombre AS tipo,
            sb.descripcion AS subtipo,
            e.nombre AS estado,
            e.id AS id_estado,
            p.motivo,
            p.asignacion_confirmada,
            p.fecha_registro AS fecha_creacion,
            CONCAT(c.nombres, ' ', c.apellidos) AS solicitante,
            COALESCE(u.nombre, 'Sin asignación') AS responsable,
            c.documento,
            td.abreviatura AS abreviatura_tipo_documento,
            c.telefono,
            c.correo,
            p.id_responsable,
            p.respuesta_cliente,
            p.fecha_validacion_asignacion,
            p.motivo_rechazo_asignacion,
            p.fecha_confirmacion_asignacion
        FROM pqrs p
        INNER JOIN tipo_pqrs tp ON tp.id = p.id_tipo_pqrs
        INNER JOIN subtipo_pqrs sb ON sb.id = p.id_subtipo
        INNER JOIN estados e ON e.id = p.id_estado
        INNER JOIN clientes c ON c.documento = p.id_cliente
        INNER JOIN tipo_documento td ON td.id = c.id_tipo_documento
        LEFT JOIN usuario u ON u.id = p.id_responsable
        $where
        ORDER BY p.id ASC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    // Bind de parámetros dinámicos (solo si se aplican)
    foreach ($params as $key => $value) {
        $stmt->bindValue(":$key", $value, PDO::PARAM_INT);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $pqrs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Obtener archivos para cada PQRS
    foreach ($pqrs as &$item) {
        $sqlArchivos = "SELECT a.nombre as nombre_archivo, a.url as ruta_archivo 
                        FROM archivos a
                        INNER JOIN pqrs_archivos pa ON a.id = pa.id_archivo
                        WHERE pa.id_pqrs = :id_pqrs";
        $stmtArchivos = $pdo->prepare($sqlArchivos);
        $stmtArchivos->bindValue(':id_pqrs', $item['id'], PDO::PARAM_INT);
        $stmtArchivos->execute();
        $item['archivos'] = $stmtArchivos->fetchAll(PDO::FETCH_ASSOC);
    }

    // 🔢 TOTAL - con la misma lógica de filtros
    if ($tieneAccesoTotal) {
        // Roles con acceso total: sin filtro
        $countStmt = $pdo->query("SELECT COUNT(*) FROM pqrs");
    } elseif ($rol === 'GERENCIA') {
        // Gerencia solo cuenta PQRS en estado CONFIRMADO
        $countSql = "SELECT COUNT(*) FROM pqrs p
                     INNER JOIN estados e ON e.id = p.id_estado
                     WHERE e.nombre = 'CONFIRMADO'";
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute();
    } else {
        // Otros roles cuentan solo sus PQRS asignadas
        $countSql = "SELECT COUNT(*) FROM pqrs WHERE id_responsable = :id_responsable";
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute(['id_responsable' => $id_responsable]);
    }

    $total = $countStmt->fetchColumn();

    echo json_encode([
        'success' => true,
        'data' => $pqrs,
        'total' => (int)$total,
        'page' => $page,
        'limit' => $limit,
        'rol_usuario' => $rol,
        'tiene_acceso_total' => $tieneAccesoTotal
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}