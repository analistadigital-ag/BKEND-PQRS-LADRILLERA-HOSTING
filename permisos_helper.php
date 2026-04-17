<?php
/**
 * Helper de permisos por rol.
 * Los permisos se leen de la tabla permisos_roles en BD,
 * por lo que no es necesario tocar código para cambiarlos.
 */

/**
 * Retorna el array de permisos del usuario dado su ID.
 * Devuelve false si el usuario no existe o no tiene permisos configurados.
 */
function obtenerPermisos(PDO $pdo, int $id_usuario): array|false
{
    $sql = "SELECT pr.*
            FROM permisos_roles pr
            INNER JOIN usuario u ON u.id_roles = pr.id_rol
            WHERE u.id = :id_usuario
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':id_usuario', $id_usuario, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    // Convertir a booleanos para respuestas JSON limpias
    return array_map(fn($v) => (bool)(int)$v, array_filter(
        $row,
        fn($k) => $k !== 'id_rol',
        ARRAY_FILTER_USE_KEY
    ));
}

/**
 * Verifica si un usuario tiene un permiso específico.
 *
 * @param PDO    $pdo
 * @param int    $id_usuario
 * @param string $permiso  Nombre de columna en permisos_roles, ej: 'finalizar_pqrs'
 */
function tienePermiso(PDO $pdo, int $id_usuario, string $permiso): bool
{
    $permisos = obtenerPermisos($pdo, $id_usuario);
    return $permisos !== false && !empty($permisos[$permiso]);
}
