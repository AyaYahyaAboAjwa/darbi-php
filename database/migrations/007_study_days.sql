-- The days on which each student studied, for the study streak on the dashboard (report section 3.3.3).
-- "activities" can't tell this, because it keeps only the last visit to each lesson.
CREATE TABLE study_days (
  student_id INT UNSIGNED NOT NULL,
  study_date DATE NOT NULL,
  PRIMARY KEY (student_id, study_date),
  FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO study_days (student_id, study_date)
  SELECT student_id, DATE(happened_at) FROM activities
  UNION SELECT student_id, DATE(started_at) FROM results;
