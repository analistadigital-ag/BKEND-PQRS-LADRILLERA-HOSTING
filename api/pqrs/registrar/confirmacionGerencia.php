<?php
// ============================================
// 🔧 CONFIGURACIÓN DE ERRORES Y LOGGING
// ============================================
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ini_set('log_errors', 1);
// ini_set('error_log', __DIR__ . '/../../../logs/php_errors.log');
require_once '../../cors.php';
require_once '../../../conexion.php';
require_once '../../../errors.php';
require_once __DIR__ . '/../../../vendor/autoload.php';
require_once '../../propiedadesCorreo.php';

use Dompdf\Dompdf;
use PHPMailer\PHPMailer\PHPMailer;


//Funcion para buscar los adjuntos disponibles de la pqrs


function buscarArchivosAdjuntos($id_pqrs) {
    $rutaBase = __DIR__ . '/../../../uploads/soporte/';
    $patron = "adjunto_{$id_pqrs}_*";
    $archivos = [];
    
    logMsg("🔍 Buscando archivos adjuntos", [
        'ruta' => $rutaBase,
        'patron' => $patron
    ]);
    
    // Verificar si la carpeta existe
    if (!is_dir($rutaBase)) {
        logMsg("⚠️ La carpeta de soporte no existe", ['ruta' => $rutaBase]);
        return $archivos;
    }
    
    // Buscar archivos que coincidan con el patrón
    $files = glob($rutaBase . $patron);
    
    foreach ($files as $file) {
        if (is_file($file)) {
            $archivos[] = [
                'ruta' => $file,
                'nombre' => basename($file),
                'tamano' => filesize($file)
            ];
        }
    }
    
    logMsg("📎 Archivos encontrados", [
        'total' => count($archivos),
        'archivos' => array_column($archivos, 'nombre')
    ]);
    
    return $archivos;
}
/* ======================================================
   🚀 INICIALIZAR CORREO
====================================================== */
function inicializarCorreo() {
    try {
        logMsg("🔄 Iniciando configuración de PHPMailer");
        
        $mail = new PHPMailer(true);
        
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'auxdigital.ag@gmail.com';
        $mail->Password   = 'ocfr hogb xkih pzsi';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->Timeout    = 60;
        $mail->CharSet    = 'UTF-8';
        $mail->Encoding   = 'base64';
        
        $mail->setFrom('auxdigital.ag@gmail.com', 'Arrocera Gelvez - Gerencia');
        
        // DEBUG ACTIVADO
        // $mail->SMTPDebug = 2;
        // $mail->Debugoutput = function($str, $level) {
        //     logMsg("[PHPMailer DEBUG-$level]", ['mensaje' => trim($str)]);
        // };
        
        logMsg("✅ PHPMailer inicializado");
        return $mail;
        
    } catch (Exception $e) {
        logMsg("❌ ERROR al inicializar PHPMailer", ['error' => $e->getMessage()]);
        return null;
    }
}

/* ======================================================
   🚀 INICIO
====================================================== */
logMsg("═══════════════════════════════════════════════════════");
logMsg("🔥 ENDPOINT EJECUTADO", [
    'archivo' => basename(__FILE__),
    'metodo' => $_SERVER['REQUEST_METHOD'] ?? 'N/A',
    'hora' => date('Y-m-d H:i:s')
]);

/* ======================================================
   📥 LEER INPUT
====================================================== */
$rawInput = file_get_contents("php://input");
logMsg("📥 INPUT RECIBIDO", ['longitud' => strlen($rawInput), 'contenido' => $rawInput]);

if (empty($rawInput)) {
    logMsg("❌ Input vacío");
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'No se recibieron datos']);
    exit;
}

$data = json_decode($rawInput, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    logMsg("❌ JSON inválido", ['error' => json_last_error_msg()]);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'JSON inválido']);
    exit;
}

logMsg("✅ JSON decodificado", ['keys' => array_keys($data)]);

/* ======================================================
   📋 VALIDAR DATOS
====================================================== */
$id_pqrs = $data['id_pqrs'] ?? null;
$estado  = $data['estado'] ?? null;
$obs     = trim($data['observacion'] ?? '');
$idUser  = $data['id_usuario'] ?? null;

