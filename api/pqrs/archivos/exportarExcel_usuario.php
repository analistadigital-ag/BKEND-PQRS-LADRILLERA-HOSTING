<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

$id_responsable = isset($_GET['id_responsable']) ? (int)$_GET['id_responsable'] : null;

if (!$id_responsable) {
    echo json_encode([
        'ok' => false,
        'message' => 'ID de responsable no enviado'
    ]);
    exit;
}

// Consulta
$sql ="
    SELECT 
        p.id,
        c.nombres,
        c.apellidos,
        c.correo,
        c.telefono,
        c.ciudad,
        c.departamento,
        c.direccion,
        tp.nombre AS tipo_pqrs,
        st.descripcion AS subtipo,
        e.nombre AS estado,
        p.motivo,
        p.fecha_registro,
        u1.nombre AS responsable_actual,
        p.asignacion_confirmada,
        p.fecha_validacion_asignacion,
        p.motivo_rechazo_asignacion,
        p.fecha_confirmacion_asignacion,
        p.respuesta_cliente,
        GROUP_CONCAT(a.nombre SEPARATOR '|') AS archivos
    FROM pqrs p
    JOIN clientes c ON p.id_cliente = c.documento
    JOIN tipo_pqrs tp ON p.id_tipo_pqrs = tp.id
    LEFT JOIN subtipo_pqrs st ON p.id_subtipo = st.id
    JOIN estados e ON p.id_estado = e.id
    LEFT JOIN usuario u1 ON p.id_responsable = u1.id
    LEFT JOIN pqrs_archivos pa ON p.id = pa.id_pqrs
    LEFT JOIN archivos a ON pa.id_archivo = a.id
    WHERE p.id_responsable = :id_responsable
    GROUP BY p.id
    ORDER BY p.fecha_registro DESC
";

$stmt = $pdo->prepare($sql);
$stmt->bindParam(':id_responsable', $id_responsable, PDO::PARAM_INT);
$stmt->execute();

$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Respuesta JSON
header('Content-Type: application/json; charset=utf-8');

echo json_encode([
    'ok' => true,
    'total' => count($data),
    'data' => $data
], JSON_UNESCAPED_UNICODE);

exit;
