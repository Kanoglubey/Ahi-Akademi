-- 006: yanlış havuzu ve süreli denemeler. (questions.explanation sütunu 004'te eklenir.)

-- Öğrencinin yanlış yaptığı sorular. Soru sonradan doğru çözülünce satır silinir.
CREATE TABLE wrong_answers (
    user_id INT NOT NULL,
    question_id INT NOT NULL,
    wrong_count INT NOT NULL DEFAULT 1,
    last_wrong_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, question_id),
    KEY idx_wrong_question (question_id),
    CONSTRAINT fk_wrong_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_wrong_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Süreli denemeler. Soru seti ve cevaplar sunucuda tutulur.
CREATE TABLE mock_exams (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    exam_type VARCHAR(20) NOT NULL,            -- 'mini' | 'tam'
    question_ids JSON NOT NULL,                -- sıralı soru id listesi
    answers JSON NULL,                         -- {"soru_id": "a".."e"}
    duration_sec INT NOT NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    correct_count INT NULL,
    wrong_count INT NULL,
    blank_count INT NULL,
    net DECIMAL(6,2) NULL,                     -- doğru − yanlış / 4
    PRIMARY KEY (id),
    KEY idx_mock_user (user_id, finished_at),
    KEY idx_mock_rank (exam_type, net),
    CONSTRAINT fk_mock_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
