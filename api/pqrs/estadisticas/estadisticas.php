<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

header('Content-Type: application/json');

try {
    // Obtener el parámetro de meses, por defecto 12
    $meses = isset($_GET['meses']) ? intval($_GET['meses']) : 12;

    // Fecha de inicio según los meses
    $fechaInicio = date('Y-m-d', strtotime("-$meses months"));

    $data = [];

    // 1. Totales generales con más detalle (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_pqrs,
            SUM(CASE WHEN asignacion_confirmada = 1 THEN 1 ELSE 0 END) as confirmadas,
            SUM(CASE WHEN asignacion_confirmada IS NULL THEN 1 ELSE 0 END) as pendientes_confirmar,
            SUM(CASE WHEN asignacion_confirmada = 0 THEN 1 ELSE 0 END) as rechazadas,
            SUM(CASE WHEN id_estado = 1 THEN 1 ELSE 0 END) as pendientes,
            SUM(CASE WHEN id_estado = 2 THEN 1 ELSE 0 END) as en_proceso,
            SUM(CASE WHEN id_estado = 3 THEN 1 ELSE 0 END) as rechazados,
            SUM(CASE WHEN id_estado = 6 THEN 1 ELSE 0 END) as cancelados,
            SUM(CASE WHEN id_estado = 5 THEN 1 ELSE 0 END) as finalizados,
            ROUND(AVG(TIMESTAMPDIFF(HOUR, fecha_registro, NOW())), 1) as tiempo_promedio_horas,
            MAX(TIMESTAMPDIFF(DAY, fecha_registro, NOW())) as antiguedad_max_dias
        FROM pqrs
        WHERE fecha_registro >= :fecha_inicio
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio]);
    $data['totales'] = $stmt->fetch(PDO::FETCH_ASSOC);

    // 2. PQRS por tipo con porcentajes (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            tp.nombre as tipo,
            COUNT(p.id) as cantidad,
            ROUND(COUNT(p.id) * 100.0 / (SELECT COUNT(*) FROM pqrs WHERE fecha_registro >= :fecha_inicio), 1) as porcentaje
        FROM pqrs p
        INNER JOIN tipo_pqrs tp ON p.id_tipo_pqrs = tp.id
        WHERE p.fecha_registro >= :fecha_inicio2
        GROUP BY p.id_tipo_pqrs, tp.nombre
        ORDER BY cantidad DESC
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio, 'fecha_inicio2' => $fechaInicio]);
    $data['por_tipo'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. PQRS por estado detallado (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            e.nombre as estado,
            COUNT(p.id) as cantidad,
            ROUND(COUNT(p.id) * 100.0 / (SELECT COUNT(*) FROM pqrs WHERE fecha_registro >= :fecha_inicio), 1) as porcentaje,
            e.id as id_estado
        FROM pqrs p
        INNER JOIN estados e ON p.id_estado = e.id
        WHERE p.fecha_registro >= :fecha_inicio2
        GROUP BY p.id_estado, e.nombre, e.id
        ORDER BY FIELD(e.id, 1, 2, 4, 3, 5)
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio, 'fecha_inicio2' => $fechaInicio]);
    $data['por_estado'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. PQRS por área responsable con más información (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            a.nombre as area,
            a.id as id_area,
            u.nombre as responsable,
            COUNT(p.id) as cantidad,
            ROUND(COUNT(p.id) * 100.0 / (SELECT COUNT(*) FROM pqrs WHERE fecha_registro >= :fecha_inicio), 1) as porcentaje,
            SUM(CASE WHEN p.id_estado = 4 THEN 1 ELSE 0 END) as finalizados,
            SUM(CASE WHEN p.id_estado IN (1,2) THEN 1 ELSE 0 END) as pendientes
        FROM pqrs p
        INNER JOIN usuario u ON p.id_responsable = u.id
        INNER JOIN areas a ON u.id_area = a.id
        WHERE p.fecha_registro >= :fecha_inicio2
        GROUP BY a.id, a.nombre, u.nombre, u.id
        ORDER BY cantidad DESC
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio, 'fecha_inicio2' => $fechaInicio]);
    $data['por_area'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 5. Evolución mensual con más meses (ya está filtrado por 12 meses, pero ahora ajustamos al parámetro)
    $stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(fecha_registro, '%Y-%m') as mes_numerico,
            CONCAT(
                CASE DATE_FORMAT(fecha_registro, '%m')
                    WHEN '01' THEN 'Ene'
                    WHEN '02' THEN 'Feb'
                    WHEN '03' THEN 'Mar'
                    WHEN '04' THEN 'Abr'
                    WHEN '05' THEN 'May'
                    WHEN '06' THEN 'Jun'
                    WHEN '07' THEN 'Jul'
                    WHEN '08' THEN 'Ago'
                    WHEN '09' THEN 'Sep'
                    WHEN '10' THEN 'Oct'
                    WHEN '11' THEN 'Nov'
                    WHEN '12' THEN 'Dic'
                END,
                ' ',
                DATE_FORMAT(fecha_registro, '%y')
            ) as mes,
            COUNT(*) as total,
            SUM(CASE WHEN id_estado = 4 THEN 1 ELSE 0 END) as finalizados,
            SUM(CASE WHEN id_estado IN (1,2) THEN 1 ELSE 0 END) as pendientes,
            ROUND(SUM(CASE WHEN id_estado = 4 THEN 1 ELSE 0 END) * 100.0 / COUNT(*), 1) as tasa_finalizacion
        FROM pqrs
        WHERE fecha_registro >= :fecha_inicio
        GROUP BY DATE_FORMAT(fecha_registro, '%Y-%m'), mes_numerico
        ORDER BY mes_numerico
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio]);
    $data['evolucion_mensual'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 6. Tiempo de respuesta por tipo de PQRS (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            tp.nombre AS tipo,
            ROUND(
                AVG(
                    TIMESTAMPDIFF(
                        HOUR,
                        p.fecha_registro,
                        sp.fecha_confirmacion
                    )
                ),
                1
            ) AS horas_promedio,
            COUNT(*) AS cantidad
        FROM pqrs p
            INNER JOIN tipo_pqrs tp ON p.id_tipo_pqrs = tp.id
            INNER JOIN (
                SELECT 
                    id_pqrs,
                    MIN(fecha_evento) AS fecha_confirmacion
                FROM seguimiento_pqrs
                WHERE accion = 'CONFIRMADO'
                GROUP BY id_pqrs
            ) sp ON sp.id_pqrs = p.id
        WHERE p.fecha_registro >= :fecha_inicio
        GROUP BY tp.id, tp.nombre
        ORDER BY horas_promedio ASC
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio]);
    $data['tiempo_respuesta_tipo'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 7. Top 10 clientes con más PQRS (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            c.documento,
            CONCAT(c.nombres, ' ', c.apellidos) as cliente,
            c.ciudad,
            c.departamento,
            COUNT(p.id) as cantidad,
            GROUP_CONCAT(DISTINCT tp.nombre SEPARATOR ', ') as tipos
        FROM pqrs p
        INNER JOIN clientes c ON p.id_cliente = c.documento
        INNER JOIN tipo_pqrs tp ON p.id_tipo_pqrs = tp.id
        WHERE p.fecha_registro >= :fecha_inicio
        GROUP BY c.documento, c.nombres, c.apellidos, c.ciudad, c.departamento
        ORDER BY cantidad DESC
        LIMIT 10
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio]);
    $data['top_clientes'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 8. Estadísticas de seguimiento (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            s.accion as accion,
            DATE_FORMAT(s.fecha_evento, '%Y-%m-%d') as mes,
            u.nombre as usuario
        FROM seguimiento_pqrs s
        INNER JOIN usuario u ON s.id_usuario = u.id
        WHERE s.fecha_evento >= :fecha_inicio
        GROUP BY s.accion, DATE_FORMAT(s.fecha_evento, '%Y-%m'), u.nombre
        ORDER BY mes DESC
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio]);
    $data['seguimiento'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 9. Distribución por hora del día (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            HOUR(fecha_registro) as hora,
            COUNT(*) as cantidad,
            ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM pqrs WHERE fecha_registro >= :fecha_inicio), 1) as porcentaje
        FROM pqrs
        WHERE fecha_registro >= :fecha_inicio2
        GROUP BY HOUR(fecha_registro)
        ORDER BY hora
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio, 'fecha_inicio2' => $fechaInicio]);
    $data['por_hora'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 10. Días de la semana con más actividad (filtrado por meses)
    $stmt = $pdo->prepare("
        SELECT 
            CASE DAYOFWEEK(fecha_registro)
                WHEN 1 THEN 'Domingo'
                WHEN 2 THEN 'Lunes'
                WHEN 3 THEN 'Martes'
                WHEN 4 THEN 'Miércoles'
                WHEN 5 THEN 'Jueves'
                WHEN 6 THEN 'Viernes'
                WHEN 7 THEN 'Sábado'
            END as dia,
            COUNT(*) as cantidad,
            ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM pqrs WHERE fecha_registro >= :fecha_inicio), 1) as porcentaje
        FROM pqrs
        WHERE fecha_registro >= :fecha_inicio2
        GROUP BY DAYOFWEEK(fecha_registro)
        ORDER BY DAYOFWEEK(fecha_registro)
    ");
    $stmt->execute(['fecha_inicio' => $fechaInicio, 'fecha_inicio2' => $fechaInicio]);
    $data['por_dia_semana'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'data' => $data,
        'fecha_consulta' => date('Y-m-d H:i:s'),
        'total_registros' => $data['totales']['total_pqrs'] ?? 0,
        'meses_consultados' => $meses,
        'fecha_inicio_consulta' => $fechaInicio
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error al obtener estadísticas: ' . $e->getMessage()
    ]);
}
?>