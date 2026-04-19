<?php
session_start();
require_once 'db.php';
requireUser();

header('Content-Type: application/json');

if (empty($_FILES['image_file']['name'])) {
    echo json_encode(['error' => 'No file']); exit;
}

$allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime  = finfo_file($finfo, $_FILES['image_file']['tmp_name']);
finfo_close($finfo);

if (!isset($allowed[$mime])) {
    echo json_encode(['error' => 'Invalid type']); exit;
}
if ($_FILES['image_file']['size'] > 5 * 1024 * 1024) {
    echo json_encode(['error' => 'Too large']); exit;
}

$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

$fileName = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
move_uploaded_file($_FILES['image_file']['tmp_name'], $uploadDir . $fileName);

// Return an absolute web path so admin pages resolve it correctly.
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
echo json_encode(['url' => $basePath . '/uploads/' . $fileName]);