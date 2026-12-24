<?php
// Yapay zekâ yorumu. Önce Claude (anthropic_api_key), o yoksa Gemini (gemini_api_key) kullanılır.
// Her iki anahtar da boşsa ya da istek başarısız olursa boş metin döner; sayfa yorumu göstermez.
require_once __DIR__ . '/config.php';

function askAi(string $prompt): string
{
    if ((string) app_config('anthropic_api_key') !== '') {
        return askClaude($prompt);
    }
    if ((string) app_config('gemini_api_key') !== '') {
        return askGemini($prompt);
    }
    return '';
}

function askClaude(string $prompt): string
{
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('Claude: vendor/ klasörü yok. Proje kökünde "composer install" çalıştırın.');
        return '';
    }
    require_once $autoload;

    $model = (string) (app_config('anthropic_model') ?: 'claude-haiku-5-5');

    try {
        // Sayfa yüklenirken beklendiği için süre sınırlı tutulur ve yeniden deneme yapılmaz.
        $client = new \Anthropic\Client(
            apiKey: (string) app_config('anthropic_api_key'),
            requestOptions: [
                'transporter' => new \GuzzleHttp\Client(['timeout' => 40.0, 'connect_timeout' => 5.0]),
                'maxRetries' => 0,
            ],
        );

        $message = $client->beta->messages->create(
            model: $model,
            maxTokens: 16000,
            // Kısa bir öğretmen yorumu: düşük çaba hem hızlı hem ucuz.
            outputConfig: ['effort' => 'low'],
            // Model isteği geri çevirirse sunucu yedek modele geçer.
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
            messages: [
                ['role' => 'user', 'content' => $prompt],
            ],
        );

        if ($message->stopReason === 'refusal') {
            error_log('Claude isteği geri çevirdi.');
            return '';
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        return trim($text);
    } catch (\Anthropic\Core\Exceptions\AuthenticationException $e) {
        error_log('Claude: API anahtarı geçersiz.');
    } catch (\Anthropic\Core\Exceptions\NotFoundException $e) {
        error_log('Claude: model bulunamadı (' . $model . ').');
    } catch (\Anthropic\Core\Exceptions\RateLimitException $e) {
        error_log('Claude: istek sınırı aşıldı.');
    } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
        error_log('Claude API hatası: ' . $e->getMessage());
    } catch (\Anthropic\Core\Exceptions\APIConnectionException $e) {
        error_log('Claude bağlantı hatası: ' . $e->getMessage());
    } catch (\Throwable $e) {
        error_log('Claude beklenmeyen hata: ' . $e->getMessage());
    }
    return '';
}

function askGemini(string $prompt): string
{
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent';
    $data = ['contents' => [['parts' => [['text' => $prompt]]]]];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'x-goog-api-key: ' . app_config('gemini_api_key')]);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $response = curl_exec($ch);

    if ($response === false) {
        error_log('Gemini bağlantı hatası: ' . curl_error($ch));
        curl_close($ch);
        return '';
    }
    curl_close($ch);

    $result = json_decode($response, true);
    if (isset($result['error'])) {
        error_log('Gemini API hatası: ' . ($result['error']['message'] ?? 'bilinmiyor'));
        return '';
    }
    return trim((string) ($result['candidates'][0]['content']['parts'][0]['text'] ?? ''));
}
