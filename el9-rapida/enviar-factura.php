<?php
declare(strict_types=1);

const MAX_FILE_BYTES = 5242880; // 5 MB

$branches = [
    'bq' => [
        'label' => 'Bernardo Quintana',
        'email' => 'facturacionel9bq@gmail.com',
    ],
    'jh' => [
        'label' => 'Jardines de la Hacienda',
        'email' => 'facturacionel9jh@gmail.com',
    ],
];

function redirectWithStatus(string $status, string $message = ''): void
{
    $query = 'factura=' . rawurlencode($status);
    if ($message !== '') {
        $query .= '&msg=' . rawurlencode($message);
    }

    header('Location: index.html?' . $query . '#facturacion', true, 303);
    exit;
}

function failRequest(string $message): void
{
    redirectWithStatus('error', $message);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    failRequest('Metodo no permitido.');
}

if (!empty($_POST['website'] ?? '')) {
    redirectWithStatus('ok');
}

$loadedAt = (int)($_POST['form_loaded_at'] ?? 0);
if ($loadedAt > 0 && time() - $loadedAt < 2) {
    failRequest('Intenta enviar la solicitud nuevamente.');
}

function cleanText(string $key, int $maxLength, bool $required = true): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', '', $value) ?? '';
    $value = preg_replace('/\s+/', ' ', $value) ?? '';
    $value = substr($value, 0, $maxLength);

    if ($required && $value === '') {
        failRequest('Faltan datos obligatorios.');
    }

    return $value;
}

function cleanHeaderValue(string $value): string
{
    return trim(str_replace(["\r", "\n"], ' ', $value));
}

function cleanFilename(string $filename): string
{
    $filename = basename(str_replace(["\r", "\n", '"'], '', $filename));
    $filename = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?? 'archivo';
    return substr($filename, 0, 120) ?: 'archivo';
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function uploadErrorMessage(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Uno de los archivos excede el tamano permitido.';
        case UPLOAD_ERR_PARTIAL:
            return 'Uno de los archivos se subio incompleto.';
        case UPLOAD_ERR_NO_FILE:
            return 'Falta adjuntar ticket o constancia.';
        default:
            return 'No se pudo recibir uno de los archivos.';
    }
}

function validateUpload(string $key, array $allowedExtensions, array $allowedMimes): array
{
    if (!isset($_FILES[$key]) || !is_array($_FILES[$key])) {
        failRequest('Falta adjuntar ticket o constancia.');
    }

    $file = $_FILES[$key];
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        failRequest(uploadErrorMessage($error));
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_FILE_BYTES) {
        failRequest('Los archivos deben pesar maximo 5 MB cada uno.');
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        failRequest('No se pudo validar el archivo adjunto.');
    }

    $originalName = (string)($file['name'] ?? 'archivo');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        failRequest('Tipo de archivo no permitido.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName) ?: 'application/octet-stream';
    if (!in_array($mime, $allowedMimes, true)) {
        failRequest('El contenido de uno de los archivos no coincide con el tipo permitido.');
    }

    return [
        'tmp_name' => $tmpName,
        'name' => cleanFilename($originalName),
        'mime' => $mime,
    ];
}

$branchKey = (string)($_POST['sucursal'] ?? '');
if (!array_key_exists($branchKey, $branches)) {
    failRequest('Selecciona una sucursal valida.');
}

$branch = $branches[$branchKey];
$recipient = $branch['email'];

$businessName = cleanText('razon_social', 140);
$rfc = strtoupper(cleanText('rfc', 13));
$postalCode = cleanText('codigo_postal', 5);
$phone = cleanText('telefono', 10);
$email = cleanText('correo', 160);
$comments = cleanText('comentarios', 600, false);

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    failRequest('El correo no es valido.');
}

if (!preg_match('/^[0-9]{5}$/', $postalCode)) {
    failRequest('El codigo postal debe tener 5 digitos.');
}

if (!preg_match('/^[A-Z&0-9]{12,13}$/', $rfc)) {
    failRequest('El RFC no tiene un formato valido.');
}

if (!preg_match('/^[0-9]{10}$/', $phone)) {
    failRequest('El telefono debe tener 10 digitos.');
}

$ticket = validateUpload(
    'ticket',
    ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
    ['application/pdf', 'application/x-pdf', 'image/jpeg', 'image/pjpeg', 'image/png', 'image/webp']
);

$constancia = validateUpload(
    'constancia',
    ['pdf'],
    ['application/pdf', 'application/x-pdf']
);

$subject = 'Solicitud de factura El 9 - ' . $branch['label'];
$encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
$boundary = '=_el9_' . bin2hex(random_bytes(16));
$alternativeBoundary = '=_el9_alt_' . bin2hex(random_bytes(16));
$displayComments = $comments !== '' ? $comments : 'Sin comentarios';

