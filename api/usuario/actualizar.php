<?php
header('Content-Type: application/json');
require_once '../cors.php';
require_once '../../conexion.php';
require_once '../../auth.php';

$data = json_decode(file_get_contents("php://input"), true);

// ================= VALIDACIONES =================
if (
    empty($data['id']) ||
    empty($data['nombre']) ||
    empty($data['correo']) ||
    empty($data['id_roles']) ||
    empty($data['id_area'])
) {
    echo json_encode([
        'success' => false,
        'message' => 'Datos incompletos'
    ]);
    exit;
}

$id       = trim($data['id']);
$nombre   = trim($data['nombre']);
$correo   = trim($data['correo']);
$id_roles = (int) $data['id_roles'];
$id_area  = (int) $data['id_area'];

try {
    // ================= VALIDAR EXISTENCIA =================
    $stmt = $pdo->prepare("SELECT id FROM usuario WHERE id = ?");
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'El usuario no existe'
        ]);
        exit;
    }

    // ================= UPDATE =================
    if (!empty($data['contrasena'])) {
        // 🔐 Actualiza también la contraseña
        $hash = password_hash($data['contrasena'], PASSWORD_BCRYPT);

        $sql = "
            UPDATE usuario
            SET nombre = ?, correo = ?, contrasena = ?, id_roles = ?, id_area = ?
            WHERE id = ?
        ";

        $params = [$nombre,$correo, $hash, $id_roles, $id_area, $id];

    } else {
        // 🔁 No toca contraseña
        $sql = "
            UPDATE usuario
            SET nombre = ?, correo = ?, id_roles = ?, id_area = ?
            WHERE id = ?
        ";

        $params = [$nombre, $correo,$id_roles, $id_area, $id];
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    echo json_encode([
        'success' => true,
        'message' => 'Usuario actualizado correctamente'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al actualizar el usuario',
        'error'   => $e->getMessage()
    ]);
}
