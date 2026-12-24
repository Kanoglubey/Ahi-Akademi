<?php
// Bu dosyayı config.local.php adıyla kopyalayıp kendi değerlerinizi girin.
return [
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'python_egitim',
    'db_user' => 'root',
    'db_pass' => '',

    // Sitenin dışarıdan görünen adresi (sonunda / olmadan). Şifre sıfırlama bağlantıları bununla kurulur.
    'app_url' => 'http://localhost/python_proje',
    // true: PHP hataları ekrana yazılır. Canlı ortamda false olmalı.
    'debug'   => false,

    // Yapay zekâ yorumu. Claude anahtarı doluysa o kullanılır (vendor/ için: composer install), yoksa Gemini.
    // İkisi de boşsa yorum bölümü görünmez, site çalışmaya devam eder.
    'anthropic_api_key' => '',
    'anthropic_model'   => 'claude-haiku-5-5',
    'gemini_api_key'    => '',

    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 587,
    'smtp_user' => '',
    'smtp_pass' => '',
    'mail_from' => '',
    'mail_to'   => '',
];
