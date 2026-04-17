<?php
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../errors.php';
header('Content-Type: application/json');

// Configuración de la carpeta de uploads
$uploadDir = __DIR__ . '/../../../uploads/soporte/';

if (!file_exists($uploadDir)) {
    logMsg("📁 Creando directorio para soporte PQRS", ['directorio' => $uploadDir]);
    mkdir($uploadDir, 0777, true);
}

// Verificar si es una petición con archivos (FormData)
$esFormData = !empty($_POST);

if ($esFormData) {
    $id_pqrs = $_POST['id_pqrs'] ?? null;
    $estado  = $_POST['estado'] ?? null;
    $obs     = trim($_POST['observacion'] ?? '');
    $idUser  = $_POST['id_usuario'] ?? null;

    // archivos a eliminar
    $archivos_eliminar = [];
    if (!empty($_POST['archivos_eliminar'])) {
        $archivos_eliminar = is_array($_POST['archivos_eliminar'])
            ? $_POST['archivos_eliminar']
            : explode(',', $_POST['archivos_eliminar']);
    }
} else {
    $data = json_decode(file_get_contents("php://input"), true);

    $id_pqrs = $data['id_pqrs'] ?? null;
    $estado  = $data['estado'] ?? null;
    $obs     = trim($data['observacion'] ?? '');
    $idUser  = $data['id_usuario'] ?? null;
    $archivos_eliminar = $data['archivos_eliminar'] ?? [];
}

if ($id_pqrs === null || $estado === null || $idUser === null) {
  echo json_encode([
    'success' => false,
    'message' => 'Datos incompletos. Se requiere: id_pqrs, estado, id_usuario'
  ]);
  exit;
}

if (!in_array((int)$estado, [0, 1])) {
  echo json_encode([
    'success' => false,
    'message' => 'Estado inválido. Debe ser 0 (rechazar) o 1 (confirmar)'
  ]);
  exit;
}

$pdo->beginTransaction();

