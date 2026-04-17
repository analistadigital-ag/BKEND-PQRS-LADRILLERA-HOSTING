<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

// Obtener parámetros de fecha
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : null;
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : null;
$tipo_filtro = isset($_GET['tipo_filtro']) ? $_GET['tipo_filtro'] : 'registro';

// Establecer límite para GROUP_CONCAT
$pdo->exec("SET SESSION group_concat_max_len = 1000000;");
$pdo->exec("SET lc_time_names = 'es_ES';");

// Construir consulta base (igual a la del primer código que te envié)
$sql = "    
    SELECT 
        p.id,
        p.fecha_registro,
        CONCAT(
            UPPER(LEFT(DAYNAME(p.fecha_registro), 1)),
            SUBSTRING(DAYNAME(p.fecha_registro), 2)
        ) AS dia_registro,
        -- Información del cliente
        CONCAT(c.nombres, ' ', c.apellidos) AS cliente_nombre_completo,
        c.correo AS cliente_correo,
        c.telefono AS cliente_telefono,
        CONCAT(c.ciudad, ', ', c.departamento) AS cliente_ubicacion,
        td.nombre AS cliente_tipo_documento,
        c.documento AS cliente_documento,
        
        -- Información del tipo de PQRS
        tp.nombre AS tipo_pqrs,
        st.descripcion AS subtipo_pqrs,
        
        -- Estado y responsable
        e.nombre AS estado_actual,
        p.nombre_responsable AS responsable_actual,
        a.nombre AS area_responsable,
        
        -- Información de asignación
        CASE 
            WHEN p.asignacion_confirmada IS NULL THEN 'PENDIENTE'
            WHEN p.asignacion_confirmada = 1 THEN 'ACEPTADA'
            WHEN p.asignacion_confirmada = 0 THEN 'RECHAZADA'
        END AS estado_asignacion,
        p.fecha_validacion_asignacion,
        p.motivo_rechazo_asignacion,
        p.fecha_confirmacion_asignacion,
        
        -- Contenido de la PQRS
        p.motivo,
        p.respuesta_cliente,
        
        -- Archivos adjuntos
        IFNULL(GROUP_CONCAT(DISTINCT ar.nombre SEPARATOR ' | '), 'SIN ARCHIVOS') AS archivos_adjuntos,
        
        -- Información de seguimiento (último cambio)
        (
            SELECT CONCAT(seg.fecha_evento, ' - ', u_seg.nombre, ': ', seg.accion)
            FROM seguimiento_pqrs seg
            LEFT JOIN usuario u_seg ON seg.id_usuario = u_seg.id
            WHERE seg.id_pqrs = p.id
            ORDER BY seg.fecha_evento DESC
            LIMIT 1
        ) AS ultimo_seguimiento,
        
        -- Contador de observaciones
        (
            SELECT COUNT(*) 
            FROM observaciones obs 
            WHERE obs.id_pqrs = p.id
        ) AS total_observaciones,
        
        -- Contador de cambios de estado
        (
            SELECT COUNT(*) 
            FROM seguimiento_pqrs seg 
            WHERE seg.id_pqrs = p.id 
            AND seg.accion = 'CAMBIO_ESTADO'
        ) AS total_cambios_estado,
        
        -- Días transcurridos desde el registro
        DATEDIFF(NOW(), p.fecha_registro) AS dias_transcurridos
        
    FROM pqrs p
    
    -- Joins para información del cliente
    JOIN clientes c ON p.id_cliente = c.documento
    JOIN tipo_documento td ON c.id_tipo_documento = td.id
    
    -- Joins para tipo de PQRS
    JOIN tipo_pqrs tp ON p.id_tipo_pqrs = tp.id
    LEFT JOIN subtipo_pqrs st ON p.id_subtipo = st.id
    
    -- Joins para estado
    JOIN estados e ON p.id_estado = e.id
    
    -- Join para ver el rol del responsable
    LEFT JOIN usuario u1 ON p.id_responsable = u1.id
    LEFT JOIN areas a ON u1.id_area = a.id
    -- Joins para archivos
    LEFT JOIN pqrs_archivos pa ON p.id = pa.id_pqrs
    LEFT JOIN archivos ar ON pa.id_archivo = ar.id
    
    -- Condiciones WHERE según fechas
    WHERE 1=1
";

// Aplicar filtros de fecha
$bindings = [];

if ($fecha_inicio !== null && $fecha_fin !== null) {
    $fecha_inicio = date('Y-m-d 00:00:00', strtotime($fecha_inicio));
    $fecha_fin = date('Y-m-d 23:59:59', strtotime($fecha_fin));
    
    switch ($tipo_filtro) {
        case 'asignacion':
            $sql .= " AND p.fecha_confirmacion_asignacion BETWEEN :fecha_inicio AND :fecha_fin";
            break;
        case 'validacion':
            $sql .= " AND p.fecha_validacion_asignacion BETWEEN :fecha_inicio AND :fecha_fin";
            break;
        case 'registro':
        default:
            $sql .= " AND p.fecha_registro BETWEEN :fecha_inicio AND :fecha_fin";
            break;
    }
    
    $bindings[':fecha_inicio'] = $fecha_inicio;
    $bindings[':fecha_fin'] = $fecha_fin;
} elseif ($fecha_inicio !== null) {
    $fecha_inicio = date('Y-m-d 00:00:00', strtotime($fecha_inicio));
    
    switch ($tipo_filtro) {
        case 'asignacion':
            $sql .= " AND p.fecha_confirmacion_asignacion >= :fecha_inicio";
            break;
        case 'validacion':
            $sql .= " AND p.fecha_validacion_asignacion >= :fecha_inicio";
            break;
        case 'registro':
        default:
            $sql .= " AND p.fecha_registro >= :fecha_inicio";
            break;
    }
    
    $bindings[':fecha_inicio'] = $fecha_inicio;
} elseif ($fecha_fin !== null) {
    $fecha_fin = date('Y-m-d 23:59:59', strtotime($fecha_fin));
    
    switch ($tipo_filtro) {
        case 'asignacion':
            $sql .= " AND p.fecha_confirmacion_asignacion <= :fecha_fin";
            break;
        case 'validacion':
            $sql .= " AND p.fecha_validacion_asignacion <= :fecha_fin";
            break;
        case 'registro':
        default:
            $sql .= " AND p.fecha_registro <= :fecha_fin";
            break;
    }
    
    $bindings[':fecha_fin'] = $fecha_fin;
}

// Agrupar y ordenar
$sql .= " GROUP BY p.id ORDER BY p.fecha_registro ASC";

// Preparar y ejecutar
$stmt = $pdo->prepare($sql);

foreach ($bindings as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}

$stmt->execute();
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Respuesta JSON
header('Content-Type: application/json; charset=utf-8');

echo json_encode([
    'ok' => true,
    'filtros' => [
        'fecha_inicio' => $fecha_inicio,
        'fecha_fin' => $fecha_fin,
        'tipo_filtro' => $tipo_filtro,
        'aplicados' => !empty($bindings)
    ],
    'total_registros' => count($data),
    'data' => $data
], JSON_UNESCAPED_UNICODE);

exit;