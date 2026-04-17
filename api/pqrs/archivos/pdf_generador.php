<?php
require_once __DIR__ . '/../../../vendor/autoload.php';
require_once '../../../auth.php';

use Dompdf\Dompdf;

class PDFGenerator
{
    private $pdo;
    private $PDF_DIR;
    private $CARTAS_DIR;

    public function __construct($pdo, $firmasDir)
    {
        $this->pdo = $pdo;
        $this->FIRMAS_DIR = $firmasDir;
        $this->PDF_DIR = __DIR__ . '/../../../uploads/pdfs/';
        $this->CARTAS_DIR = __DIR__ . '/../../../uploads/cartas_confirmacion_de_recibo/';

        foreach ([$this->PDF_DIR, $this->CARTAS_DIR] as $dir) {
            if (!file_exists($dir)) {
                if (!mkdir($dir, 0777, true)) {
                    throw new Exception("No se pudo crear directorio: " . $dir);
                }
            }
        }
    }

    public function generarPDFConsolidado($idsInsertados, $cliente, $consecutivoGrupo, $observaciones, $nombreUsuario)
    {
        error_log("📄 Iniciando generación de PDF consolidado...");

        // Validar datos mínimos del cliente
        if (!isset($cliente['nit_cedula']) || !isset($cliente['nombre'])) {
            throw new Exception("Datos del cliente incompletos para generar el PDF.");
        }

        $pdfUrls = [];

        $idsPlaceholder = str_repeat('?,', count($idsInsertados) - 1) . '?';
        $sql = "SELECT 
        a.id AS id_averia,
        a.consecutivo_averias,
        a.unidades,
        a.marca,
        a.presentacion,
        a.lote,
        a.empacadora,
        a.peso,
        a.motivo,
        a.valor_unid,
        a.valor_total,
        a.observacion,
        a.evidencia,
        a.fecha_registro,
        c.nit_cedula,
        c.nombre AS nombre_cliente,
        c.establecimiento,
        c.direccion,
        c.telefono,
        c.correo,
        c.firma,
        e.estado AS nombre_estado,
        u.nombre AS vendedor
    FROM averias a
    LEFT JOIN clientes c ON a.id_cliente = c.nit_cedula
    LEFT JOIN usuarios u ON a.id_usuario = u.id
    LEFT JOIN seguimiento_averias sa ON a.id = sa.id_averias
    LEFT JOIN estados e ON sa.id_estado = e.id
    WHERE a.id IN ($idsPlaceholder)
    ORDER BY a.id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($idsInsertados);
        $todasAverias = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($todasAverias) > 0) {
            // Obtener todos los productos para mostrar en la tabla
            $stmtProds = $this->pdo->prepare("SELECT 
            unidades, marca, presentacion, lote, empacadora, peso, motivo, valor_unid, valor_total, observacion
            FROM averias 
            WHERE id IN ($idsPlaceholder)
            ORDER BY id");
            $stmtProds->execute($idsInsertados);
            $productos = $stmtProds->fetchAll(PDO::FETCH_ASSOC);

            $filas = '';
            $total_general = 0;
            $item = 1;

            foreach ($productos as $p) {
                $total_general += $p['valor_total'];

                $filas .= "<tr>
                <td>{$item}</td>
                <td>{$p['unidades']}</td>
                <td>{$p['marca']}</td>
                <td>{$p['presentacion']}</td>
                <td>{$p['lote']}</td>
                <td>{$p['empacadora']}</td>
                <td>{$p['peso']}</td>
                <td>{$p['motivo']}</td>
                <td>$" . number_format($p['valor_unid'], 0, ',', '.') . "</td>
                <td>$" . number_format($p['valor_total'], 0, ',', '.') . "</td>
            </tr>";
                $item++;
            }

            // Tomar la primera avería solo para datos generales (fecha, cliente, etc.)
            $averia = $todasAverias[0];
            $plantillaPath = __DIR__ . '/../../../assets/docs/PLANTILLA_AVERIAS.HTML';
            if (!file_exists($plantillaPath)) {
                throw new Exception("No se encuentra la plantilla HTML: " . $plantillaPath);
            }

            $html = file_get_contents($plantillaPath);
            if ($html === false) {
                throw new Exception("No se pudo leer la plantilla HTML");
            }

            // Mejorar la observación para mostrar información de múltiples productos
            $observacionPDF = !empty($observaciones)
                ? implode('<br>', $observaciones)
                : 'Múltiples averías registradas - Consecutivo: ' . $consecutivoGrupo . ' - Total: ' . count($todasAverias) . ' producto(s)';

            $placeholders = [
                '{{fecha_registro}}' => date('d/m/Y', strtotime($averia['fecha_registro'])),
                '{{consecutivo_averias}}' => $consecutivoGrupo,
                '{{nombre_cliente}}' => $averia['nombre_cliente'],
                '{{nit_cedula}}' => $averia['nit_cedula'],
                '{{telefono}}' => ($averia['telefono'] == 0 || empty($averia['telefono'])) ? 'Sin teléfono' : $averia['telefono'],
                '{{establecimiento}}' => empty($averia['establecimiento']) ? '' : $averia['establecimiento'],
                '{{direccion_cliente}}' => $averia['direccion'] ?? "",
                '{{filas_productos}}' => $filas,
                '{{valor_total_averia}}' => '$' . number_format($total_general, 0, ',', '.'),
                '{{observacion}}' => $observacionPDF,
                '{{estado}}' => $averia['nombre_estado'],
                '{{vendedor}}' => $averia['vendedor'],
            ];

            foreach ($placeholders as $key => $value) {
                $html = str_replace($key, $value, $html);
            }

            // Manejar la firma
            $firmaPath = $this->FIRMAS_DIR . $averia['firma'];
            if (!empty($averia['firma']) && file_exists($firmaPath)) {
                $firma64 = base64_encode(file_get_contents($firmaPath));
                $html = str_replace('{{firma}}', '<img src="data:image/png;base64,' . $firma64 . '"width="200px" height="80px">', $html);
            } else {
                $html = str_replace('{{firma}}', '', $html);
            }

            // Manejar evidencias múltiples
            $evidenciaHtml = '';
            foreach ($todasAverias as $index => $av) {
                if (!empty($av['evidencia'])) {
                    $evidenciaPath = __DIR__ . '/../../../uploads/evidencias/' . $av['evidencia'];
                    if (file_exists($evidenciaPath)) {
                        $evidencia64 = base64_encode(file_get_contents($evidenciaPath));
                        $evidenciaHtml .= '<div class="evidencia-item">';
                        $evidenciaHtml .= '<p><strong>Producto ' . ($index + 1) . ':</strong> ' . $av['marca'] . ' - ' . $av['presentacion'] . '</p>';
                        $evidenciaHtml .= '<img src="data:image/jpeg;base64,' . $evidencia64 . '" style="max-width: 300px; max-height: 200px; margin: 10px 0;">';
                        $evidenciaHtml .= '</div><hr>';
                    }
                }
            }

            if (!empty($evidenciaHtml)) {
                $html = str_replace('{{evidencia}}', $evidenciaHtml, $html);
            } else {
                $html = str_replace('{{evidencia}}', '<p>Múltiples evidencias registradas</p>', $html);
            }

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
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $nombreSeguro = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $cliente['nit_cedula']);
            $pdfFileName = 'Reporte_de_averia_' . $nombreSeguro . '_' . $consecutivoGrupo . '.pdf';
            $pdfFile = $this->PDF_DIR . $pdfFileName;

            if (file_exists($pdfFile)) {
                unlink($pdfFile);
            }

            $output = $dompdf->output();
            $bytesWritten = file_put_contents($pdfFile, $output);
            chmod($pdfFile, 0664);

            if ($bytesWritten === false) {
                throw new Exception("No se pudo guardar el archivo PDF: " . $pdfFile);
            }

            if ($this->validarPDF($pdfFile)) {
                $pdfUrlCompleta = "https://arroceragelvez.com/backend_averias/api/averia/generar_pdf_xlsx_img/get_pdf.php?file=" . urlencode($pdfFileName);
                //$pdfUrlCompleta = "https://arroceragelvez.com/backend_averias_copia_segura/api/averia/generar_pdf_xlsx_img/get_pdf.php?file=" . urlencode($pdfFileName);
                
                $this->actualizarRutaPDF($idsInsertados, $pdfUrlCompleta);

                $pdfUrls[] = $pdfUrlCompleta;
            }

            // ✅ Generar automáticamente la carta
            $urlCarta = $this->generarPDFCarta($cliente, $consecutivoGrupo);
            if ($urlCarta) {
                $this->actualizarRutaCARTA($idsInsertados, $urlCarta);
                $pdfUrls[] = $urlCarta;
            }
        } else {
            error_log("⚠️ No se encontraron averías para generar PDF");
        }

