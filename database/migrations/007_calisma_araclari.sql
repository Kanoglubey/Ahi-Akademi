-- 007: Çalışma araçları ve yönetim ekleri.
-- Soru kaydetme, soru hata bildirimi, günlük hedef, iletişim mesajları kutusu, sınav tarihi ayarı.

CREATE TABLE IF NOT EXISTS saved_questions (
    user_id INT NOT NULL,
    question_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, question_id),
    KEY idx_saved_question (question_id),
    CONSTRAINT fk_saved_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_saved_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS question_reports (
    id INT NOT NULL AUTO_INCREMENT,
    question_id INT NOT NULL,
    user_id INT NULL,
    reason VARCHAR(30) NOT NULL,          -- yanlis_cevap | soru_hatali | cozum_hatali | yazim | diger
    note VARCHAR(500) NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'acik',   -- acik | cozuldu
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_report_question (question_id),
    KEY idx_report_status (status, created_at),
    CONSTRAINT fk_report_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE,
    CONSTRAINT fk_report_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS contact_messages (
    id INT NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_contact_read (is_read, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Günlük hedef: bir günde çözülmek istenen soru sayısı (0 = hedef yok)
ALTER TABLE users ADD COLUMN daily_goal INT NOT NULL DEFAULT 20;

-- Sınav tarihi (YYYY-MM-DD, boşsa geri sayım gösterilmez) ve adı
INSERT INTO site_settings (setting_key, setting_value) VALUES ('exam_date', ''), ('exam_name', 'KPSS Lisans')
    ON DUPLICATE KEY UPDATE setting_key = setting_key;
