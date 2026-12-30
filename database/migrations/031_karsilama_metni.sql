-- Konu anlatımları artık herkese açık; yalnızca testler sırayla açılıyor.
-- Karşılama sayfasındaki varsayılan tanıtım cümlesi buna göre düzeltilir. Yönetici metni değiştirdiyse dokunulmaz.
SET NAMES utf8mb4;
UPDATE `site_settings`
SET `setting_value` = REPLACE(`setting_value`, 'testi geç; sıradaki konu o zaman açılır.', 'testi geç; sonraki konunun testi açılır.')
WHERE `setting_key` = 'hero_subtitle';