        return $pdfUrls;
    }

    public function generarPDFCarta($cliente, $consecutivoGrupo)
    {
        $plantillaPath = __DIR__ . '/../../../assets/docs/PLANTILLA_CARTA1.HTML';
        if (!file_exists($plantillaPath)) {
            throw new Exception("No se encuentra la plantilla de carta HTML: " . $plantillaPath);
        }

        $html = file_get_contents($plantillaPath);
        if ($html === false) {
            throw new Exception("No se pudo leer la plantilla de carta HTML");
        }

        $meses = [
            '01' => 'enero',
            '02' => 'febrero',
            '03' => 'marzo',
            '04' => 'abril',
            '05' => 'mayo',
            '06' => 'junio',
            '07' => 'julio',
            '08' => 'agosto',
            '09' => 'septiembre',
            '10' => 'octubre',
            '11' => 'noviembre',
            '12' => 'diciembre'
        ];
        $mes = $meses[date('m')];
        $fechaCompleta = date('d') . ' de ' . $mes . ' de ' . date('Y');

        $nombreCompleto = $cliente['nombre'];
        if (!empty($cliente['establecimiento'])) {
            $nombreCompleto = $cliente['nombre'] . ' - ' . $cliente['establecimiento'];
        }

        $placeholders = [
            '{{fecha}}' => $fechaCompleta,
            '{{nombre_completo}}' => $nombreCompleto,
            '{{direccion_cliente}}' => $cliente['direccion'] ?? '',
            '{{nit_cliente}}' => $cliente['nit_cedula'],
            '{{ciudad_cliente}}' => $cliente['ciudad'] ?? '',
            '{{consecutivo_averias}}' => $consecutivoGrupo,
        ];

        foreach ($placeholders as $key => $value) {
            $html = str_replace($key, $value, $html);
        }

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
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $nombreSeguro = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $cliente['nit_cedula']);
        $pdfFileName = 'Carta_Averia_' . $nombreSeguro . '_' . $consecutivoGrupo . '.pdf';
        $pdfFile = $this->CARTAS_DIR . $pdfFileName;

        $output = $dompdf->output();
        $bytesWritten = file_put_contents($pdfFile, $output);
        chmod($pdfFile, 0664);

        if ($bytesWritten === false) {
            throw new Exception("No se pudo guardar el archivo PDF de carta: " . $pdfFile);
        }

        if ($this->validarPDF($pdfFile)) {
            return "https://arroceragelvez.com/backend_averias/api/averia/generar_pdf_xlsx_img/get_carta1.php?file=" . urlencode($pdfFileName);
            //return "https://arroceragelvez.com/backend_averias_copia_segura/api/averia/generar_pdf_xlsx_img/get_carta1.php?file=" . urlencode($pdfFileName);
            //return "http://192.168.0.202/backend_averias/api/averia/generar_pdf_xlsx_img/get_carta1.php?file=" . urlencode($pdfFileName);
        } else {
            throw new Exception("El PDF de carta generado no es válido");
        }
    }

    private function validarPDF($pdfFile)
    {
        if (file_exists($pdfFile) && filesize($pdfFile) > 0) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $pdfFile);
            finfo_close($finfo);

            if ($mime_type === 'application/pdf') {
                $fileHandle = fopen($pdfFile, 'r');
                $firstBytes = fread($fileHandle, 4);
                fclose($fileHandle);

                if (strpos($firstBytes, '%PDF') === 0) {
                    return true;
                } else {
                    unlink($pdfFile);
                    return false;
                }
            } else {
                unlink($pdfFile);
                return false;
            }
        } else {
            return false;
        }
    }

    private function actualizarRutaPDF($idsInsertados, $pdfUrlCompleta)
    {
        $stmt = $this->pdo->prepare("UPDATE averias SET pdf_path = ? WHERE id = ?");
        foreach ($idsInsertados as $id) {
            $stmt->execute([$pdfUrlCompleta, $id]);
        }
    }

    private function actualizarRutaCARTA($idsInsertados, $cartaFileName)
    {
        $stmt = $this->pdo->prepare("UPDATE averias SET carta1_path = ? WHERE id = ?");
        foreach ($idsInsertados as $id) {
            $stmt->execute([$cartaFileName, $id]);
        }
    }
}
