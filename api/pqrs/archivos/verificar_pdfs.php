<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

$idPqrs = $_GET['id'] ?? null;

if (!$idPqrs) {
    echo json_encode([
        'cliente' => false,
        'interno' => false
    ]);
    exit;
}

// Obtener documento del cliente
$stmt = $pdo->prepare("
    SELECT c.documento 
    FROM pqrs p
    LEFT JOIN clientes c ON p.id_cliente = c.documento
    WHERE p.id = ?
");
$stmt->execute([$idPqrs]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

$documento = $data['documento'] ?? 'sin_documento';

// Rutas
$pdfCliente = __DIR__ . "/../../../uploads/cartas_pqrs/Carta_Recepcion_PQRS_{$documento}_{$idPqrs}.pdf";
$pdfInterno = __DIR__ . "/../../../uploads/cartas_respuesta_pqrs/Respuesta_PQR_{$idPqrs}.pdf";

echo json_encode([
    'cliente' => file_exists($pdfCliente),
    'interno' => file_exists($pdfInterno)
]);