try {
  // Si hay archivos a eliminar, procesarlos primero
  if (!empty($archivos_eliminar) && is_array($archivos_eliminar)) {
      foreach ($archivos_eliminar as $archivoId) {
          $archivoId = (int)$archivoId;
          if ($archivoId > 0) {
              // Obtener información del archivo
              $stmtArchivo = $pdo->prepare("
                  SELECT a.url, a.nombre 
                  FROM archivos a
                  INNER JOIN pqrs_archivos pa ON a.id = pa.id_archivo
                  WHERE a.id = :id AND pa.id_pqrs = :id_pqrs
              ");
              $stmtArchivo->execute(['id' => $archivoId, 'id_pqrs' => $id_pqrs]);
              $archivo = $stmtArchivo->fetch(PDO::FETCH_ASSOC);
              
              if ($archivo) {
                  // Eliminar de pqrs_archivos
                  $stmtEliminarRelacion = $pdo->prepare("
                      DELETE FROM pqrs_archivos 
                      WHERE id_archivo = :id AND id_pqrs = :id_pqrs
                  ");
                  $stmtEliminarRelacion->execute(['id' => $archivoId, 'id_pqrs' => $id_pqrs]);
                  
                  // Eliminar de archivos
                  $stmtEliminarArchivo = $pdo->prepare("
                      DELETE FROM archivos WHERE id = :id
                  ");
                  $stmtEliminarArchivo->execute(['id' => $archivoId]);
                  
                  // Eliminar archivo físico
                  $rutaArchivo = __DIR__ . '/../../../' . $archivo['url'];
                  if (file_exists($rutaArchivo)) {
                      unlink($rutaArchivo);
                  }
              }
          }
      }
  }

  if ((int)$estado === 0) {
    // Lógica de rechazo (sin cambios)
    if (empty($obs)) {
      throw new Exception('La observación es obligatoria al rechazar');
    }

    $stmtGet = $pdo->prepare("
      SELECT id_responsable, id_estado 
      FROM pqrs 
      WHERE id = :id
    ");
    $stmtGet->execute(['id' => $id_pqrs]);
    $pqrsActual = $stmtGet->fetch(PDO::FETCH_ASSOC);
    
    if (!$pqrsActual) {
      throw new Exception('No se encontró el PQRS especificado');
    }

    $responsableAnterior = $pqrsActual['id_responsable'];
    $estadoAnterior = $pqrsActual['id_estado'];

    $stmt = $pdo->prepare("
      UPDATE pqrs 
      SET asignacion_confirmada = 0,
          motivo_rechazo_asignacion = :obs,
          fecha_validacion_asignacion = NOW(),
          id_responsable = 13001,
          id_estado = 3 -- Estado: RECHAZADO (id 3 en tabla estados)
      WHERE id = :id
    ");
    $stmt->execute([
      'id' => $id_pqrs,
      'obs' => $obs
    ]);

    $stmtObs = $pdo->prepare("
      INSERT INTO observaciones 
      (id_pqrs, observacion, id_usuario, fecha_registro) 
      VALUES (:pqrs, :obs, :user, NOW())
    ");
    $stmtObs->execute([
      'pqrs' => $id_pqrs,
      'obs'  => $obs,
      'user' => $idUser
    ]);

    $stmtSeg = $pdo->prepare("
      INSERT INTO seguimiento_pqrs 
      (id_pqrs, id_usuario, accion, estado_anterior, estado_nuevo, 
       responsable_anterior, responsable_nuevo, observacion, fecha_evento) 
      VALUES (:pqrs, :user, 'RECHAZADO', :estado_ant, :estado_nuevo, 
              :resp_ant, :resp_nuevo, :obs, NOW())
    ");
    $stmtSeg->execute([
      'pqrs' => $id_pqrs,
      'user' => $idUser,
      'estado_ant' => $estadoAnterior,
      'estado_nuevo' => 3, // RECHAZADO
      'resp_ant' => $responsableAnterior,
      'resp_nuevo' => 13001, // GESTION CALIDAD
      'obs'  => $obs
    ]);
  }

  if ((int)$estado === 1) {
    if (empty($obs)) {
      throw new Exception('La respuesta del cliente es obligatoria al confirmar');
    }

    $respuesta = mb_substr($obs, 0, 800);
    $observacionBase = "Respuesta a cliente: " . $respuesta;
    
    // Procesar archivos si los hay
    $archivosSubidos = [];
    if (
    !empty($_FILES['archivos']) &&
    is_array($_FILES['archivos']['tmp_name']) &&
    count($_FILES['archivos']['tmp_name']) > 0
    ) {
      // Obtener fecha actual en formato ddmmyyyy
      $numeroArchivo = 1;
      
      foreach ($_FILES['archivos']['tmp_name'] as $index => $tmpName) {
        if ($_FILES['archivos']['error'][$index] !== UPLOAD_ERR_OK) {
          continue;
        }
        
        $nombreOriginal = basename($_FILES['archivos']['name'][$index]);
        $extension = pathinfo($nombreOriginal, PATHINFO_EXTENSION);
        $extension = strtolower($extension);
        
        // Generar nombre según formato: adjunto_idpqrs_numeroarchivo_fecha_idusuario.ext
        $nuevoNombre = "adjunto_{$id_pqrs}_{$numeroArchivo}_{$idUser}.{$extension}";
        $rutaCompleta = $uploadDir . $nuevoNombre;
        
        // Validar que no exista un archivo con el mismo nombre
        $contador = 1;
        while (file_exists($rutaCompleta)) {
          $nuevoNombre = "adjunto_{$id_pqrs}_{$numeroArchivo}_{$idUser}_{$contador}.{$extension}";
          $rutaCompleta = $uploadDir . $nuevoNombre;
          $contador++;
        }
        
        // Validar tipo de archivo
        $tipoPermitido = [
          'application/pdf',
          'image/jpeg',
          'image/png',
          'image/gif',
          'application/msword',
          'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
          'application/vnd.ms-excel',
          'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        ];
        
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $tmpName);
        finfo_close($finfo);
        
        if (!in_array($mimeType, $tipoPermitido)) {
          continue;
        }
        
        // Validar tamaño (10MB máximo)
        if ($_FILES['archivos']['size'][$index] > 10 * 1024 * 1024) {
          continue;
        }
        
        if (file_exists($rutaCompleta)) {
            unlink($rutaCompleta);
        }
        
        // Mover el archivo
        if (move_uploaded_file($tmpName, $rutaCompleta)) {
            $stmtArchivo = $pdo->prepare("
                INSERT INTO archivos (nombre, url) 
                VALUES (:nombre, :url)
            ");

            $rutaRelativa = 'uploads/soporte/' . $nuevoNombre;
            
            $stmtArchivo->execute([
                'nombre' => $nuevoNombre,
                'url' => $rutaRelativa,
            ]);

            $id_archivo = $pdo->lastInsertId();

            $stmtPqrsArchivo = $pdo->prepare("
                INSERT INTO pqrs_archivos (id_pqrs, id_archivo) 
                VALUES (:id_pqrs, :id_archivo)
            ");

            $stmtPqrsArchivo->execute([
                'id_pqrs' => $id_pqrs,
                'id_archivo' => $id_archivo
            ]);

            $archivosSubidos[] = [
                'original' => $nombreOriginal,
                'guardado' => $nuevoNombre,
            ];

            $numeroArchivo++;
        }
      }
    }

    // Actualizar el PQRS
    $stmt = $pdo->prepare("
      UPDATE pqrs 
      SET asignacion_confirmada = 1,
          respuesta_cliente = :respuesta,
          fecha_confirmacion_asignacion = NOW(),
          id_estado = 4 -- Estado: CONFIRMADO (id 4 en tabla estados)
      WHERE id = :id
    ");
    $stmt->execute([
      'respuesta' => $respuesta,
      'id' => $id_pqrs
    ]);

    // Registrar observación con mención de archivos si los hay
    $observacionConArchivos = $observacionBase;
    if (!empty($archivosSubidos)) {
      $cantidadArchivos = count($archivosSubidos);
      $fechaActual = date('d/m/Y H:i');
      $observacionConArchivos .= " - Se adjuntaron {$cantidadArchivos} archivo(s) - {$fechaActual}";
    }

    $stmtObs = $pdo->prepare("
      INSERT INTO observaciones 
      (id_pqrs, observacion, id_usuario, fecha_registro) 
      VALUES (:pqrs, :obs, :user, NOW())
    ");
    $stmtObs->execute([
      'pqrs' => $id_pqrs,
      'obs'  => $observacionConArchivos,
      'user' => $idUser
    ]);

    $stmtSeg = $pdo->prepare("
      INSERT INTO seguimiento_pqrs 
      (id_pqrs, id_usuario, accion, observacion, fecha_evento) 
      VALUES (:pqrs, :user, 'CONFIRMADO', :obs, NOW())
    ");
    $stmtSeg->execute([
      'pqrs' => $id_pqrs,
      'user' => $idUser,
      'obs'  => $observacionConArchivos
    ]);
  }

  $pdo->commit();

  $mensaje = (int)$estado === 1
    ? 'Asignación confirmada correctamente' . (!empty($archivosSubidos) ? ' con ' . count($archivosSubidos) . ' archivo(s)' : '')
    : 'Asignación rechazada. El PQRS ha vuelto a Gestión Calidad para reasignación';

  echo json_encode([
    'success' => true,
    'message' => $mensaje,
    'archivos_subidos' => $archivosSubidos ?? [],
    'archivos_eliminados' => count($archivos_eliminar ?? [])
  ]);

} catch (PDOException $e) {
  $pdo->rollBack();
  
  echo json_encode([
    'success' => false,
    'message' => 'Error de base de datos: ' . $e->getMessage()
  ]);
  
} catch (Exception $e) {
  $pdo->rollBack();
  
  echo json_encode([
    'success' => false,
    'message' => $e->getMessage()
  ]);
}