<?php
require_once __DIR__ . '/vendor/autoload.php'; // Ajusta la ruta si es necesario

use Dompdf\Dompdf;
use Dompdf\Options;

header("Content-Type: application/pdf");

// ---------------------------
// DATOS DE PRUEBA PARA LA VISTA PREVIA
// ---------------------------
$datosCliente = [
    'nombres' => "JOSEFINO",
    'apellidos' => "PÉREZ",
    'correo' => "cliente@example.com",
    'ciudad' => "Cúcuta",
    'documento' => "1098765432"
];

$datosPQRS = [
    'id' => 99999,
    'fecha_registro' => date("Y-m-d"),
];

// ---------------------------
// CARGAR PLANTILLA HTML
// ---------------------------
$plantillaPath = __DIR__ . "/assets/docs/PLANTILLA_CARTA_RECEPCION_PQR.html";

if (!file_exists($plantillaPath)) {
    echo "❌ No se encontró la plantilla en: " . $plantillaPath;
    exit;
}

$html = file_get_contents($plantillaPath);

// ---------------------------
// REEMPLAZAR VARIABLES
// ---------------------------
$meses = [
    '01' => 'enero', '02' => 'febrero', '03' => 'marzo', '04' => 'abril',
    '05' => 'mayo', '06' => 'junio', '07' => 'julio', '08' => 'agosto',
    '09' => 'septiembre', '10' => 'octubre', '11' => 'noviembre', '12' => 'diciembre'
];

$fechaActual = new DateTime();
$mes = $meses[$fechaActual->format('m')];
$dia = $fechaActual->format('d');
$anio = $fechaActual->format('Y');

$fechaCompleta = "$dia de $mes de $anio";

$fechaRegistro = new DateTime($datosPQRS['fecha_registro']);
$fechaRegistroFormateada = $fechaRegistro->format('d') . ' de ' . $meses[$fechaRegistro->format('m')] . ' de ' . $fechaRegistro->format('Y');

$reemplazos = [
    "{{mes}}" => $mes,
    "{{dia}}" => $dia,
    "{{año}}" => $anio,
    "{{fecha}}" => $fechaCompleta,
    "{{nombre_completo}}" => $datosCliente['nombres'] . " " . $datosCliente['apellidos'],
    "{{correo}}" => $datosCliente['correo'],
    "{{ciudad_cliente}}" => $datosCliente['ciudad'],
    "{{radicado}}" => $datosPQRS['id'],
    "{{fecha_registro}}" => $fechaRegistroFormateada
];

foreach ($reemplazos as $key => $value) {
    $html = str_replace($key, $value, $html);
}

// ---------------------------
// GENERAR PDF
// ---------------------------
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'Arial');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('letter');
$dompdf->render();

// Mostrar en navegador
$dompdf->stream("PREVIEW_PQRS.pdf", ["Attachment" => false]);
