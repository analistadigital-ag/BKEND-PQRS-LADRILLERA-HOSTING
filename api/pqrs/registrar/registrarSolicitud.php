<?php
require_once '../../cors.php';
require_once '../../../conexion.php';

// Incluir librerías para PDF y correo
require_once __DIR__ . '/../../../vendor/autoload.php';
require_once '../../propiedadesCorreo.php';
require_once '../../../errors.php';

header('Content-Type: application/json');

// Log inicial del request
logMsg("📥 INICIANDO REGISTRO DE PQRS", ['timestamp' => date('Y-m-d H:i:s')]);

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    logMsg("❌ ERROR: No se recibieron datos en el request", ['php_input' => file_get_contents('php://input')]);
    echo json_encode(['success' => false, 'message' => 'No se recibió ningún dato']);
    exit;
}

logMsg("📋 Datos recibidos", ['campos_recibidos' => array_keys($input), 'tipo_solicitud' => $input['tipoSolicitud'] ?? 'N/A']);

$required = ['nombres', 'apellidos', 'tipoDocumento', 'numeroDocumento', 'correo', 'telefono', 'ciudad','direccion', 'tipoSolicitud', 'descripcion'];
$campos_faltantes = [];

foreach ($required as $field) {
    if (empty($input[$field])) {
        $campos_faltantes[] = $field;
    }
}

if (!empty($campos_faltantes)) {
    logMsg("❌ ERROR: Campos obligatorios faltantes", ['campos_faltantes' => $campos_faltantes]);
    echo json_encode(['success' => false, 'message' => "Los siguientes campos son obligatorios: " . implode(', ', $campos_faltantes)]);
    exit;
}

