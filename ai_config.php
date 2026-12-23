<?php
require_once __DIR__ . '/config.php';
function askGemini($prompt) {
    $apiKey = app_config('gemini_api_key');
    if (empty($apiKey)) {
        return "Yapay zeka analizi şu an kullanılamıyor (API anahtarı tanımlı değil).";
    }
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent";

    $data = [
        "contents" => [
            [
                "parts" => [
                    ["text" => $prompt]
                ]
            ]
        ]
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey]);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);

    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        error_log('Gemini bağlantı hatası: ' . curl_error($ch));
        return "Yapay zeka analizine şu an ulaşılamıyor. Sonucun kaydedildi; analizi daha sonra yeniden deneyebilirsin.";
    }

    curl_close($ch);

    $result = json_decode($response, true);

    if (isset($result['error'])) {
        error_log('Gemini API hatası: ' . ($result['error']['message'] ?? 'bilinmiyor'));
        return "Yapay zeka analizi şu an kullanılamıyor. Sonucun kaydedildi; analizi daha sonra yeniden deneyebilirsin.";
    }

    if (isset($result['candidates'][0]['content']['parts'][0]['text'])) {
        return $result['candidates'][0]['content']['parts'][0]['text'];
    } else {
        return "AI yanıt veremedi. (Cevap boş döndü).";
    }
    }

?>