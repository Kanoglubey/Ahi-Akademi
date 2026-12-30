-- Soru tarzı: 'konu' = konu testinin soruları, 'osym' = ÖSYM tarzı deneme soruları.
-- ÖSYM tarzı sorular konu testlerine girmez; kendi deneme türünde ve karışık denemelerde çıkar.
SET @var := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'questions' AND column_name = 'style');
SET @sql := IF(@var = 0, "ALTER TABLE questions ADD COLUMN style VARCHAR(10) NOT NULL DEFAULT 'konu', ADD KEY idx_style (style)", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
