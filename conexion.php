<?php
$host = 'localhost';
$db = 'arrozgel_pqrs';

$user = 'root';
$pass = '@dminBD2001';

// $user = 'arrozgel_admin_inv_mer';
// $pass = 'Inventario2025ñ';
$charset = 'utf8mb4';
date_default_timezone_set('America/Bogota');


try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=$charset", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    //print_r('Conexion exitosa');
} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}
?>
