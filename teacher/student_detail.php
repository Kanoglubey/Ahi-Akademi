<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';

$user = requireRole($pdo, ['teacher']);
$panel = panel_context('teacher');

require __DIR__ . '/../panel/student_detail.php';
