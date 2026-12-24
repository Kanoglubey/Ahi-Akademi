-- Şifre değişince diğer cihazlardaki oturumları düşürmek için sürüm sayacı
-- ve oturumdan bağımsız (IP / e-posta başına) hız sınırı kaydı.
SET @var := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'session_version');
SET @sql := IF(@var = 0, 'ALTER TABLE users ADD COLUMN session_version INT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS rate_limits (
    id INT NOT NULL AUTO_INCREMENT,
    bucket VARCHAR(30) NOT NULL,
    subject VARCHAR(190) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_bucket_subject_time (bucket, subject, created_at),
    KEY idx_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Uzun konu anlatımları (Word'den aktarılan) 64 KB sınırına takılmasın.
ALTER TABLE chapters MODIFY content MEDIUMTEXT NULL;

-- Rozet metinleri verilme koşuluyla aynı şeyi söylesin (rozet, test geçilince verilir).
UPDATE badges SET description = 'İlk konu testini geçtin!' WHERE slug = 'ilk_quiz';
UPDATE badges SET description = '5 farklı konunun testini geçtin!' WHERE slug = 'bes_ders';
UPDATE badges SET description = '10 farklı konunun testini geçtin!' WHERE slug = 'on_ders';