logMsg("📋 DATOS EXTRAÍDOS", [
    'id_pqrs' => $id_pqrs,
    'estado' => $estado,
    'obs_length' => strlen($obs),
    'idUser' => $idUser
]);

if ($id_pqrs === null || $estado === null) {
    logMsg("❌ Datos incompletos");
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit;
}

/* ======================================================
   🔐 TRANSACCIÓN
====================================================== */
try {
    $pdo->beginTransaction();
    logMsg("🔐 TRANSACCIÓN INICIADA", ['pqrs_id' => $id_pqrs]);

    /* RECHAZO */
    if ((int)$estado === 0) {
        logMsg("🔴 PROCESANDO RECHAZO");
        
        if ($obs === '') {
            throw new Exception('La observación es obligatoria para el rechazo');
        }

        $updateStmt = $pdo->prepare("UPDATE pqrs SET asignacion_confirmada = 0 WHERE id = ?");
        $updateStmt->execute([$id_pqrs]);
        logMsg("✅ PQRS rechazada", ['rows' => $updateStmt->rowCount()]);

        $obsStmt = $pdo->prepare("INSERT INTO observaciones (id_pqrs, observacion, id_usuario, fecha_registro) VALUES (?, ?, ?, NOW())");
        $obsStmt->execute([$id_pqrs, $obs, $idUser]);
        logMsg("✅ Observación registrada");

        $pdo->commit();
        logMsg("✅ RECHAZO COMPLETADO");
        
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'PQRS rechazada']);
        exit;
    }

    /* Correcion */
    if ((int)$estado === 6) {
        logMsg("⚡ PROCESANDO CORRECCIÓN (ESTADO 6)");
        
        // Validar que la observación sea obligatoria
        if ($obs === '') {
            throw new Exception('La observación es obligatoria para enviar a corrección');
        }

        $obsBase = "Correccion: " . $obs;

        // 1. Actualizar PQRS: estado=6 (CORRECCIÓN), asignacion_confirmada=NULL
        $updateStmt = $pdo->prepare("UPDATE pqrs 
                                     SET id_estado = 6, 
                                         asignacion_confirmada = NULL                                         
                                     WHERE id = ?");
        $updateStmt->execute([$id_pqrs]);
        logMsg("✅ PQRS enviada a corrección", ['rows' => $updateStmt->rowCount()]);

        // 2. Registrar observación obligatoria del gerente
        $obsStmt = $pdo->prepare("INSERT INTO observaciones 
                                 (id_pqrs, observacion, id_usuario, fecha_registro) 
                                 VALUES (?, ?, ?, NOW())");
        $obsStmt->execute([$id_pqrs, $obsBase, $idUser]);
        logMsg("✅ Observación de corrección registrada");

        $pdo->commit();
        logMsg("✅ CORRECCIÓN COMPLETADA (ESTADO 6)");
        
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'PQRS enviada a corrección']);
        exit;
    }
    /* ✅ CONFIRMACIÓN */
    if ((int)$estado === 1) {
        logMsg("🟢 PROCESANDO CONFIRMACIÓN");
        
        if ($obs === '') {
            throw new Exception('La respuesta es obligatoria');
        }

        // 1️⃣ ACTUALIZAR PQRS
        logMsg("💾 Actualizando PQRS...");
        $updateStmt = $pdo->prepare("UPDATE pqrs SET asignacion_confirmada = 1, respuesta_cliente = ?, id_estado = 5 WHERE id = ?");
        $updateStmt->execute([$obs, $id_pqrs]);
        logMsg("✅ PQRS actualizada", ['rows' => $updateStmt->rowCount()]);

        // 2️⃣ OBTENER DATOS
        logMsg("👤 Obteniendo datos del cliente...");
        $stmt = $pdo->prepare("
            SELECT p.id, p.respuesta_cliente, p.fecha_registro,
                   c.nombres, c.apellidos, c.correo, c.ciudad, c.documento
            FROM pqrs p
            JOIN clientes c ON p.id_cliente = c.documento
            WHERE p.id = ?
        ");
        $stmt->execute([$id_pqrs]);
        $info = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$info) {
            throw new Exception("No se encontró cliente para PQRS #{$id_pqrs}");
        }

        logMsg("✅ Cliente encontrado", [
            'doc' => $info['documento'],
            'correo' => $info['correo'],
            'nombre' => $info['nombres'] . ' ' . $info['apellidos']
        ]);

        // 3️⃣ GENERAR PDF
        logMsg("📄 Generando PDF...");
        
        $plantillaPath = __DIR__ . '/../../../assets/docs/PLANTILLA_CARTA_RESPUESTA_PQR.html';
        if (!file_exists($plantillaPath)) {
            throw new Exception("Plantilla no encontrada: $plantillaPath");
        }

        $html = file_get_contents($plantillaPath);
        if ($html === false) {
            throw new Exception("No se pudo leer la plantilla");
        }

        logMsg("✅ Plantilla leída", ['size' => strlen($html)]);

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
        $fechaRegistro = new DateTime($info['fecha_registro']);
        $diaRegistro = $fechaRegistro->format('d');
        $mesRegistro = $meses[$fechaRegistro->format('m')];
        $añoRegistro = $fechaRegistro->format('Y');
        $fechaRegistroFormateada = $diaRegistro . ' de ' . $mesRegistro . ' de ' . $añoRegistro;
        
        logMsg("📅 Procesando fechas para PDF", [
            'fecha_actual' => $fechaCompleta,
            'fecha_registro' => $fechaRegistroFormateada
        ]);
        
        // Reemplazar placeholders
        // $placeholders = [
        //     '{{mes}}' => $mes,
        //     '{{dia}}' => $dia,
        //     '{{año}}' => $año,
        //     '{{fecha}}' => $fechaCompleta,
        //     '{{nombre_completo}}' => $cliente['nombres'] . ' ' . $cliente['apellidos'],
        //     '{{correo}}' => $cliente['correo'],
        //     '{{ciudad_cliente}}' => $cliente['ciudad'],
        //     '{{radicado}}' => $datosPQRS['id'],
        //     '{{fecha_registro}}' => $fechaRegistroFormateada
        // ];

        // Reemplazos
        $reemplazos = [
            '{{mes}}' => $mes,
            '{{dia}}' => $dia,
            '{{año}}' => $año,
            '{{fecha}}' => $fechaCompleta,
            '{{nombre_completo}}'   => $info['nombres'] . ' ' . $info['apellidos'],
            '{{correo}}'            => $info['correo'],
            '{{ciudad_cliente}}'    => $info['ciudad'],
            '{{radicado}}'          => $info['id'],
            '{{respuesta_cliente}}' => nl2br(htmlspecialchars($info['respuesta_cliente'])),
            '{{fecha_radicacion}}' => $fechaRegistroFormateada
        ];

        foreach ($reemplazos as $k => $v) {
            $html = str_replace($k, $v, $html);
        }

        logMsg("✅ Placeholders reemplazados");

        // Generar PDF
        $dompdf = new Dompdf();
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

        logMsg("✅ PDF renderizado");

        // Guardar
        $dir = __DIR__ . '/../../../uploads/cartas_respuesta_pqrs/';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
            logMsg("📁 Directorio creado");
        }

        $rutaPDF = $dir . 'Respuesta_PQR_' . $info['id'] . '.pdf';
        $bytes = file_put_contents($rutaPDF, $dompdf->output());
        
        if ($bytes === false) {
            throw new Exception("No se pudo guardar PDF: $rutaPDF");
        }
        
        logMsg("✅ PDF guardado", [
            'ruta' => $rutaPDF,
            'size' => $bytes,
            'existe' => file_exists($rutaPDF) ? 'SI' : 'NO'
        ]);

        // 4️⃣ ENVIAR CORREO
        logMsg("📧 Enviando correo...");
        
        $mail = inicializarCorreo();
        
        if (!$mail) {
            throw new Exception('No se pudo inicializar PHPMailer');
        }

        $mail->clearAddresses();
        $mail->clearAttachments();
        
        $mail->addAddress($info['correo'], $info['nombres'] . ' ' . $info['apellidos']);
        logMsg("📬 Destinatario: " . $info['correo']);
        
        $mail->Subject = "Respuesta a su PQRS #{$info['id']} - Arrocera Gelvez";
        $mail->isHTML(true);

        $archivosAdjuntos = buscarArchivosAdjuntos($id_pqrs);

        // Construir cuerpo del correo
        $cuerpoHTML = "
        <html lang='es'>
        <head>
            <meta charset='UTF-8'>
            <style>
                body {
                    font-family: Arial, sans-serif;
                    line-height: 1.6;
                    color: #333;
                    background-color: #ffffff;
                }
                .container {
                    max-width: 600px;
                    margin: 0 auto;
                }
                .header {
                    background-color: #f8f9fa;
                    padding: 20px;
                    border-radius: 6px;
                    margin-bottom: 20px;
                }
                .footer {
                    margin-top: 30px;
                    padding-top: 15px;
                    border-top: 1px solid #eaeaea;
                    color: #666;
                    font-size: 12px;
                }
            </style>
        </head>

        <body>
            <div class='container'>

                <div class='header'>
                    <p>Estimado(a) <strong>{$info['nombres']} {$info['apellidos']}</strong>,</p>
                </div>

                <p>
                    Nos permitimos informarle que su solicitud registrada bajo el número de radicado
                    <strong>PQRS #{$info['id']}</strong> ha sido atendida.
                </p>

                <p>
                    En este correo encontrará <strong>adjunta la respuesta oficial en formato PDF</strong>,
                    emitida por la Gerencia de <strong>Arrocera Gelvez S.A.S.</strong>, donde se da respuesta
                    formal a su requerimiento.
                </p>

                <p>
                    En caso de que durante el proceso se hayan aportado documentos de soporte,
                    estos también se incluyen como anexos para su consulta.
                </p>

                <p>
                    Agradecemos su comunicación y el interés en nuestros procesos.
                    Quedamos atentos ante cualquier inquietud adicional.
                </p>

                <p>
                    Cordialmente,<br>
                    <strong>Arrocera Gelvez S.A.S.</strong>
                </p>

                <div class='footer'>
                    <p>
                        Este mensaje ha sido generado automáticamente.<br>
                        Por favor, no responda a este correo.
                    </p>
                </div>

            </div>
        </body>
        </html>";


        $mail->Body = $cuerpoHTML;

        $mail->AltBody = "Respuesta a su PQRS #{$info['id']}. Atentamente, Gerencia - Arrocera Gelvez S.A.S.";

        // Adjuntar PDF de respuesta
        if (!file_exists($rutaPDF)) {
            throw new Exception("PDF no existe: $rutaPDF");
        }

        $mail->addAttachment($rutaPDF, 'Respuesta_PQRS_' . $info['id'] . '.pdf');
        logMsg("📎 PDF adjuntado");

        // Adjuntar archivos de soporte
        foreach ($archivosAdjuntos as $archivo) {
            if (file_exists($archivo['ruta'])) {
                $mail->addAttachment($archivo['ruta'], $archivo['nombre']);
                logMsg("📎 Archivo adjuntado: " . $archivo['nombre']);
            }
        }

        // ENVIAR
        logMsg("🚀 Enviando...");
        
        if (!$mail->send()) {
            throw new Exception('Error PHPMailer: ' . $mail->ErrorInfo);
        }
        
        logMsg("✅ CORREO ENVIADO EXITOSAMENTE");
    }

    

    $pdo->commit();
    logMsg("🎉 TRANSACCIÓN COMPLETADA");

    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'message' => ($estado == 1) ? 'PQRS confirmada y correo enviado' : 'PQRS procesada'
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
        logMsg("🔙 ROLLBACK");
    }

    logMsg("💥 ERROR CRÍTICO", [
        'mensaje' => $e->getMessage(),
        'linea' => $e->getLine(),
        'archivo' => $e->getFile()
    ]);

    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

logMsg("═══════════════════════════════════════════════════════");