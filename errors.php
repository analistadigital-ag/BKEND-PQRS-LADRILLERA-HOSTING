<?php
// === LOGGING PERSONALIZADO ===
function logMsg($msg, $context = []) {
    $logDir = './logs/';
    $logFile = $logDir . 'error.log';

    // Crear directorio si no existe
    if (!is_dir($logDir)) {
        mkdir($logDir, 0777, true);
    }

    $timestamp = date('Y-m-d H:i:s');

    if (!empty($context)) {
        $msg .= ' | CONTEXTO: ' . json_encode($context, JSON_UNESCAPED_UNICODE);
    }

    // Usar error_log como alternativa si falla
    $result = file_put_contents($logFile, "[$timestamp] $msg\n", FILE_APPEND);
    
    if ($result === false) {
        error_log("No se pudo escribir en el archivo de log: $logFile");
        error_log("[$timestamp] $msg");
    }
}
?>