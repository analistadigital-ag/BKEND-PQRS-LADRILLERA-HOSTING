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
    // Consulta principal para obtener datos del PQRS
    $sql = "
        SELECT 
            p.id,
            tp.nombre AS tipo,
            sb.descripcion AS subtipo,
            e.nombre AS estado,
            p.motivo,
            p.fecha_registro AS fecha_creacion,
            CONCAT(c.nombres, ' ', c.apellidos) AS solicitante,
             COALESCE(u.nombre, 'Sin asignación') AS responsable,
            td.nombre AS tipo_documento,
            td.abreviatura AS abreviatura_tipo_documento,
            c.documento,
            c.telefono,
            c.correo,
            c.ciudad,
            c.departamento,
            c.direccion,
            p.id_responsable,
            p.respuesta_cliente
        FROM pqrs p
        INNER JOIN tipo_pqrs tp ON tp.id = p.id_tipo_pqrs
        INNER JOIN subtipo_pqrs sb ON sb.id = p.id_subtipo
        INNER JOIN estados e ON e.id = p.id_estado
        INNER JOIN clientes c ON c.documento = p.id_cliente
        INNER JOIN tipo_documento td ON td.id = c.id_tipo_documento
        LEFT JOIN usuario u ON u.id = p.id_responsable
        WHERE p.id = :id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $pqrs = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($pqrs) {
    // Obtener todos los archivos asociados
    $sqlArchivos = "
        SELECT 
            a.id,
            a.nombre AS nombre_archivo,
            a.url AS ruta_archivo
        FROM archivos a
        INNER JOIN pqrs_archivos pa ON pa.id_archivo = a.id
        WHERE pa.id_pqrs = :id
        ORDER BY a.id ASC
    ";
    
    $stmtArchivos = $pdo->prepare($sqlArchivos);
    $stmtArchivos->bindValue(':id', $id, PDO::PARAM_INT);
    $stmtArchivos->execute();
    $archivos = $stmtArchivos->fetchAll(PDO::FETCH_ASSOC);

    // Separar archivos en dos arrays
    $archivosCliente = [];
    $archivosAdjuntos = [];

    foreach ($archivos as $archivo) {
        if (strpos($archivo['nombre_archivo'], 'adjunto') === 0) {
            $archivosAdjuntos[] = $archivo;
        } else {
            $archivosCliente[] = $archivo;
        }
    }

    // Agregar al resultado
    $pqrs['archivos_cliente'] = $archivosCliente;
    $pqrs['archivos_adjuntos'] = $archivosAdjuntos;

    echo json_encode([
        'success' => true,
        'data' => $pqrs
    ]);
}
else {
        echo json_encode([
            'success' => false,
            'message' => 'PQRS no encontrado'
        ]);
    }

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al obtener PQRS: ' . $e->getMessage()
    ]);
}