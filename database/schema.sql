-- ============================================================================
-- SiteLog v1.0 - Skema Basis Data Relasional (MySQL 8.0+ / MariaDB InnoDB)
-- Acuan: SiteLog_SRS_0128 v1.2 (Subbab 6.1.1 & 6.1.2)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `sitelog_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `sitelog_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `Documentations`;
DROP TABLE IF EXISTS `ProjectTasks`;
DROP TABLE IF EXISTS `Projects`;
DROP TABLE IF EXISTS `Users`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel Users
CREATE TABLE `Users` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('SUPERVISOR', 'CREW') NOT NULL,
    `specialization` ENUM('Struktur Fisik', 'K3 Safety', 'Umum/Logistik') NOT NULL DEFAULT 'Umum/Logistik',
    `refresh_token` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Projects
CREATE TABLE `Projects` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `client` VARCHAR(150) NULL DEFAULT NULL,
    `location` VARCHAR(200) NULL DEFAULT NULL,
    `start_date` DATE NOT NULL,
    `target_end_date` DATE NOT NULL,
    `status` ENUM('Planning', 'Ongoing', 'Completed') NOT NULL DEFAULT 'Planning',
    `progress_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `created_by` INT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_projects_name` (`name`),
    KEY `idx_projects_client` (`client`),
    KEY `idx_projects_created_by` (`created_by`),
    CONSTRAINT `chk_projects_dates` CHECK (`target_end_date` >= `start_date`),
    CONSTRAINT `fk_projects_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `Users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel ProjectTasks (WBS)
CREATE TABLE `ProjectTasks` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `project_id` INT NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `category` ENUM('Struktur Fisik', 'K3 Safety', 'Umum/Logistik') NOT NULL,
    `due_date` DATE NULL DEFAULT NULL,
    `status` ENUM('Pending', 'In Progress', 'Completed') NOT NULL DEFAULT 'Pending',
    `assignee_id` INT NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_tasks_project_id` (`project_id`),
    KEY `idx_tasks_assignee_id` (`assignee_id`),
    KEY `idx_tasks_category` (`category`),
    KEY `idx_tasks_status` (`status`),
    CONSTRAINT `fk_tasks_project`
        FOREIGN KEY (`project_id`) REFERENCES `Projects` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_tasks_assignee`
        FOREIGN KEY (`assignee_id`) REFERENCES `Users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Documentations
CREATE TABLE `Documentations` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `task_id` INT NOT NULL,
    `uploaded_by` INT NOT NULL,
    `photo_path` VARCHAR(255) NOT NULL,
    `caption` VARCHAR(500) NULL DEFAULT NULL,
    `latitude` DECIMAL(10,7) NULL DEFAULT NULL,
    `longitude` DECIMAL(10,7) NULL DEFAULT NULL,
    `captured_at` DATETIME NOT NULL,
    `is_incident` TINYINT(1) NOT NULL DEFAULT 0,
    `review_status` ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    `review_note` TEXT NULL,
    `reviewed_by` INT NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_docs_task_id` (`task_id`),
    KEY `idx_docs_uploaded_by` (`uploaded_by`),
    KEY `idx_docs_review_status` (`review_status`),
    KEY `idx_docs_is_incident` (`is_incident`),
    CONSTRAINT `fk_docs_task`
        FOREIGN KEY (`task_id`) REFERENCES `ProjectTasks` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_docs_uploaded_by`
        FOREIGN KEY (`uploaded_by`) REFERENCES `Users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT `fk_docs_reviewed_by`
        FOREIGN KEY (`reviewed_by`) REFERENCES `Users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
