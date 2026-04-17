<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../auth.php';

try {
    $idPqrs = $_GET['id'] ?? null;
    
    if (!$idPqrs) {
        throw new Exception('ID de PQRS no proporcionado');
    }
    
    // Verificar si la PQRS existe
    $stmt = $pdo->prepare("SELECT id FROM pqrs WHERE id = ?");
    $stmt->execute([$idPqrs]);
    $pqrs = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$pqrs) {
        throw new Exception('PQRS no encontrada');
    }
    
    // Construir el nombre del archivo según el formato
    $nombreArchivo = "Respuesta_PQR_{$idPqrs}.pdf";
    $rutaArchivo = __DIR__ . '/../../../uploads/cartas_respuesta_pqrs/' . $nombreArchivo;
    if (!file_exists($rutaArchivo)) {
        throw new Exception('Archivo PDF interno no encontrado');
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