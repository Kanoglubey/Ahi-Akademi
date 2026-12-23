<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';
session_start();

$user = requireRole($pdo, ['teacher', 'admin']);
$panel = panel_context('teacher');

require __DIR__ . '/../panel/upload_media.php';
