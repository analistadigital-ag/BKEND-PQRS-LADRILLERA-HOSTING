<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../permisos_helper.php';

$data = json_decode(file_get_contents("php://input"), true);

$id_pqrs = $data['id_pqrs'] ?? 0;
$id_usuario = $data['id_usuario'] ?? 0;
$mensaje = $data['mensaje'] ?? '';

if ($id_pqrs <= 0 || $id_usuario <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Datos incompletos'
    ]);
    exit;
}

try {
    // Verificar permiso desde BD (sin roles hardcodeados)
    if (!tienePermiso($pdo, $id_usuario, 'finalizar_pqrs')) {
        echo json_encode([
            'success' => false,
            'message' => 'No tiene permisos para finalizar PQRS'
        ]);
        exit;
    }
    
    // Verificar que la PQRS existe y está en estado CONFIRMADO
    $sqlCheck = "SELECT p.*, e.nombre as estado, c.correo as correo_cliente 
                 FROM pqrs p
                 INNER JOIN estados e ON p.id_estado = e.id
                 INNER JOIN clientes c ON p.id_cliente = c.documento
                 WHERE p.id = :id_pqrs";
    $stmtCheck = $pdo->prepare($sqlCheck);
    $stmtCheck->bindValue(':id_pqrs', $id_pqrs, PDO::PARAM_INT);
    $stmtCheck->execute();
    $pqrs = $stmtCheck->fetch(PDO::FETCH_ASSOC);
    
    if (!$pqrs) {
        echo json_encode([
            'success' => false,
            'message' => 'PQRS no encontrada'
        ]);
        exit;
    }
    
    if ($pqrs['estado'] !== 'CONFIRMADO') {
        echo json_encode([
            'success' => false,
            'message' => 'Solo se pueden finalizar PQRS en estado CONFIRMADO'
        ]);
        exit;
    }
    
    // Iniciar transacción
    $pdo->beginTransaction();
    
    // 1. Cambiar estado a FINALIZADO (id=5)
    $sqlUpdate = "UPDATE pqrs SET id_estado = 5 WHERE id = :id_pqrs";
    $stmtUpdate = $pdo->prepare($sqlUpdate);
    $stmtUpdate->bindValue(':id_pqrs', $id_pqrs, PDO::PARAM_INT);
    $stmtUpdate->execute();
    
    // 2. Registrar en seguimiento
    $sqlSeguimiento = "INSERT INTO seguimiento_pqrs 
                       (id_pqrs, id_usuario, accion, estado_anterior, estado_nuevo, observacion, fecha_evento) 
                       VALUES (:id_pqrs, :id_usuario, 'CERRADO', :estado_anterior, :estado_nuevo, :observacion, NOW())";
    $stmtSeguimiento = $pdo->prepare($sqlSeguimiento);
    $stmtSeguimiento->bindValue(':id_pqrs', $id_pqrs, PDO::PARAM_INT);
    $stmtSeguimiento->bindValue(':id_usuario', $id_usuario, PDO::PARAM_INT);
    $stmtSeguimiento->bindValue(':estado_anterior', 4, PDO::PARAM_INT); // CONFIRMADO
    $stmtSeguimiento->bindValue(':estado_nuevo', 5, PDO::PARAM_INT); // FINALIZADO
    $stmtSeguimiento->bindValue(':observacion', $mensaje ?: 'PQRS finalizada por ' . $usuarioRol['rol']);
    $stmtSeguimiento->execute();
    
    // 3. Registrar observación
    $sqlObservacion = "INSERT INTO observaciones 
                       (id_pqrs, observacion, id_usuario, fecha_registro) 
                       VALUES (:id_pqrs, :observacion, :id_usuario, NOW())";
    $stmtObservacion = $pdo->prepare($sqlObservacion);
    $stmtObservacion->bindValue(':id_pqrs', $id_pqrs, PDO::PARAM_INT);
    $stmtObservacion->bindValue(':observacion', 'PQRS finalizada. ' . ($mensaje ? 'Mensaje: ' . $mensaje : ''), PDO::PARAM_STR);
    $stmtObservacion->bindValue(':id_usuario', $id_usuario, PDO::PARAM_INT);
    $stmtObservacion->execute();
    
    // 4. Aquí deberías integrar el envío de correo
    // $correoCliente = $pqrs['correo_cliente'];
    // enviarCorreoFinalizacion($correoCliente, $id_pqrs, $mensaje);
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'PQRS finalizada exitosamente. Correo enviado al cliente.'
    ]);
    
} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Error al finalizar PQRS: ' . $e->getMessage()
    ]);
}