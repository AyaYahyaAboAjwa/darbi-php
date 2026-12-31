-- The question bank of each subject. A question that a student has already seen is never changed:
-- editing it archives the old row and adds a new one, so old attempts keep their exact questions.
CREATE TABLE questions (
  question_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subject_id     INT UNSIGNED NOT NULL,
  question_type  ENUM('multiple_choice', 'true_false') NOT NULL,
  topic          VARCHAR(100) NOT NULL,
  question_text  TEXT NOT NULL,
  option_a       VARCHAR(255) NOT NULL,
  option_b       VARCHAR(255) NOT NULL,
  option_c       VARCHAR(255) NULL,
  option_d       VARCHAR(255) NULL,
  correct_option ENUM('A', 'B', 'C', 'D') NOT NULL,
  explanation    TEXT NULL,
  archived       TINYINT(1) NOT NULL DEFAULT 0,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY bank (subject_id, archived, topic),
  FOREIGN KEY (subject_id) REFERENCES subjects (subject_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE quizzes (
  quiz_id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subject_id       INT UNSIGNED NOT NULL,
  -- NULL means the quiz is about the whole subject.
  lesson_id        INT UNSIGNED NULL,
  quiz_title       VARCHAR(150) NOT NULL,
  -- NULL means no time limit.
  duration_minutes SMALLINT UNSIGNED NULL,
  published        TINYINT(1) NOT NULL DEFAULT 0,
  -- A quiz with results is only hidden when it is deleted, so students keep their history.
  deleted          TINYINT(1) NOT NULL DEFAULT 0,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (subject_id) REFERENCES subjects (subject_id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons (lesson_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- The questions of a quiz at one point in time. The newest version is the one students get.
CREATE TABLE quiz_versions (
  version_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quiz_id    INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY newest (quiz_id, version_id),
  FOREIGN KEY (quiz_id) REFERENCES quizzes (quiz_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE quiz_questions (
  version_id  INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  position    SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (version_id, question_id),
  FOREIGN KEY (version_id) REFERENCES quiz_versions (version_id) ON DELETE CASCADE,
  FOREIGN KEY (question_id) REFERENCES questions (question_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One row for each attempt, made when it starts. result_id identifies the submission, so sending
-- it twice can't save it twice. submitted_at is NULL while the student is still answering.
CREATE TABLE results (
  result_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id      INT UNSIGNED NOT NULL,
  quiz_id         INT UNSIGNED NOT NULL,
  version_id      INT UNSIGNED NOT NULL,
  started_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- NULL means no time limit.
  deadline_at     DATETIME NULL,
  submitted_at    DATETIME NULL,
  score           DECIMAL(5,2) NULL,
  total_questions INT UNSIGNED NOT NULL,
  correct_answers INT UNSIGNED NULL,
  KEY history (student_id, submitted_at),
  FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
  FOREIGN KEY (quiz_id) REFERENCES quizzes (quiz_id) ON DELETE CASCADE,
  FOREIGN KEY (version_id) REFERENCES quiz_versions (version_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE result_answers (
  result_id     INT UNSIGNED NOT NULL,
  question_id   INT UNSIGNED NOT NULL,
  chosen_option ENUM('A', 'B', 'C', 'D') NOT NULL,
  PRIMARY KEY (result_id, question_id),
  FOREIGN KEY (result_id) REFERENCES results (result_id) ON DELETE CASCADE,
  FOREIGN KEY (question_id) REFERENCES questions (question_id) ON DELETE CASCADE
) ENGINE=InnoDB;
