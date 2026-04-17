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
    empty($data['contrasena']) ||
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
$password = $data['contrasena'];
$id_roles = (int) $data['id_roles'];
$id_area  = (int) $data['id_area'];

try {
    // ================= VALIDAR USUARIO EXISTENTE =================
    $stmt = $pdo->prepare("SELECT id FROM usuario WHERE id = ?");
    $stmt->execute([$id]);

    if ($stmt->rowCount() > 0) {
        echo json_encode([
            'success' => false,
            'message' => 'El usuario ya existe'
        ]);
        exit;
    }

    // ================= HASH PASSWORD =================
    $hash = password_hash($password, PASSWORD_BCRYPT);

    // ================= INSERT =================
    $sql = "
        INSERT INTO usuario (id, contrasena, nombre,correo, id_roles, id_area)
        VALUES (?, ?, ?, ?, ?, ?)
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $id,
        $hash,
        $nombre,
        $correo,
        $id_roles,
        $id_area
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Usuario creado correctamente'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al crear el usuario',
        'error'   => $e->getMessage()
    ]);
}
