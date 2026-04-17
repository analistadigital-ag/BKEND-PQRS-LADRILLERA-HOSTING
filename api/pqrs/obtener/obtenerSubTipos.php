<?php
header('Content-Type: application/json');

require_once '../../cors.php';

require_once '../../../conexion.php';
// require_once '../../../auth.php';

// Verificar si se envió el parámetro tipo_id
if (!isset($_GET['tipo_id']) || empty($_GET['tipo_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Se requiere el parámetro tipo_id'
    ]);
    exit;
}

$tipo_id = $_GET['tipo_id'];

try {
    // Si el tipo es Felicitaciones (id=5), devolvemos un subtipo especial
    if ($tipo_id == 5) {
        $subtipos = [
            ['id' => 21, 'descripcion' => 'Felicitaciones']
        ];
        
        echo json_encode([
            'success' => true,
            'subtipos' => $subtipos
        ]);
        exit;
    }
    
    // Consulta para obtener las subcategorías del tipo seleccionado
    $query = "SELECT id, descripcion FROM subtipo_pqrs WHERE id_tipo_pqrs = :tipo_id ORDER BY descripcion";
    $stmt = $pdo->prepare($query);
    $stmt->bindParam(':tipo_id', $tipo_id, PDO::PARAM_INT);
    $stmt->execute();
    
    $subtipos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'subtipos' => $subtipos
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error al obtener subcategorías: ' . $e->getMessage()
    ]);
}
?>