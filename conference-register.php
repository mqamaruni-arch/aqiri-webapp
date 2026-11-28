<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
function respond(int $status, string $message, array $errors = []): void {
    http_response_code($status);
    if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $status < 300, 'message' => $message, 'errors' => (object)$errors]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Conference Registration | AQIRI</title><main style="max-width:720px;margin:60px auto;padding:24px;font:18px/1.7 sans-serif"><h1>Conference registration</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><a href="conference-2026-registration.html">Return to registration</a></main></html>';
    }
    exit;
}
function field(string $key, int $limit = 200): string {
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || strlen($value) > $limit || preg_match('/[\x00-\x1F\x7F]/', $value) || preg_match('//u', $value) !== 1) respond(422, 'Please check your entries.', [$key => 'Enter a valid value within the field length limit.']);
    return trim($value);
}
function unavailable(string $reason): void {
    error_log('AQIRI conference: ' . $reason);
    respond(503, 'Your submission could not be saved. Please retry or contact events.est2@aqiri.org.');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); respond(405, 'Please use the conference registration form.');
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 11 * 1024 * 1024 || empty($_POST)) respond(413, 'The upload exceeds the server limit. Use PDF or DOCX files up to 5 MB each.');
if (field('website') !== '') respond(422, 'Unable to accept this submission.');
$data = [];
foreach (['name'=>200, 'email'=>254, 'phone'=>40, 'affiliation'=>200, 'designation'=>200, 'country'=>100, 'category'=>40, 'paper_title'=>300, 'track'=>200] as $key => $limit) $data[$key] = field($key, $limit);
$errors = [];
foreach (['name','affiliation','designation','country'] as $key) if ($data[$key] === '') $errors[$key] = 'This field is required.';
if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
if (!preg_match('/^\+[1-9][0-9]{6,14}$/', preg_replace('/[\s().-]/', '', $data['phone']))) $errors['phone'] = 'Include your country code and 7–15 digits, e.g. +92 300 1234567.';
if (!in_array($data['category'], ['National Presenter','International Presenter','National Observer','International Observer'], true)) $errors['category'] = 'Select a registration category.';
$presenter = substr($data['category'], -9) === 'Presenter';
$tracks = ['Classical Heritage & Modern Epistemology','Technology, AI & Digital Transformation','Educational Reform & Pedagogy','Peacebuilding & Global Harmony','Contemporary Socio-Legal & Economic Challenges','Related area / panel proposal'];
if ($presenter && $data['paper_title'] === '') $errors['paper_title'] = 'Enter your paper or panel title.';
if ($presenter && !in_array($data['track'], $tracks, true)) $errors['track'] = 'Select a thematic track.';
if (field('consent', 10) !== 'yes') $errors['consent'] = 'Please agree to the storage and use of your details for conference administration.';
$id = field('submission_id', 32);
if ($id !== '' && !preg_match('/^[a-f0-9]{32}$/', $id)) $errors['submission_id'] = 'Reload the form and try again.';
$uploads = [];
foreach (['abstract','full_paper'] as $key) {
    $file = $_FILES[$key] ?? null;
    if ($file !== null && (!is_array($file) || !isset($file['error']) || !is_int($file['error']))) { $errors[$key] = 'Invalid upload.'; continue; }
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        if ($presenter && $key === 'abstract') $errors[$key] = 'Presenters must upload an abstract.';
        continue;
    }
    if (!$presenter) { $errors[$key] = 'Only presenters may upload documents.'; continue; }
    if ($file['error'] !== UPLOAD_ERR_OK || !isset($file['tmp_name'], $file['name']) || !is_string($file['tmp_name']) || !is_string($file['name']) || !is_uploaded_file($file['tmp_name'])) { $errors[$key] = 'Upload failed. Please choose the file again.'; continue; }
    $size = filesize($file['tmp_name']);
    if ($size === false || $size < 1 || $size > 5 * 1024 * 1024) { $errors[$key] = 'Files must be nonempty and no larger than 5 MB.'; continue; }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $valid = false;
    if ($extension === 'pdf' && $mime === 'application/pdf') {
        $stream = fopen($file['tmp_name'], 'rb');
        $valid = $stream && fread($stream, 5) === '%PDF-';
        if ($stream) fclose($stream);
    } elseif ($extension === 'docx' && in_array($mime, ['application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/octet-stream'], true)) {
        if (!class_exists('ZipArchive')) unavailable('Enable PHP zip to validate DOCX files.');
        $zip = new ZipArchive();
        if ($zip->open($file['tmp_name']) === true) {
            $valid = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false && $zip->locateName('word/vbaProject.bin') === false;
            $zip->close();
        }
    }
    if (!$valid) { $errors[$key] = 'Upload a valid PDF or DOCX document.'; continue; }
    $uploads[$key] = ['tmp' => $file['tmp_name'], 'stored' => $key . '.' . $extension, 'original' => mbSafeName($file['name']), 'sha256' => hash_file('sha256', $file['tmp_name'])];
}
function mbSafeName(string $name): string {
    return preg_replace('/[^A-Za-z0-9._ -]/', '_', substr(basename($name), 0, 180));
}
if ($errors) respond(422, implode(' ', array_unique(array_values($errors))), $errors);
if (!$presenter) { $data['paper_title'] = ''; $data['track'] = ''; }
if ($id === '') $id = bin2hex(random_bytes(16));
$directory = __DIR__ . '/private-conference-data';
if (!is_dir($directory) || !is_file($directory . '/.htaccess')) unavailable('Protected storage is missing.');
$fingerprint = $data;
foreach ($uploads as $key => $file) $fingerprint[$key] = $file['sha256'];
$digest = hash('sha256', json_encode($fingerprint));
$destination = $directory . '/' . $id;
$success = 'Thank you. Your conference registration and any uploaded documents have been saved. Reference: ' . $id . '. Please keep this reference for enquiries. Payment and acceptance are handled separately by the conference office.';
// Serialize publication and retries, keeping each record and its documents together.
$lock = @fopen($directory . '/submissions.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) unavailable('Cannot lock storage.');
@chmod($directory . '/submissions.lock', 0600);
if (is_dir($destination)) {
    $saved = json_decode((string)@file_get_contents($destination . '/registration.json'), true);
    if (($saved['fingerprint'] ?? '') !== $digest) respond(409, 'This reference was already used with different details. Reload to make a new submission or contact the conference office.');
    respond(200, $success);
}
$staging = $directory . '/.pending-' . bin2hex(random_bytes(16));
if (!@mkdir($staging, 0700)) unavailable('Cannot create submission directory.');
register_shutdown_function(static function () use ($staging): void {
    if (is_dir($staging)) { foreach (glob($staging . '/*') ?: [] as $path) @unlink($path); @rmdir($staging); }
});
$record = ['reference' => $id, 'submitted_at_pakistan' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d H:i:s'), 'conference' => '3rd International Conference — 26 December 2026'] + $data + ['consent'=>'yes', 'fingerprint'=>$digest];
foreach ($uploads as $key => $file) {
    if (!@move_uploaded_file($file['tmp'], $staging . '/' . $file['stored'])) unavailable('Cannot save document.');
    @chmod($staging . '/' . $file['stored'], 0600);
    $record[$key . '_file'] = $file['stored'];
    $record[$key . '_original_name'] = $file['original'];
    $record[$key . '_sha256'] = $file['sha256'];
}
$json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
if (@file_put_contents($staging . '/registration.json', $json) !== strlen($json)) unavailable('Cannot save registration.');
@chmod($staging . '/registration.json', 0600);
$csv = @fopen($staging . '/registration.csv', 'wb');
$values = array_map(static function ($value): string { return preg_match('/^[=+@\-\s]/u', $value) ? "'" . $value : $value; }, array_values($record));
if (!$csv || fputcsv($csv, array_keys($record), ',', '"', '') === false || fputcsv($csv, $values, ',', '"', '') === false || !fflush($csv)) unavailable('Cannot save registration CSV.');
fclose($csv);
@chmod($staging . '/registration.csv', 0600);
if (!@rename($staging, $destination)) unavailable('Cannot publish saved submission.');
flock($lock, LOCK_UN);
fclose($lock);
respond(201, $success);
