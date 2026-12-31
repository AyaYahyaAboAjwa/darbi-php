-- The student's revision tasks. From the data dictionary (3.5.3), with the lesson a task is about.
CREATE TABLE study_plans (
  plan_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id   INT UNSIGNED NOT NULL,
  subject_id   INT UNSIGNED NOT NULL,
  lesson_id    INT UNSIGNED NULL,
  task_title   VARCHAR(150) NOT NULL,
  planned_date DATE NOT NULL,
  status       ENUM('pending', 'done') NOT NULL DEFAULT 'pending',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY by_date (student_id, planned_date),
  FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  FOREIGN KEY (subject_id) REFERENCES subjects (subject_id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons (lesson_id) ON DELETE SET NULL
) ENGINE=InnoDB;
