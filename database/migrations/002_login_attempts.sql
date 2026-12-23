-- 002: Giriş denemesi sınırlaması için tablo, şifre sıfırlama belirteci indeksi
-- ve ücretsiz Font Awesome setinde bulunmayan rozet ikonunun düzeltilmesi.

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT NOT NULL AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_user_ip_time (username, ip, attempted_at),
    KEY idx_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE password_resets ADD KEY idx_token (token), ADD KEY idx_email (email);

UPDATE badges SET icon = 'fa-book-open' WHERE icon = 'fa-books';