// Función para generar PDF de PQRS usando la plantilla específica
function generarPDFPQRS($datosPQRS, $cliente, $tipoPQRS, $subtipoPQRS = null) {
    try {
        logMsg("🔄 Iniciando generación de PDF para PQRS", ['pqrs_id' => $datosPQRS['id'], 'cliente' => $cliente['nombres']]);
        
        // Directorio para cartas PQRS
        $cartasDir = __DIR__ . '/../../../uploads/cartas_pqrs/';
        if (!file_exists($cartasDir)) {
            logMsg("📁 Creando directorio para cartas PQRS", ['directorio' => $cartasDir]);
            mkdir($cartasDir, 0777, true);
        }
        
        // Plantilla HTML para la carta de PQRS
        $plantillaPath = __DIR__ . '/../../../assets/docs/PLANTILLA_CARTA_RECEPCION_PQR.html';
        
        if (!file_exists($plantillaPath)) {
            logMsg("❌ ERROR: No se encuentra la plantilla HTML", ['ruta' => $plantillaPath]);
            throw new Exception("No se encuentra la plantilla HTML: " . $plantillaPath);
        }
        
        logMsg("📄 Leyendo plantilla HTML", ['ruta' => $plantillaPath]);
        $html = file_get_contents($plantillaPath);
        if ($html === false) {
            logMsg("❌ ERROR: No se pudo leer la plantilla HTML", ['ruta' => $plantillaPath]);
            throw new Exception("No se pudo leer la plantilla HTML");
        }
        
        // Procesar fecha para la plantilla
        $meses = [
            '01' => 'enero', '02' => 'febrero', '03' => 'marzo', '04' => 'abril',
            '05' => 'mayo', '06' => 'junio', '07' => 'julio', '08' => 'agosto',
            '09' => 'septiembre', '10' => 'octubre', '11' => 'noviembre', '12' => 'diciembre'
        ];
        
        $fechaActual = new DateTime();
        $mes = $meses[$fechaActual->format('m')];
        $dia = $fechaActual->format('d');
        $año = $fechaActual->format('Y');
        
        // Formatear fecha para el saludo (ej: 15 de marzo de 2024)
        $fechaCompleta = $dia . ' de ' . $mes . ' de ' . $año;
        
        // Obtener fecha de registro de la PQRS
        $fechaRegistro = new DateTime($datosPQRS['fecha_registro']);
        $diaRegistro = $fechaRegistro->format('d');
        $mesRegistro = $meses[$fechaRegistro->format('m')];
        $añoRegistro = $fechaRegistro->format('Y');
        $fechaRegistroFormateada = $diaRegistro . ' de ' . $mesRegistro . ' de ' . $añoRegistro;
        
        logMsg("📅 Procesando fechas para PDF", [
            'fecha_actual' => $fechaCompleta,
            'fecha_registro' => $fechaRegistroFormateada
        ]);
        
        // Reemplazar placeholders
        $placeholders = [
            '{{mes}}' => $mes,
            '{{dia}}' => $dia,
            '{{año}}' => $año,
            '{{fecha}}' => $fechaCompleta,
            '{{nombre_completo}}' => $cliente['nombres'] . ' ' . $cliente['apellidos'],
            '{{correo}}' => $cliente['correo'],
            '{{ciudad_cliente}}' => $cliente['ciudad'],
            '{{radicado}}' => $datosPQRS['id'],
            '{{fecha_registro}}' => $fechaRegistroFormateada
        ];
        
        foreach ($placeholders as $key => $value) {
            $html = str_replace($key, $value, $html);
        }
        
        // Asegurarnos de que el texto sobre la fecha de registro también se reemplace
        $html = str_replace(
            'registrada con el número <span class="c0 c4" style="font-weight: bold;">N° {{radicado}}</span> el día <span class="c0 c4" style="font-weight: bold;">{{radicado}}</span>',
            'registrada con el número <span class="c0 c4" style="font-weight: bold;">N° ' . $datosPQRS['id'] . '</span> el día <span class="c0 c4" style="font-weight: bold;">' . $fechaRegistroFormateada . '</span>',
            $html
        );
        
        logMsg("🔄 Generando PDF con DOMPDF", ['pqrs_id' => $datosPQRS['id']]);
        
        // Generar PDF
        $dompdf = new Dompdf\Dompdf();
        $options = $dompdf->getOptions();
        $options->set([
            'isRemoteEnabled' => true,
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled' => true,
            'defaultFont' => 'Arial'
        ]);
        $dompdf->setOptions($options);

        $dompdf->loadHtml($html, 'UTF-8');

        $dompdf->setPaper('letter', 'portrait');

        $dompdf->render();


        
        // Guardar archivo
        $nombreSeguro = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $cliente['documento']);
        $pdfFileName = 'Carta_Recepcion_PQRS_' . $nombreSeguro . '_' . $datosPQRS['id'] . '.pdf';
        $pdfFile = $cartasDir . $pdfFileName;
        
        $output = $dompdf->output();
        $bytesWritten = file_put_contents($pdfFile, $output);
        
        if ($bytesWritten === false) {
            logMsg("❌ ERROR: No se pudo guardar el archivo PDF", ['ruta' => $pdfFile]);
            throw new Exception("No se pudo guardar el archivo PDF");
        }
        
        logMsg("✅ PDF generado exitosamente", [
            'archivo' => $pdfFileName,
            'tamaño' => filesize($pdfFile) . ' bytes',
            'ruta' => $pdfFile
        ]);
        
        // URL para acceder al PDF
        $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
        $pdfUrl = $baseUrl . '/backend_pqrs/uploads/cartas_pqrs/' . urlencode($pdfFileName);
        
        logMsg("🌐 URL del PDF generada", ['url' => $pdfUrl]);
        
        return [
            'ruta_fisica' => $pdfFile,
            'nombre_archivo' => $pdfFileName,
            'url' => $pdfUrl
        ];
        
    } catch (Exception $e) {
        logMsg("💥 ERROR CRÍTICO generando PDF PQRS", [
            'mensaje' => $e->getMessage(),
            'pqrs_id' => $datosPQRS['id'] ?? 'N/A',
            'trace' => $e->getTraceAsString()
        ]);
        return null;
    }
}