$plainBody = implode("\n", [
    'Nueva solicitud de factura El 9',
    '',
    'Sucursal: ' . $branch['label'],
    'Nombre o razon social: ' . $businessName,
    'RFC: ' . $rfc,
    'Codigo postal: ' . $postalCode,
    'Correo: ' . $email,
    'Telefono: ' . $phone,
    'Comentarios: ' . $displayComments,
    '',
    'Adjuntos:',
    '- Ticket de compra',
    '- Constancia de situacion fiscal',
    '',
    'Este correo fue generado desde el formulario de el9.com.mx.',
]);

$htmlRows = [
    'Sucursal' => $branch['label'],
    'Nombre o razon social' => $businessName,
    'RFC' => $rfc,
    'Codigo postal' => $postalCode,
    'Correo' => $email,
    'Telefono' => $phone,
    'Comentarios' => $displayComments,
];

$htmlBody = '<!doctype html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>' . h($subject) . '</title>
</head>
<body style="margin:0;padding:0;background:#f5efe5;color:#211714;font-family:Arial,Helvetica,sans-serif;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f5efe5;margin:0;padding:28px 14px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:680px;background:#fffaf1;border:1px solid #e3d3b8;box-shadow:0 14px 38px rgba(33,23,20,.12);">
          <tr>
            <td style="background:#050505;padding:28px 34px;border-bottom:4px solid #d7a600;">
              <p style="margin:0 0 8px;color:#d7a600;font-size:12px;font-weight:700;letter-spacing:2px;text-transform:uppercase;">El 9 Restaurante Lounge Yucateco</p>
              <h1 style="margin:0;color:#ffffff;font-size:28px;line-height:1.18;font-weight:700;">Nueva solicitud de factura</h1>
            </td>
          </tr>
          <tr>
            <td style="padding:30px 34px 8px;">
              <p style="margin:0 0 18px;color:#6a5146;font-size:15px;line-height:1.7;">Se recibio una solicitud desde el formulario web. La sucursal seleccionada fue <strong style="color:#211714;">' . h($branch['label']) . '</strong>.</p>
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;background:#ffffff;border:1px solid #eadcc7;">';

foreach ($htmlRows as $label => $value) {
    $htmlBody .= '
                <tr>
                  <td style="width:38%;padding:13px 16px;border-bottom:1px solid #eadcc7;background:#fbf4e8;color:#7d5d23;font-size:12px;font-weight:700;text-transform:uppercase;">' . h($label) . '</td>
                  <td style="padding:13px 16px;border-bottom:1px solid #eadcc7;color:#211714;font-size:15px;line-height:1.55;">' . nl2br(h($value)) . '</td>
                </tr>';
}

$htmlBody .= '
              </table>
            </td>
          </tr>
          <tr>
            <td style="padding:18px 34px 34px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#211714;border-left:5px solid #d7a600;">
                <tr>
                  <td style="padding:18px 20px;color:#fffaf1;">
                    <p style="margin:0 0 8px;color:#d7a600;font-size:12px;font-weight:700;text-transform:uppercase;">Adjuntos incluidos</p>
                    <p style="margin:0;color:#fffaf1;font-size:15px;line-height:1.7;">Ticket de compra y constancia de situacion fiscal.</p>
                  </td>
                </tr>
              </table>
              <p style="margin:20px 0 0;color:#8a786e;font-size:12px;line-height:1.6;">Este correo fue generado automaticamente desde el formulario de el9.com.mx. Puedes responder directamente al cliente usando el correo de contacto incluido arriba.</p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';

$message = "--{$boundary}\r\n";
$message .= 'Content-Type: multipart/alternative; boundary="' . $alternativeBoundary . '"' . "\r\n\r\n";
$message .= "--{$alternativeBoundary}\r\n";
$message .= "Content-Type: text/plain; charset=UTF-8\r\n";
$message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
$message .= $plainBody . "\r\n\r\n";
$message .= "--{$alternativeBoundary}\r\n";
$message .= "Content-Type: text/html; charset=UTF-8\r\n";
$message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
$message .= $htmlBody . "\r\n\r\n";
$message .= "--{$alternativeBoundary}--\r\n\r\n";

foreach ([$ticket, $constancia] as $attachment) {
    $contents = file_get_contents($attachment['tmp_name']);
    if ($contents === false) {
        failRequest('No se pudo preparar uno de los archivos.');
    }

    $message .= "--{$boundary}\r\n";
    $message .= 'Content-Type: ' . $attachment['mime'] . '; name="' . $attachment['name'] . '"' . "\r\n";
    $message .= "Content-Transfer-Encoding: base64\r\n";
    $message .= 'Content-Disposition: attachment; filename="' . $attachment['name'] . '"' . "\r\n\r\n";
    $message .= chunk_split(base64_encode($contents)) . "\r\n";
}

$message .= "--{$boundary}--\r\n";

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
    'From: El 9 Facturacion <no-reply@el9.com.mx>',
    'Reply-To: ' . cleanHeaderValue($email),
    'X-Mailer: PHP/' . phpversion(),
];

$sent = mail($recipient, $encodedSubject, $message, implode("\r\n", $headers));

if (!$sent) {
    failRequest('No pudimos enviar la solicitud. Intenta nuevamente o contacta a la sucursal.');
}

redirectWithStatus('ok');
