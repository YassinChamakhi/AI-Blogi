<?php
session_start();
require_once 'db.php';
requireUser();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$postId = (int)($_POST['post_id'] ?? 0);
$return = $_POST['return'] ?? 'index.php';

if ($postId <= 0) {
    header('Location: index.php');
    exit;
}

$userId = currentUserId();

$check = $pdo->prepare("SELECT id FROM favorites WHERE user_id = :uid AND post_id = :pid");
$check->execute([':uid' => $userId, ':pid' => $postId]);

if ($check->fetch()) {
    $pdo->prepare("DELETE FROM favorites WHERE user_id = :uid AND post_id = :pid")
        ->execute([':uid' => $userId, ':pid' => $postId]);
} else {
    $pdo->prepare("INSERT INTO favorites (user_id, post_id) VALUES (:uid, :pid)")
        ->execute([':uid' => $userId, ':pid' => $postId]);
}

header('Location: ' . $return);
exit;
