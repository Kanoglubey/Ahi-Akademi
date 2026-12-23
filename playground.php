<?php
require 'db.php';
require 'functions.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Kod alanı kaldırıldı; eski bağlantılar derslere yönlendirilir.
header("Location: landing.php");
exit;
