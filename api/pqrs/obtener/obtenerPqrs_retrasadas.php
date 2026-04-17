<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

$page  = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$id_responsable = isset($_GET['id_responsable']) ? (int)$_GET['id_responsable'] : 0;

if ($id_responsable <= 0) {
    throw new Exception('Responsable inválido');
}

$page  = max($page, 1);
$limit = max($limit, 1);
$offset = ($page - 1) * $limit;

try {

    // ============================
    // CONSULTA PRINCIPAL
    // ============================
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
        p.fecha_confirmacion_asignacion,
        DATEDIFF(CURDATE(), p.fecha_registro) AS dias_mora
    FROM pqrs p
    INNER JOIN tipo_pqrs tp ON tp.id = p.id_tipo_pqrs
    INNER JOIN subtipo_pqrs sb ON sb.id = p.id_subtipo
    INNER JOIN estados e ON e.id = p.id_estado
    INNER JOIN clientes c ON c.documento = p.id_cliente
    INNER JOIN tipo_documento td ON td.id = c.id_tipo_documento
    LEFT JOIN usuario u ON u.id = p.id_responsable
    WHERE p.id_responsable = :id_responsable
    AND p.fecha_registro <= DATE_SUB(NOW(), INTERVAL 9 DAY)
    ORDER BY p.fecha_registro DESC
    LIMIT :limit OFFSET :offset
";


    $stmt = $pdo->prepare($sql);
    $stmt-> bindValue(':id_responsable', $id_responsable, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $pqrs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ============================
    // ARCHIVOS POR PQRS
    // ============================
    foreach ($pqrs as &$item) {
        $sqlArchivos = "
            SELECT a.nombre AS nombre_archivo, a.url AS ruta_archivo
            FROM archivos a
            INNER JOIN pqrs_archivos pa ON a.id = pa.id_archivo
            WHERE pa.id_pqrs = :id_pqrs
        ";
        $stmtArchivos = $pdo->prepare($sqlArchivos);
        $stmtArchivos->bindValue(':id_pqrs', $item['id'], PDO::PARAM_INT);
        $stmtArchivos->execute();
        $item['archivos'] = $stmtArchivos->fetchAll(PDO::FETCH_ASSOC);
    }

    // ============================
    // TOTAL (PAGINACIÓN)
    // ============================
    $countSql = "
        SELECT COUNT(*)
        FROM pqrs p
        WHERE p.id_responsable = :id_responsable
        AND p.fecha_registro >= DATE_SUB(NOW(), INTERVAL 9 DAY)
    ";

    $countStmt = $pdo->prepare($countSql);
    $countStmt->bindValue(':id_responsable', $id_responsable, PDO::PARAM_INT);
    $countStmt->execute();
    $total = (int)$countStmt->fetchColumn();

    // ============================
    // RESPUESTA
    // ============================
    echo json_encode([
        'success' => true,
        'data'    => $pqrs,
        'total'   => $total,
        'page'    => $page,
        'limit'   => $limit
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