function enviarCorreoSegunTipo(
    $tipoSolicitud,
    $correo,
    $nombre,
    $pqrsId,
    $pdfPath
    ) {
    switch ($tipoSolicitud) {
        case 4: // SUGERENCIA
            return enviarCorreoSugerencia($correo, $nombre, $pqrsId);

        case 5: // FELICITACIÓN
            return enviarCorreoFelicitacion($correo, $nombre, $pqrsId);

        default: // PQR (Petición / Queja / Reclamo)
            return enviarCorreoPQRS($correo, $nombre, $pqrsId, $pdfPath);
    }
}

function enviarCorreoPQRS($correoCliente, $nombreCliente, $pqrsId, $pdfPath, $pdfUrl = null) {
    global $mail;
    
    try {
        logMsg("📧 Iniciando envío de correo para PQRS", [
            'pqrs_id' => $pqrsId,
            'destinatario' => $correoCliente,
            'nombre' => $nombreCliente
        ]);
        
        $mail->clearAddresses();
        $mail->clearAttachments();
        
        $mail->addAddress($correoCliente, $nombreCliente);
        $mail->Subject = "Confirmación de recepción PQR #{$pqrsId} - Arrocera Gelvez";

    $mail->Body = "
    <html lang='es'>
    <head>
        <meta charset='UTF-8'>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .header { background-color: #f8f9fa; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
            .btn { display: inline-block; padding: 10px 20px; background-color: #007bff; color: white; text-decoration: none; border-radius: 5px; margin: 10px 0; }
            .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>

        <p>Hola <strong>{$nombreCliente}</strong>,</p>

        <p>Hemos recibido tu solicitud (PQR) con el número <strong>#{$pqrsId}</strong>.  
        Adjuntamos la carta de confirmación </p>

        <p>Estamos revisando tu caso y nos pondremos en contacto contigo con una respuesta.  
        Si necesitas comunicarte con nosotros, puedes hacerlo al PBX <strong>3103159298</strong>.</p>

        <p>Gracias por escribirnos y permitirnos mejorar.</p>

        <p>Saludos,<br>
        <strong>Arrocera Gelvez S.A.S.</strong></p>

        <div class='footer'>
            <p>Este correo se generó automáticamente. No necesitas responderlo</p>
        </div>
    </body>
    </html>
    ";

    $mail->AltBody = "Hemos recibido tu PQR #{$pqrsId}. Adjuntamos la carta de confirmación. Gracias por comunicarte con nosotros.";
            // Adjuntar PDF si existe
            if (file_exists($pdfPath)) {
                logMsg("📎 Adjuntando PDF al correo", [
                    'ruta_pdf' => $pdfPath,
                    'tamaño' => filesize($pdfPath) . ' bytes'
                ]);
                $mail->addAttachment($pdfPath, 'Carta_Recepcion_PQR_' . $pqrsId . '.pdf');
            } else {
                logMsg("⚠️ ADVERTENCIA: No se encontró el PDF para adjuntar", ['ruta' => $pdfPath]);
            }
            
            logMsg("🚀 Enviando correo...");
            if (!$mail->send()) {
                logMsg("❌ ERROR al enviar correo PQRS", [
                    'error' => $mail->ErrorInfo,
                    'destinatario' => $correoCliente
                ]);
                return false;
            }
            
            logMsg("✅ Correo enviado exitosamente", [
                'pqrs_id' => $pqrsId,
                'destinatario' => $correoCliente
            ]);
            return true;
            
        } catch (Exception $e) {
            logMsg("💥 ERROR CRÍTICO en envío de correo", [
                'mensaje' => $e->getMessage(),
                'pqrs_id' => $pqrsId,
                'trace' => $e->getTraceAsString()
            ]);
            return false;
        }
}

function enviarCorreoSugerencia($correoCliente, $nombreCliente, $pqrsId) {
    global $mail;

    try {
        $mail->clearAddresses();
        $mail->clearAttachments();

        $mail->addAddress($correoCliente, $nombreCliente);
        $mail->Subject = "Acuse de recibo – Sugerencia";

        $mail->Body = "
        <html lang='es'>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .footer { margin-top: 30px; color: #555; }
            </style>
        </head>
        <body>

            <p>Cordial saludo,</p>

            <p>
                Agradecemos que se haya comunicado con la Empresa <strong>Arrocera Gelvez</strong>
                y nos haya hecho llegar sus <strong>sugerencias</strong> frente a nuestra Control.
            </p>

            <p>
                Tendremos en cuenta sus comentarios para seguir mejorando nuestra atención día a día.
                Aprovechamos para agradecerle por su fidelidad a nuestra marca y por tomarse el tiempo
                de presentarnos oportunidades de mejora frente al servicio recibido.
            </p>

            <p>
                Le informamos que este correo se genera como respuesta automática a su solicitud
                (radicado <strong>#{$pqrsId}</strong>), por lo que solicitamos no responder a este mensaje.
                En caso de tener alguna otra petición, queja, reclamo, sugerencia o felicitación,
                por favor abra un nuevo caso en nuestro formulario de PQRS.
            </p>

            <p>
                Agradecemos su confianza y disposición para permitirnos mejorar continuamente
                nuestros procesos y servicios.
            </p>

            <p class='footer'>
                Cordialmente,<br>
                <strong>Arrocera Gelvez S.A.S</strong>
            </p>

        </body>
        </html>
        ";

        $mail->AltBody =
            "Acuse de recibo – Sugerencia\n\n" .
            "Gracias por comunicarse con Arrocera Gelvez. Su sugerencia ha sido registrada " .
            "bajo el radicado #{$pqrsId}. Este correo es automático, por favor no responder.";

        return $mail->send();

    } catch (Exception $e) {
        logMsg("❌ Error enviando correo de sugerencia", [
            'error' => $e->getMessage(),
            'correo' => $correoCliente
        ]);
        return false;
    }
}

function enviarCorreoFelicitacion($correoCliente, $nombreCliente, $pqrsId) {
    global $mail;

    try {
        $mail->clearAddresses();
        $mail->clearAttachments();

        $mail->addAddress($correoCliente, $nombreCliente);
        $mail->Subject = "Acuse de recibo – Felicitación";

        $mail->Body = "
        <html lang='es'>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .footer { margin-top: 30px; color: #555; }
            </style>
        </head>
        <body>

            <p>Cordial saludo,</p>

            <p>
                Agradecemos que se haya comunicado con la Empresa <strong>Arrocera Gelvez</strong> 
                y nos haya hecho llegar sus <strong>felicitaciones</strong> frente a nuestra Control.
            </p>

            <p>
                Tendremos en cuenta sus comentarios para mantener estas buenas prácticas y para seguir
                mejorando nuestra atención día a día. Aprovechamos para agradecerle por su fidelidad
                a nuestra marca y por tomarse el tiempo de resaltar los aspectos que nos diferencian
                de manera positiva.
            </p>

            <p>
                Le informamos que este correo se genera como respuesta automática a su solicitud
                (radicado <strong>#{$pqrsId}</strong>), por lo que solicitamos no responder a este mensaje.
                En caso de tener alguna otra felicitación, petición, queja, reclamo o sugerencia,
                por favor abra un nuevo caso en nuestro formulario de PQRS.
            </p>

            <p>
                Agradecemos su confianza y disposición para permitirnos mejorar continuamente
                nuestros procesos y servicios.
            </p>

            <p class='footer'>
                Cordialmente,<br>
                <strong>Arrocera Gelvez S.A.S</strong>
            </p>

        </body>
        </html>
        ";

        $mail->AltBody =
            "Acuse de recibo – Felicitación\n\n" .
            "Gracias por comunicarse con Arrocera Gelvez. Su felicitación ha sido registrada " .
            "bajo el radicado #{$pqrsId}. Este correo es automático, por favor no responder.";

        return $mail->send();

    } catch (Exception $e) {
        logMsg("❌ Error enviando correo de felicitación", [
            'error' => $e->getMessage(),
            'correo' => $correoCliente
        ]);
        return false;
    }
}

try {
    logMsg("🔄 Iniciando procesamiento de PQRS");
    
    $doc = intval($input['numeroDocumento']);
    $tipoDoc = intval($input['tipoDocumento']);
    
    logMsg("👤 Datos del cliente recibidos", [
        'documento' => $doc,
        'tipo_documento' => $tipoDoc,
        'nombres' => $input['nombres'],
        'apellidos' => $input['apellidos'],
        'correo' => $input['correo']
    ]);

    // Verificar si el cliente existe
    $stmt = $pdo->prepare("SELECT documento FROM clientes WHERE documento = ?");
    $stmt->execute([$doc]);

    if ($stmt->rowCount() === 0) {
        logMsg("👤 Cliente no existe, creando nuevo registro", ['documento' => $doc]);
        
        $insertCliente = $pdo->prepare("INSERT INTO clientes (documento, id_tipo_documento, nombres, apellidos, correo, telefono, ciudad, departamento, direccion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $insertCliente->execute([
            $doc,
            $tipoDoc,
            $input['nombres'],
            $input['apellidos'],
            $input['correo'],
            $input['telefono'],
            $input['ciudad'],
            $input['departamento'],
            $input['direccion']
        ]);
        
        logMsg("✅ Cliente creado exitosamente", ['documento' => $doc]);
    } else {
        logMsg("👤 Cliente ya existe en la base de datos, actualizando información", ['documento' => $doc]);
        
        // Actualizar la información del cliente existente
        $updateCliente = $pdo->prepare("UPDATE clientes SET 
            id_tipo_documento = ?,
            nombres = ?,
            apellidos = ?,
            correo = ?,
            telefono = ?,
            ciudad = ?,
            departamento = ?,
            direccion = ?
            WHERE documento = ?");
        
        $updateCliente->execute([
            $tipoDoc,
            $input['nombres'],
            $input['apellidos'],
            $input['correo'],
            $input['telefono'],
            $input['ciudad'],
            $input['departamento'],
            $input['direccion'],
            $doc
        ]);
        
        logMsg("✅ Información del cliente actualizada exitosamente", ['documento' => $doc]);
    }

    // Manejo de archivos múltiples
    $archivosIds = [];
    if (!empty($input['archivos']) && is_array($input['archivos'])) {
        logMsg("📁 Procesando archivos adjuntos", [
            'cantidad' => count($input['archivos'])
        ]);
        
        foreach ($input['archivos'] as $archivoData) {
            if (empty($archivoData['base64'])) continue;
            
            $clienteNombre = str_replace(' ', '_', $input['nombres'] . '_' . $input['apellidos']);
            $docCliente = $input['numeroDocumento'];

            $fecha = date('d-m-Y');
            $uniqueId = uniqid();
            $info = pathinfo($archivoData['nombre']);
            $extension = isset($info['extension']) ? '.' . $info['extension'] : '';

            $archivoNombreBase = $clienteNombre . '_' . $docCliente . '_' . $fecha . '_' . $uniqueId;
            $archivoNombre = $archivoNombreBase . $extension;

            $uploadDir = '../../../uploads/';

            if (!is_dir($uploadDir)) {
                logMsg("📁 Creando directorio uploads", ['directorio' => $uploadDir]);
                mkdir($uploadDir, 0777, true);
            }

            $archivoUrl = $uploadDir . $archivoNombre;

            if (strpos($archivoData['base64'], ',') !== false) {
                $base64Data = explode(',', $archivoData['base64'])[1];
            } else {
                $base64Data = $archivoData['base64'];
            }

            $fileData = base64_decode($base64Data);

            if ($fileData !== false && file_put_contents($archivoUrl, $fileData)) {
                $stmtArchivo = $pdo->prepare("INSERT INTO archivos (nombre, url) VALUES (?, ?)");
                $urlParaBD = 'uploads/' . $archivoNombre;
                $stmtArchivo->execute([$archivoNombre, $urlParaBD]);
                $idArchivo = $pdo->lastInsertId();
                
                $archivosIds[] = $idArchivo;
                
                logMsg("✅ Archivo guardado exitosamente", [
                    'id_archivo' => $idArchivo,
                    'nombre' => $archivoNombre,
                    'ruta' => $urlParaBD
                ]);
            } else {
                logMsg("⚠️ ADVERTENCIA: No se pudo guardar el archivo adjunto", ['nombre' => $archivoData['nombre']]);
            }
        }
    } else {
        logMsg("ℹ️ No hay archivos adjuntos para procesar");
    }

    // Validaciones para PQRS
    $idTipo = intval($input['tipoSolicitud']);
    $idSubtipo = !empty($input['subcategoria']) ? intval($input['subcategoria']) : null;
    $descripcion = $input['descripcion'];
    $idEstado = 1;
    $idResponsable = 2001;

    $stmtResponsable = $pdo->prepare("SELECT id, nombre FROM usuario WHERE id = ?");
    $stmtResponsable->execute([$idResponsable]);
        
    if ($stmtResponsable->rowCount() > 0) {
    $responsableData = $stmtResponsable->fetch(PDO::FETCH_ASSOC);
    $nombreResponsable = $responsableData['nombre'];

    logMsg("👤 Responsable asignado", [
        'id' => $idResponsable,
        'nombre' => $nombreResponsable
    ]);
    } else {
        logMsg("❌ ERROR: Responsable no encontrado", ['id' => $idResponsable]);
        echo json_encode(['success' => false, 'message' => 'Responsable no válido']);
        exit;
    }
    
    logMsg("📝 Datos de la PQRS", [
        'tipo_solicitud' => $idTipo,
        'subtipo' => $idSubtipo,
        'descripcion_longitud' => strlen($descripcion) . ' caracteres'
    ]);

    // Verificar que el tipo de PQRS exista
    $checkTipo = $pdo->prepare("SELECT id, nombre FROM tipo_pqrs WHERE id = ?");
    $checkTipo->execute([$idTipo]);
    
    if ($checkTipo->rowCount() === 0) {
        logMsg("❌ ERROR: Tipo de PQRS inválido", ['id_tipo' => $idTipo]);
        echo json_encode(['success' => false, 'message' => 'Tipo de PQRS inválido']);
        exit;
    }
    
    $tipoData = $checkTipo->fetch(PDO::FETCH_ASSOC);
    $nombreTipoPQRS = $tipoData['nombre'];
    
    logMsg("✅ Tipo de PQRS validado", ['id' => $idTipo, 'nombre' => $nombreTipoPQRS]);

    // Validación del subtipo
    $nombreSubtipoPQRS = null;
    if ($idSubtipo !== null) {
        $checkSubtipo = $pdo->prepare("SELECT id, descripcion FROM subtipo_pqrs WHERE id = ?");
        $checkSubtipo->execute([$idSubtipo]);
        
        if ($checkSubtipo->rowCount() > 0) {
            $subtipoData = $checkSubtipo->fetch(PDO::FETCH_ASSOC);
            $nombreSubtipoPQRS = $subtipoData['descripcion'];
            logMsg("✅ Subtipo de PQRS validado", ['id' => $idSubtipo, 'descripcion' => $nombreSubtipoPQRS]);
        } else {
            logMsg("⚠️ ADVERTENCIA: Subtipo de PQRS no encontrado", ['id_subtipo' => $idSubtipo]);
        }
    } else {
        logMsg("ℹ️ No se proporcionó subtipo para la PQRS");
    }

    // Insertar la PQRS
    logMsg("💾 Insertando PQRS en la base de datos...");
    
    $insertPQRS = $pdo->prepare("INSERT INTO pqrs (id_responsable, nombre_responsable,id_cliente, id_tipo_pqrs, id_subtipo, id_estado, motivo, fecha_registro) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
    
    $insertPQRS->execute([
        $idResponsable,
        $nombreResponsable,
        $doc,
        $idTipo,
        $idSubtipo,
        $idEstado,
        $descripcion
    ]);

    $pqrsId = $pdo->lastInsertId();
    
    logMsg("✅ PQRS registrada exitosamente", [
        'id_pqrs' => $pqrsId,
        'cliente' => $doc,
        'tipo' => $idTipo,
        'subtipo' => $idSubtipo
    ]);

    $stmtSeguimientoCreado = $pdo->prepare("
        INSERT INTO seguimiento_pqrs
        (id_pqrs, id_usuario, accion, estado_nuevo, responsable_nuevo)
        VALUES (:pqrs, 2001, 'CREADO', :estado, 2001)
    ");

    $stmtSeguimientoCreado->execute([
        'pqrs'   => $pqrsId,
        'estado' => $idEstado
    ]);

    // 📌 Seguimiento: ASIGNADO a Control (2001)
    $stmtSeguimientoAsignado = $pdo->prepare("
        INSERT INTO seguimiento_pqrs
        (id_pqrs, id_usuario, accion, estado_nuevo, responsable_nuevo)
        VALUES (:pqrs, 2001, 'ASIGNADO', :estado, 2001)
    ");
    
    $stmtSeguimientoAsignado->execute([
        'pqrs' => $pqrsId,
        'estado' => $idEstado
    ]);

    // Crear relaciones PQRS-Archivos si hay archivos
    if (!empty($archivosIds)) {
        $stmtRelacion = $pdo->prepare("INSERT INTO pqrs_archivos (id_pqrs, id_archivo) VALUES (?, ?)");
        foreach ($archivosIds as $idArchivo) {
            $stmtRelacion->execute([$pqrsId, $idArchivo]);
        }
        logMsg("📎 Archivos relacionados con PQRS", [
            'pqrs_id' => $pqrsId,
            'cantidad_archivos' => count($archivosIds)
        ]);
    }

    // Obtener datos del cliente para el PDF
    $stmtCliente = $pdo->prepare("SELECT * FROM clientes WHERE documento = ?");
    $stmtCliente->execute([$doc]);
    $clienteData = $stmtCliente->fetch(PDO::FETCH_ASSOC);
    
    if (!$clienteData) {
        logMsg("⚠️ ADVERTENCIA: Cliente no encontrado después de registro/actualización", ['documento' => $doc]);
        $clienteData = [
            'documento' => $doc,
            'nombres' => $input['nombres'],
            'apellidos' => $input['apellidos'],
            'correo' => $input['correo'],
            'telefono' => $input['telefono'],
            'ciudad' => $input['ciudad'],
            'direccion' => $input['direccion'] ?? ''
        ];
    } else {
        logMsg("👤 Datos del cliente recuperados para PDF", ['documento' => $doc]);
    }
    
    // Obtener fecha de registro de la PQRS
    $stmtFecha = $pdo->prepare("SELECT fecha_registro FROM pqrs WHERE id = ?");
    $stmtFecha->execute([$pqrsId]);
    $fechaRegistro = $stmtFecha->fetchColumn();
    
    logMsg("📅 Fecha de registro obtenida", ['fecha' => $fechaRegistro]);

    // Preparar datos para el PDF
    $datosCliente = [
        'documento' => $doc,
        'nombres' => $clienteData['nombres'],
        'apellidos' => $clienteData['apellidos'],
        'correo' => $clienteData['correo'],
        'telefono' => $clienteData['telefono'],
        'ciudad' => $clienteData['ciudad'],
        'direccion' => $clienteData['direccion'] ?? ''
    ];
    
    $datosPQRS = [
        'id' => $pqrsId,
        'descripcion' => $descripcion,
        'fecha_registro' => $fechaRegistro
    ];

    // Generar PDF de la PQRS usando la plantilla específica
    logMsg("🔄 Iniciando generación de PDF...");
    $pdfInfo = generarPDFPQRS($datosPQRS, $datosCliente, $nombreTipoPQRS, $nombreSubtipoPQRS);
    
    if ($pdfInfo !== null) {
        logMsg("✅ PDF generado exitosamente", [
            'archivo' => $pdfInfo['nombre_archivo'],
            'ruta' => $pdfInfo['ruta_fisica'],
            'url' => $pdfInfo['url']
        ]);
    } else {
        logMsg("❌ ERROR: No se pudo generar el PDF");
    }
    
    // Enviar correo con el PDF adjunto
    $correoEnviado = false;
    if ($pdfInfo !== null && !empty($input['correo'])) {
        $nombreCliente = $input['nombres'] . ' ' . $input['apellidos'];
        logMsg("📧 Preparando envío de correo...", ['destinatario' => $input['correo']]);
        $correoEnviado = enviarCorreoSegunTipo(
            $idTipo,           
            $input['correo'],          
            $nombreCliente,            
            $pqrsId,                   
            $pdfInfo['ruta_fisica']    
        );
    } else {
        if (empty($input['correo'])) {
            logMsg("⚠️ No se enviará correo: dirección de correo no proporcionada");
        } else if ($pdfInfo === null) {
            logMsg("⚠️ No se enviará correo: PDF no generado");
        }
    }

    logMsg("🎉 PROCESO COMPLETADO EXITOSAMENTE", [
        'pqrs_id' => $pqrsId,
        'pdf_generado' => ($pdfInfo !== null),
        'correo_enviado' => $correoEnviado,
        'archivos_subidos' => count($archivosIds),
        'tiempo_total' => microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"] . ' segundos'
    ]);

    echo json_encode([
        'success' => true, 
        'message' => 'PQRS registrada correctamente' . ($correoEnviado ? ' y correo enviado' : ''),
        'id' => $pqrsId,
        'radicado' => $pqrsId,
        'subtipo_usado' => $idSubtipo,
        'pdf_generado' => ($pdfInfo !== null),
        'correo_enviado' => $correoEnviado,
        'archivos_subidos' => count($archivosIds),
        'pdf_url' => $pdfInfo['url'] ?? null,
        'pdf_nombre' => $pdfInfo['nombre_archivo'] ?? null
    ]);

} catch (PDOException $e) {
    logMsg("💥 ERROR CRÍTICO de base de datos", [
        'mensaje' => $e->getMessage(),
        'codigo' => $e->getCode(),
        'query' => $e->queryString ?? 'N/A',
        'trace' => $e->getTraceAsString()
    ]);
    
    echo json_encode([
        'success' => false, 
        'message' => 'Error en la base de datos: ' . $e->getMessage(),
        'details' => [
            'tipo' => $idTipo ?? 'N/A',
            'subtipo' => $idSubtipo ?? 'NULL',
            'cliente' => $doc ?? 'N/A'
        ]
    ]);
} catch (Exception $e) {
    logMsg("💥 ERROR CRÍTICO general", [
        'mensaje' => $e->getMessage(),
        'tipo' => get_class($e),
        'trace' => $e->getTraceAsString()
    ]);
    
    echo json_encode([
        'success' => false,
        'message' => 'Error general: ' . $e->getMessage()
    ]);
}