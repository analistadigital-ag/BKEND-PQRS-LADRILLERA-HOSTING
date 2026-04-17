<?php

// use PHPMailer\PHPMailer\PHPMailer;

// $mail = new PHPMailer(true);
// // Para pruebas, agregar correo
// //$mail->addBCC('iversontc.sg@gmail.com', 'Prueba');
// //$mail->addBCC('servicioalcliente@arrozgelvez.com');

// $mail->isSMTP();
// $mail->Host       = 'smtp.gmail.com';
// $mail->SMTPAuth   = true;
// $mail->Username   = 'auxdigital.ag@gmail.com';
// $mail->Password   = 'ocfr hogb xkih pzsi';
// $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
// $mail->Port       = 587;
// $mail->Timeout    = 30;

// $mail->addAddress('alancorzo1512@gmail.com', 'Prueba');

// $mail->setFrom('auxdigital.ag@gmail.com', 'PRUEBAS');
// //$mail->addAddress('alancorzo1512@gmail.com', 'PRUEBA');
// $mail->addBCC('auxdigital.ag@gmail.com', 'PRUEBAS');

// //addBCC

// // $mail->addReplyTo('servicioalcliente@arrozgelvez.com', 'ARROZ GELVEZ');

// $mail->isHTML(true);{}
// $mail->CharSet = 'UTF-8';
// $mail->Encoding = 'base64';

// // 🔍 Log de depuración SMTP (opcional, puedes comentarlo en producción)
// // $mail->SMTPDebug = 2;
// // $mail->Debugoutput = function ($str, $level) {
// //     error_log("[PHPMailer DEBUG-$level] $str");
// // };

use PHPMailer\PHPMailer\PHPMailer;

$mail = new PHPMailer(true);
// Para pruebas, agregar correo
//$mail->addBCC('iversontc.sg@gmail.com', 'Prueba');
//$mail->addBCC('servicioalcliente@arrozgelvez.com');

$mail->isSMTP();
$mail->Host       = 'mail.arrozgelvez.com';
$mail->SMTPAuth   = true;
$mail->Username   = 'servicioalcliente@arrozgelvez.com';
$mail->Password   = '5gO[c}~5%(Y7';
$mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
$mail->Port       = 587;
$mail->Timeout    = 30;

//$mail->addAddress('alancorzo1512@gmail.com', 'Prueba');

$mail->setFrom('servicioalcliente@arrozgelvez.com', 'ARROZ GELVEZ');
//$mail->addAddress('alancorzo1512@gmail.com', 'PRUEBA');
$mail->addBCC('servicioalcliente@arrozgelvez.com', 'ARROZ GELVEZ');

//addBCC

$mail->addReplyTo('servicioalcliente@arrozgelvez.com', 'ARROZ GELVEZ');

$mail->isHTML(true);
$mail->CharSet = 'UTF-8';
$mail->Encoding = 'base64';

// 馃攳 Log de depuraci贸n SMTP (opcional, puedes comentarlo en producci贸n)
// $mail->SMTPDebug = 2;
// $mail->Debugoutput = function ($str, $level) {
//     error_log("[PHPMailer DEBUG-$level] $str");
// };
