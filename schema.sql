-- ============================================================
--  Circuit Design Challange (CDC) - Full Database Schema
--  Run this in phpMyAdmin or MySQL CLI before starting
-- ============================================================

CREATE DATABASE IF NOT EXISTS examportal
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE examportal;

-- ── Users ───────────────────────────────────────────────────
CREATE TABLE users (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120)  NOT NULL,
  email        VARCHAR(180)  NOT NULL UNIQUE,
  password     VARCHAR(255)  NOT NULL,
  role         ENUM('admin','student') NOT NULL DEFAULT 'student',
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_role (role),
  INDEX idx_email (email)
) ENGINE=InnoDB;

-- ── Quizzes ──────────────────────────────────────────────────
CREATE TABLE quizzes (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  title        VARCHAR(255)  NOT NULL,
  description  TEXT,
  start_time   DATETIME,
  end_time     DATETIME,
  duration     INT           NOT NULL DEFAULT 30 COMMENT 'minutes',
  is_active    TINYINT(1)    NOT NULL DEFAULT 0,
  created_by   INT           NOT NULL,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_active (is_active),
  INDEX idx_times  (start_time, end_time)
) ENGINE=InnoDB;

-- ── Questions ────────────────────────────────────────────────
CREATE TABLE questions (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  quiz_id        INT           NOT NULL,
  question_text  TEXT          NOT NULL,
  question_image VARCHAR(255),
  type           ENUM('mcq_single','mcq_multiple','numerical') NOT NULL,
  marks          DECIMAL(5,2)  NOT NULL DEFAULT 1.00,
  order_num      INT           NOT NULL DEFAULT 0,
  FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
  INDEX idx_quiz (quiz_id)
) ENGINE=InnoDB;

-- ── Options ──────────────────────────────────────────────────
CREATE TABLE options (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  question_id  INT           NOT NULL,
  option_text  TEXT          NOT NULL,
  option_image VARCHAR(255),
  is_correct   TINYINT(1)    NOT NULL DEFAULT 0,
  FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
  INDEX idx_question (question_id)
) ENGINE=InnoDB;

-- ── Quiz Attempts ────────────────────────────────────────────
CREATE TABLE quiz_attempts (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  user_id      INT           NOT NULL,
  quiz_id      INT           NOT NULL,
  started_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_at DATETIME,
  status       ENUM('in_progress','submitted','auto_submitted') NOT NULL DEFAULT 'in_progress',
  UNIQUE KEY uq_attempt (user_id, quiz_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── Answers ──────────────────────────────────────────────────
CREATE TABLE answers (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  attempt_id   INT           NOT NULL,
  user_id      INT           NOT NULL,
  question_id  INT           NOT NULL,
  answer       TEXT          NOT NULL COMMENT 'option_id(s) or numerical value',
  is_correct   TINYINT(1)    NOT NULL DEFAULT 0,
  awarded_marks DECIMAL(8,2) NOT NULL DEFAULT 0,
  answered_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_answer (attempt_id, question_id),
  FOREIGN KEY (attempt_id)   REFERENCES quiz_attempts(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)      REFERENCES users(id)         ON DELETE CASCADE,
  FOREIGN KEY (question_id)  REFERENCES questions(id)     ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── Results ──────────────────────────────────────────────────
CREATE TABLE results (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  user_id        INT           NOT NULL,
  quiz_id        INT           NOT NULL,
  attempt_id     INT           NOT NULL,
  score          DECIMAL(8,2)  NOT NULL DEFAULT 0,
  total_marks    DECIMAL(8,2)  NOT NULL DEFAULT 0,
  percentage     DECIMAL(5,2)  NOT NULL DEFAULT 0,
  rank_position  INT,
  submitted_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_result (user_id, quiz_id),
  FOREIGN KEY (user_id)    REFERENCES users(id)         ON DELETE CASCADE,
  FOREIGN KEY (quiz_id)    REFERENCES quizzes(id)       ON DELETE CASCADE,
  FOREIGN KEY (attempt_id) REFERENCES quiz_attempts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── Activity Logs ────────────────────────────────────────────
CREATE TABLE activity_logs (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT           NOT NULL,
  quiz_id     INT           NOT NULL,
  attempt_id  INT,
  event_type  VARCHAR(80)   NOT NULL COMMENT 'tab_switch, window_blur, copy_attempt, fullscreen_exit, etc.',
  details     TEXT,
  ts          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
  INDEX idx_user_quiz (user_id, quiz_id),
  INDEX idx_event (event_type)
) ENGINE=InnoDB;

-- ── Webcam Snapshots (optional anti-cheat) ───────────────────
CREATE TABLE snapshots (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT           NOT NULL,
  quiz_id     INT           NOT NULL,
  attempt_id  INT           NOT NULL,
  source      ENUM('camera','screen') NOT NULL DEFAULT 'camera',
  event_type  VARCHAR(80),
  details     TEXT,
  image_data  LONGTEXT      NOT NULL COMMENT 'base64 encoded image',
  ts          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)    REFERENCES users(id)         ON DELETE CASCADE,
  FOREIGN KEY (attempt_id) REFERENCES quiz_attempts(id) ON DELETE CASCADE,
  INDEX idx_attempt_event (attempt_id, event_type, ts)
) ENGINE=InnoDB;

-- ── Seed: default admin account ──────────────────────────────
-- Password: Admin@123  (change immediately after setup)
INSERT INTO users (name, email, password, role) VALUES (
  'Administrator',
  'admin@examportal.local',
  '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- Admin@123
  'admin'
);
