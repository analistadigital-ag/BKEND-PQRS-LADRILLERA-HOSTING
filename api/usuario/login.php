<?php
require_once '../cors.php';
require_once '../../conexion.php';
require_once '../../permisos_helper.php';

header('Content-Type: application/json; charset=utf-8');

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Método no permitido"]);
        exit;
    }

    $input = json_decode(file_get_contents("php://input"), true);
    $codigo_usuario = $input['codigo_usuario'] ?? '';
    $contrasena = $input['contrasena'] ?? '';

    if (!$codigo_usuario || !$contrasena) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Datos incompletos"]);
        exit;
    }
    
    // Buscar usuario
    $stmt = $pdo->prepare("
    SELECT u.id, u.nombre, u.contrasena,
           r.nombre AS rol_nombre
    FROM usuario u
    JOIN roles r ON u.id_roles = r.id
        WHERE u.id = ?
    ");

    $stmt->execute([$codigo_usuario]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        http_response_code(404);
        echo json_encode(["success" => false, "message" => "Usuario no encontrado"]);
        exit;
    }

    if (!password_verify($contrasena, $user['contrasena'])) {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Contraseña incorrecta"]);
        exit;
    }

    // CONFIGURACIÓN DE SESIÓN
    $duracionSesion = 1800; // 30 minutos
    $expiraEn = date("Y-m-d H:i:s", time() + $duracionSesion);

    // Verificar sesión activa en BD
    $check = $pdo->prepare("
        SELECT * FROM usuarios_sesion WHERE id_usuario = ?
    ");
    $check->execute([$user['id']]);
    $sesion = $check->fetch(PDO::FETCH_ASSOC);

    if ($sesion) {
        $expira = strtotime($sesion['expires_at']);
        $ahora = time();

        if ($expira > $ahora) {
            // Sesión activa vigente → bloquear login
            http_response_code(409);
            echo json_encode([
                "success" => false,
                "message" => "El usuario ya tiene una sesión activa."
            ]);
            exit;
        }

        // La sesión está expirada → eliminar
        $pdo->prepare("DELETE FROM usuarios_sesion WHERE id = ?")
            ->execute([$sesion['id']]);
    }

    // Crear nueva sesión
    $token = bin2hex(random_bytes(32));

    $insert = $pdo->prepare("
        INSERT INTO usuarios_sesion (id_usuario, token, created_at, last_activity, expires_at)
        VALUES (?, ?, NOW(), NOW(), ?)
    ");
    $insert->execute([$user['id'], $token, $expiraEn]);
    $rol = $user['rol_nombre'];
    $permisos = obtenerPermisos($pdo, $user['id']) ?: (object)[];

    echo json_encode([
        "success" => true,
        "message" => "Login exitoso",
        "user" => [
            "id"       => $user['id'],
            "nombre"   => $user['nombre'],
            "rol"      => $rol,
            "token"    => $token,
            "permisos" => $permisos
        ]
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Error: " . $e->getMessage()]);
}
