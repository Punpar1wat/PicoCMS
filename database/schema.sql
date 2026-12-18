CREATE DATABASE IF NOT EXISTS `cms`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `cms`;

CREATE TABLE IF NOT EXISTS `faculties` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_faculties_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `majors` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `faculty_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_majors_faculty_name` (`faculty_id`, `name`),
  CONSTRAINT `fk_majors_faculty`
    FOREIGN KEY (`faculty_id`) REFERENCES `faculties` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `users` (
  `student_id` VARCHAR(64) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(32) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `profile_image` VARCHAR(500) DEFAULT NULL,
  `stdname` VARCHAR(100) NOT NULL,
  `surname` VARCHAR(100) NOT NULL,
  `gender` VARCHAR(32) DEFAULT 'other',
  `password` VARCHAR(255) NOT NULL,
  `role` VARCHAR(20) NOT NULL DEFAULT 'student',
  `faculty_id` INT UNSIGNED DEFAULT NULL,
  `major_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`student_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_phone` (`phone`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_faculty_major` (`faculty_id`, `major_id`),
  CONSTRAINT `fk_users_faculty`
    FOREIGN KEY (`faculty_id`) REFERENCES `faculties` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_users_major`
    FOREIGN KEY (`major_id`) REFERENCES `majors` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `projects` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `advisor_name` VARCHAR(255) DEFAULT NULL,
  `faculty` VARCHAR(255) DEFAULT NULL,
  `major` VARCHAR(255) DEFAULT NULL,
  `academic_year` VARCHAR(8) DEFAULT NULL,
  `semester` TINYINT UNSIGNED DEFAULT NULL,
  `owner_id` VARCHAR(64) NOT NULL,
  `owner_name` VARCHAR(255) DEFAULT NULL,
  `members` LONGTEXT,
  `tags` LONGTEXT,
  `pdf_path` VARCHAR(500) DEFAULT NULL,
  `pdf_name` VARCHAR(255) DEFAULT NULL,
  `pdf_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `views` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_projects_slug` (`slug`),
  KEY `idx_projects_owner` (`owner_id`),
  KEY `idx_projects_filters` (`faculty`, `major`, `academic_year`, `semester`),
  CONSTRAINT `fk_projects_owner`
    FOREIGN KEY (`owner_id`) REFERENCES `users` (`student_id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `project_views` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_slug` VARCHAR(255) NOT NULL,
  `user_id` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_project_views_user_project` (`project_slug`, `user_id`),
  KEY `idx_project_views_user` (`user_id`),
  CONSTRAINT `fk_project_views_project`
    FOREIGN KEY (`project_slug`) REFERENCES `projects` (`slug`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_project_views_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`student_id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `project_reactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_slug` VARCHAR(255) NOT NULL,
  `user_id` VARCHAR(64) NOT NULL,
  `type` VARCHAR(10) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_project_reactions_user_project` (`project_slug`, `user_id`),
  KEY `idx_project_reactions_project_type` (`project_slug`, `type`),
  CONSTRAINT `fk_project_reactions_project`
    FOREIGN KEY (`project_slug`) REFERENCES `projects` (`slug`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_project_reactions_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`student_id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `reviews` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_slug` VARCHAR(255) NOT NULL,
  `teacher_id` VARCHAR(64) NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `comment` TEXT,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reviews_teacher_project` (`project_slug`, `teacher_id`),
  CONSTRAINT `fk_reviews_project`
    FOREIGN KEY (`project_slug`) REFERENCES `projects` (`slug`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_teacher`
    FOREIGN KEY (`teacher_id`) REFERENCES `users` (`student_id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pdf_text_index` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_slug` VARCHAR(255) NOT NULL,
  `page_number` INT UNSIGNED NOT NULL,
  `line_number` INT UNSIGNED NOT NULL,
  `line_text` TEXT NOT NULL,
  `is_ocr` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_pdf_text_project` (`project_slug`),
  FULLTEXT KEY `ft_pdf_text_line` (`line_text`),
  CONSTRAINT `fk_pdf_text_project`
    FOREIGN KEY (`project_slug`) REFERENCES `projects` (`slug`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `project_images` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_slug` VARCHAR(255) NOT NULL,
  `image_path` VARCHAR(500) NOT NULL,
  `image_name` VARCHAR(255) DEFAULT NULL,
  `page_number` INT UNSIGNED DEFAULT NULL,
  `ocr_text` TEXT,
  `caption` TEXT,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_project_images_project` (`project_slug`),
  KEY `idx_project_images_page` (`project_slug`, `page_number`),
  FULLTEXT KEY `ft_project_images_ocr` (`ocr_text`),
  CONSTRAINT `fk_project_images_project`
    FOREIGN KEY (`project_slug`) REFERENCES `projects` (`slug`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `project_embeddings` (
  `project_slug` VARCHAR(255) NOT NULL,
  `model` VARCHAR(100) NOT NULL,
  `content_hash` CHAR(64) NOT NULL,
  `embedding_json` LONGTEXT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`project_slug`, `model`),
  CONSTRAINT `fk_project_embeddings_project`
    FOREIGN KEY (`project_slug`) REFERENCES `projects` (`slug`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `search_synonyms` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `term` VARCHAR(255) NOT NULL,
  `related_terms` JSON NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_search_synonym_term` (`term`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
