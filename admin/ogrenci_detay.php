<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';

$user = requireRole($pdo, ['admin']);
$panel = panel_context('admin');

require __DIR__ . '/../panel/student_detail.php';
