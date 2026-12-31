-- Table and column names follow the data dictionary in the project report (3.5.3).

CREATE TABLE admins (
  admin_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name       VARCHAR(100) NOT NULL,
  email           VARCHAR(150) NOT NULL UNIQUE,
  password_hash   VARCHAR(255) NOT NULL,
  role            ENUM('teacher', 'admin', 'super_admin') NOT NULL,
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE students (
  student_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name       VARCHAR(100) NOT NULL,
  email           VARCHAR(150) NOT NULL UNIQUE,
  password_hash   VARCHAR(255) NOT NULL,
  grade           VARCHAR(50) NOT NULL DEFAULT 'Tawjihi',
  -- NULL until the student chooses one at the first login.
  branch          ENUM('scientific', 'literary') NULL,
  status          ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
  -- Raising it logs the account out everywhere.
  session_version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE password_resets (
  token_hash   CHAR(64) PRIMARY KEY,
  account_type ENUM('student', 'admin') NOT NULL,
  account_id   INT UNSIGNED NOT NULL,
  expires_at   DATETIME NOT NULL,
  KEY account (account_type, account_id)
) ENGINE=InnoDB;

CREATE TABLE auth_attempts (
  attempt_id   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind         ENUM('login', 'reset') NOT NULL,
  email        VARCHAR(150) NOT NULL,
  ip           VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY by_email (kind, email, attempted_at),
  KEY by_ip (kind, ip, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE subjects (
  subject_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  -- The teacher or admin in charge.
  admin_id     INT UNSIGNED NULL,
  subject_name VARCHAR(100) NOT NULL,
  -- NULL means both branches.
  branch       ENUM('scientific', 'literary') NULL,
  description  TEXT NULL,
  position     INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (admin_id) REFERENCES admins (admin_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE units (
  unit_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subject_id INT UNSIGNED NOT NULL,
  unit_title VARCHAR(150) NOT NULL,
  position   INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (subject_id) REFERENCES subjects (subject_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE lessons (
  lesson_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subject_id   INT UNSIGNED NOT NULL,
  unit_id      INT UNSIGNED NULL,
  lesson_title VARCHAR(150) NOT NULL,
  summary      TEXT NULL,
  content      MEDIUMTEXT NULL,
  video_url    VARCHAR(255) NULL,
  position     INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (subject_id) REFERENCES subjects (subject_id) ON DELETE CASCADE,
  FOREIGN KEY (unit_id) REFERENCES units (unit_id) ON DELETE SET NULL
) ENGINE=InnoDB;
