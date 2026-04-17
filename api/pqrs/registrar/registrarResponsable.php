<?php

require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../errors.php';

header('Content-Type: application/json');

logMsg("📥 INICIANDO ASIGNACIÓN DE RESPONSABLE PQRS", [
    'timestamp' => date('Y-m-d H:i:s')
]);

// 🔒 Solo POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Método no permitido'
    ]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

$id_pqrs        = $data['id_pqrs'] ?? null;
$id_responsable = $data['id_responsable'] ?? null;
$id_usuario     = $data['id_usuario_logueado'] ?? null;

// 🔎 Validaciones básicas
if (empty($id_pqrs) || empty($id_responsable) || empty($id_usuario)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Datos incompletos'
    ]);
    exit;
}

try {

    // 🔐 Transacción
    $pdo->beginTransaction();

    // 1️⃣ Verificar PQRS actual
    $stmt = $pdo->prepare("
        SELECT id, id_responsable, nombre_responsable, id_estado
        FROM pqrs
        WHERE id = ?
    ");
    $stmt->execute([$id_pqrs]);
    $pqrsActual = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pqrsActual) {
        throw new Exception("El PQRS no existe");
    }

    $responsableAnteriorId     = $pqrsActual['id_responsable'];
    $responsableAnteriorNombre = $pqrsActual['nombre_responsable'];
    $estadoAnterior            = $pqrsActual['id_estado'];

    // 2️⃣ Obtener responsable nuevo (ID + NOMBRE)
    $stmt = $pdo->prepare("SELECT id, nombre FROM usuario WHERE id = ?");
    $stmt->execute([$id_responsable]);
    $responsableNuevo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$responsableNuevo) {
        throw new Exception("El usuario responsable no existe");
    }

    $nombreResponsableNuevo = $responsableNuevo['nombre'];

    // 3️⃣ Verificar usuario que asigna
    $stmt = $pdo->prepare("SELECT id FROM usuario WHERE id = ?");
    $stmt->execute([$id_usuario]);

    if (!$stmt->fetch()) {
        throw new Exception("El usuario que asigna no existe");
    }

    // 4️⃣ Estado EN PROCESO
    $estadoEnProceso = 2;

    // 5️⃣ Actualizar PQRS (ID + NOMBRE DEL RESPONSABLE)
    $stmt = $pdo->prepare("
        UPDATE pqrs
        SET id_responsable = ?, 
            nombre_responsable = ?, 
            id_estado = ?, 
            asignacion_confirmada = NULL,
            fecha_validacion_asignacion = NULL,
            motivo_rechazo_asignacion = NULL,
            fecha_confirmacion_asignacion = NULL
        WHERE id = ?
    ");
    $stmt->execute([
        $id_responsable,
        $nombreResponsableNuevo,
        $estadoEnProceso,
        $id_pqrs
    ]);

    // 6️⃣ Seguimiento: ASIGNADO
    $stmtSegAsignacion = $pdo->prepare("
        INSERT INTO seguimiento_pqrs
        (id_pqrs, id_usuario, accion, responsable_anterior, responsable_nuevo)
        VALUES (:pqrs, :usuario, 'ASIGNADO', :resp_ant, :resp_nuevo)
    ");
    $stmtSegAsignacion->execute([
        'pqrs'       => $id_pqrs,
        'usuario'    => $id_usuario,
        'resp_ant'   => $responsableAnteriorId,
        'resp_nuevo' => $id_responsable
    ]);

    // 7️⃣ Seguimiento: CAMBIO DE ESTADO
    $stmtSegEstado = $pdo->prepare("
        INSERT INTO seguimiento_pqrs
        (id_pqrs, id_usuario, accion, estado_anterior, estado_nuevo)
        VALUES (:pqrs, :usuario, 'CAMBIO_ESTADO', :est_ant, :est_nuevo)
    ");
    $stmtSegEstado->execute([
        'pqrs'      => $id_pqrs,
        'usuario'   => $id_usuario,
        'est_ant'   => $estadoAnterior,
        'est_nuevo' => $estadoEnProceso
    ]);

    // ✅ Commit
    $pdo->commit();

    logMsg("✅ RESPONSABLE REASIGNADO CORRECTAMENTE", [
        'id_pqrs' => $id_pqrs,
        'asignado_por' => $id_usuario,
        'responsable_anterior' => [
            'id' => $responsableAnteriorId,
            'nombre' => $responsableAnteriorNombre
        ],
        'responsable_nuevo' => [
            'id' => $id_responsable,
            'nombre' => $nombreResponsableNuevo
        ]
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Responsable asignado correctamente',
        'responsable' => [
            'id' => $id_responsable,
            'nombre' => $nombreResponsableNuevo
        ]
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    logMsg("❌ ERROR ASIGNANDO RESPONSABLE", [
        'error' => $e->getMessage()
    ]);

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
