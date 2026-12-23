<?php
// Uygulama ayarları. Varsayılanlar config.example.php'den, yerel değerler config.local.php'den gelir.

if (!defined('APP_ROOT')) {
    define('APP_ROOT', __DIR__);
}

function app_config($key, $default = null)
{
    static $config = null;
    if ($config === null) {
        $config = require APP_ROOT . '/config.example.php';
        $local = APP_ROOT . '/config.local.php';
        if (is_file($local)) {
            $config = array_merge($config, require $local);
        }
    }
    return $config[$key] ?? $default;
}
