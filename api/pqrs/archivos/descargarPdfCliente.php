<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

try {
    $idPqrs = $_GET['id'] ?? null;
    
    if (!$idPqrs) {
        throw new Exception('ID de PQRS no proporcionado');
    }
    
    // Buscar la PQRS en la base de datos
    $stmt = $pdo->prepare("
        SELECT p.*, c.documento as documento_cliente 
        FROM pqrs p 
        LEFT JOIN clientes c ON p.id_cliente = c.documento 
        WHERE p.id = ?
    ");
    $stmt->execute([$idPqrs]);
    $pqrs = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$pqrs) {
        throw new Exception('PQRS no encontrada');
    }
    
    // Construir el nombre del archivo según el formato
    $documentoCliente = $pqrs['documento_cliente'] ?? 'sin_documento';
    $nombreArchivo = "Carta_Recepcion_PQRS_{$documentoCliente}_{$idPqrs}.pdf";
    $rutaArchivo = __DIR__ . '/../../../uploads/cartas_pqrs/' . $nombreArchivo;
  
    if (!file_exists($rutaArchivo)) {
        throw new Exception('Archivo PDF no encontrado');
    }
    
    // Configurar headers para descarga
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Content-Length: ' . filesize($rutaArchivo));
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    readfile($rutaArchivo);
    exit;
    
} catch (Exception $e) {
    http_response_code(404);
    echo json_encode([
        'error' => true,
        'message' => $e->getMessage()
    ]);
}
?>