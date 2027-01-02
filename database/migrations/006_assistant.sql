-- Questions to the Smart Assistant and its answers (report section 3.3.9).
CREATE TABLE assistant_questions (
  question_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id  INT UNSIGNED NOT NULL,
  -- NULL means a question about no lesson in particular.
  lesson_id   INT UNSIGNED NULL,
  question    TEXT NOT NULL,
  answer      TEXT NULL,
  -- Cleared rows have no text left; they only keep counting towards the limit of their day.
  status      ENUM('waiting', 'answered', 'failed', 'cleared') NOT NULL DEFAULT 'waiting',
  asked_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY by_student (student_id, asked_at),
  KEY by_day (asked_at),
  FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons (lesson_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
