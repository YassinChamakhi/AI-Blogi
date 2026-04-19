<?php
// edit.php — just redirect to create.php which handles both create & edit
session_start();
require_once '../db.php';
requireUser();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit; }

header("Location: create.php?id=$id");
exit;
