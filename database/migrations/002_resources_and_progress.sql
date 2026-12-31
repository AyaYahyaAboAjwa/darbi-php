-- PDF files: study materials, worksheets, summaries and past ministerial exams.
-- The files themselves are in storage/files, under stored_name.
CREATE TABLE resources (
  resource_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subject_id     INT UNSIGNED NOT NULL,
  -- NULL means the file is for the whole subject.
  lesson_id      INT UNSIGNED NULL,
  kind           ENUM('study_material', 'worksheet', 'summary', 'past_exam') NOT NULL,
  resource_title VARCHAR(150) NOT NULL,
  -- Only for past exams.
  exam_year      SMALLINT UNSIGNED NULL,
  stored_name    CHAR(36) NOT NULL UNIQUE,
  file_size      INT UNSIGNED NOT NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (subject_id) REFERENCES subjects (subject_id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons (lesson_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- From the data dictionary (3.5.3). No row means the lesson was not started.
CREATE TABLE progress (
  progress_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id  INT UNSIGNED NOT NULL,
  lesson_id   INT UNSIGNED NOT NULL,
  status      ENUM('not_started', 'in_progress', 'completed') NOT NULL DEFAULT 'in_progress',
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY one_per_lesson (student_id, lesson_id),
  FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons (lesson_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- What each student opened and when (UC-08, step 6). The title stays after the lesson or file is
-- deleted, so "continue learning" can say that it is no longer available.
CREATE TABLE activities (
  activity_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id  INT UNSIGNED NOT NULL,
  lesson_id   INT UNSIGNED NULL,
  resource_id INT UNSIGNED NULL,
  title       VARCHAR(150) NOT NULL,
  happened_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY one_per_lesson (student_id, lesson_id),
  UNIQUE KEY one_per_resource (student_id, resource_id),
  KEY latest (student_id, happened_at),
  FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons (lesson_id) ON DELETE SET NULL,
  FOREIGN KEY (resource_id) REFERENCES resources (resource_id) ON DELETE SET NULL
) ENGINE=InnoDB;
