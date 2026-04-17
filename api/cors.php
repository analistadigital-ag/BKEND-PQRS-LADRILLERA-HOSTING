<?php 
//agregue la ip 'http://192.168.0.106:4200' cambiar en un futuro de ser necesario by. iver
header('Content-Type: application/json');
$allowedOrigins = ['http://localhost:4200', 'http://192.168.0.154:4200', 'http://192.168.0.106:4200','https://www.arrozgelvez.com'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins)) {
    header("Access-Control-Allow-Origin: $origin");
}
header('Access-Control-Allow-Methods: POST, GET,PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}
?>
