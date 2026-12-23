-- 001: Eksik sütunlar, benzersiz anahtarlar ve yabancı anahtarlar.
-- Mevcut bir veritabanını güncel şemaya getirir. database/schema.sql bu değişiklikleri zaten içerir.

ALTER TABLE notifications
    ADD COLUMN title VARCHAR(255) DEFAULT NULL AFTER type,
    ADD COLUMN target_url VARCHAR(500) DEFAULT NULL AFTER message;

CREATE TABLE IF NOT EXISTS chapter_starts (
    user_id INT NOT NULL,
    chapter_id INT NOT NULL,
    started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, chapter_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE user_progress
    ADD UNIQUE KEY uniq_user_chapter (user_id, chapter_id),
    ADD KEY idx_chapter (chapter_id);
ALTER TABLE chapters ADD KEY idx_language (language_id);
ALTER TABLE chapter_starts ADD KEY idx_chapter (chapter_id);
ALTER TABLE friendships ADD KEY idx_receiver (receiver_id);
ALTER TABLE assignments ADD KEY idx_chapter (chapter_id);
ALTER TABLE assignment_submissions ADD KEY idx_graded_by (graded_by);
ALTER TABLE notifications ADD KEY idx_sender (sender_id);

-- Bir kayıt silindiğinde ona bağlı kayıtlar da silinir (ya da bağ boşaltılır).
ALTER TABLE chapters ADD CONSTRAINT fk_chapters_language FOREIGN KEY (language_id) REFERENCES languages (id) ON DELETE CASCADE;
ALTER TABLE questions ADD CONSTRAINT fk_questions_chapter FOREIGN KEY (chapter_id) REFERENCES chapters (id) ON DELETE CASCADE;
ALTER TABLE user_progress
    ADD CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_progress_chapter FOREIGN KEY (chapter_id) REFERENCES chapters (id) ON DELETE CASCADE;
ALTER TABLE quiz_attempts
    ADD CONSTRAINT fk_attempts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_attempts_chapter FOREIGN KEY (chapter_id) REFERENCES chapters (id) ON DELETE CASCADE;
ALTER TABLE chapter_starts
    ADD CONSTRAINT fk_starts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_starts_chapter FOREIGN KEY (chapter_id) REFERENCES chapters (id) ON DELETE CASCADE;
ALTER TABLE user_badges
    ADD CONSTRAINT fk_userbadges_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_userbadges_badge FOREIGN KEY (badge_id) REFERENCES badges (id) ON DELETE CASCADE;
ALTER TABLE notifications
    ADD CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_notifications_sender FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE SET NULL;
ALTER TABLE friendships
    ADD CONSTRAINT fk_friend_sender FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_friend_receiver FOREIGN KEY (receiver_id) REFERENCES users (id) ON DELETE CASCADE;
ALTER TABLE login_logs ADD CONSTRAINT fk_logins_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE;
ALTER TABLE teacher_courses
    ADD CONSTRAINT fk_tc_teacher FOREIGN KEY (teacher_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_tc_language FOREIGN KEY (language_id) REFERENCES languages (id) ON DELETE CASCADE;
ALTER TABLE assignments
    ADD CONSTRAINT fk_assign_teacher FOREIGN KEY (teacher_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_assign_language FOREIGN KEY (language_id) REFERENCES languages (id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_assign_chapter FOREIGN KEY (chapter_id) REFERENCES chapters (id) ON DELETE SET NULL;
ALTER TABLE assignment_submissions
    ADD CONSTRAINT fk_sub_assignment FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_sub_student FOREIGN KEY (student_id) REFERENCES users (id) ON DELETE CASCADE,
    ADD CONSTRAINT fk_sub_grader FOREIGN KEY (graded_by) REFERENCES users (id) ON DELETE SET NULL;
