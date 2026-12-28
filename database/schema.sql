-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: internship_management
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `application_documents`
--

DROP TABLE IF EXISTS `application_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `application_documents` (
  `document_id` int(11) NOT NULL AUTO_INCREMENT,
  `application_id` int(11) NOT NULL,
  `document_type` enum('academic_details','application_letter','id_document','cv','other') NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `uploaded_at` datetime NOT NULL,
  PRIMARY KEY (`document_id`),
  KEY `idx_application` (`application_id`),
  CONSTRAINT `application_documents_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `applications` (`application_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `application_status_log`
--

DROP TABLE IF EXISTS `application_status_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `application_status_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `application_id` int(11) NOT NULL,
  `old_status` varchar(30) DEFAULT NULL,
  `new_status` varchar(30) DEFAULT NULL,
  `changed_by` int(11) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `changed_at` datetime NOT NULL,
  PRIMARY KEY (`log_id`),
  KEY `application_id` (`application_id`),
  CONSTRAINT `application_status_log_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `applications` (`application_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `applications`
--

DROP TABLE IF EXISTS `applications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `applications` (
  `application_id` int(11) NOT NULL AUTO_INCREMENT,
  `opportunity_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `cover_note` text DEFAULT NULL,
  `status` enum('submitted','under_review','approved','rejected') NOT NULL DEFAULT 'submitted',
  `rejection_reason` text DEFAULT NULL,
  `acceptance_letter_path` varchar(255) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `submitted_at` datetime NOT NULL,
  PRIMARY KEY (`application_id`),
  UNIQUE KEY `unique_application` (`opportunity_id`,`student_id`),
  KEY `reviewed_by` (`reviewed_by`),
  KEY `idx_status` (`status`),
  KEY `idx_student` (`student_id`),
  KEY `idx_submitted` (`submitted_at`),
  CONSTRAINT `applications_ibfk_1` FOREIGN KEY (`opportunity_id`) REFERENCES `internship_opportunities` (`opportunity_id`),
  CONSTRAINT `applications_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `applications_ibfk_3` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `attendance_correction_requests`
--

DROP TABLE IF EXISTS `attendance_correction_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_correction_requests` (
  `request_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `attendance_id` bigint(20) unsigned DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `internship_id` int(11) NOT NULL,
  `employer_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `request_type` enum('time_correction','excused') NOT NULL,
  `requested_check_in_time` time DEFAULT NULL,
  `requested_check_out_time` time DEFAULT NULL,
  `request_note` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `review_note` text DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`request_id`),
  KEY `idx_attendance_correction_student_date` (`student_id`,`attendance_date`),
  KEY `idx_attendance_correction_status_date` (`status`,`attendance_date`),
  KEY `idx_attendance_correction_internship_date` (`internship_id`,`attendance_date`),
  KEY `fk_attendance_correction_attendance` (`attendance_id`),
  KEY `fk_attendance_correction_employer` (`employer_id`),
  KEY `fk_attendance_correction_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_attendance_correction_attendance` FOREIGN KEY (`attendance_id`) REFERENCES `internship_attendance` (`attendance_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_attendance_correction_employer` FOREIGN KEY (`employer_id`) REFERENCES `employers` (`employer_id`),
  CONSTRAINT `fk_attendance_correction_internship` FOREIGN KEY (`internship_id`) REFERENCES `internships` (`internship_id`),
  CONSTRAINT `fk_attendance_correction_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_attendance_correction_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `attendance_public_holidays`
--

DROP TABLE IF EXISTS `attendance_public_holidays`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_public_holidays` (
  `holiday_date` date NOT NULL,
  `holiday_name` varchar(120) NOT NULL,
  `created_by` int(11) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`holiday_date`),
  KEY `idx_attendance_holidays_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `actor_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `entity_id` int(11) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `idx_audit_logs_actor_id` (`actor_id`),
  KEY `idx_audit_logs_action` (`action`),
  KEY `idx_audit_logs_entity` (`entity_type`,`entity_id`),
  CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`actor_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=419 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `communications_announcements`
--

DROP TABLE IF EXISTS `communications_announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `communications_announcements` (
  `announcement_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(180) NOT NULL,
  `message` mediumtext NOT NULL,
  `audience` enum('students','supervisors','all') NOT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `recipient_count` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`announcement_id`),
  KEY `idx_communications_scope` (`audience`,`faculty_id`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `contact_message_replies`
--

DROP TABLE IF EXISTS `contact_message_replies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contact_message_replies` (
  `contact_reply_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `contact_message_id` bigint(20) unsigned NOT NULL,
  `admin_user_id` bigint(20) unsigned NOT NULL,
  `reply_body` text NOT NULL,
  `email_status` varchar(16) NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`contact_reply_id`),
  KEY `idx_contact_replies_message_created` (`contact_message_id`,`created_at`),
  KEY `idx_contact_replies_admin` (`admin_user_id`),
  CONSTRAINT `fk_contact_replies_message` FOREIGN KEY (`contact_message_id`) REFERENCES `contact_messages` (`contact_message_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `contact_messages`
--

DROP TABLE IF EXISTS `contact_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contact_messages` (
  `contact_message_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sender_email` varchar(254) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`contact_message_id`),
  KEY `idx_contact_messages_unread_created` (`is_read`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `email_delivery_queue`
--

DROP TABLE IF EXISTS `email_delivery_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `email_delivery_queue` (
  `email_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `recipient_email` varchar(254) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `body` mediumtext NOT NULL,
  `alt_body` mediumtext DEFAULT NULL,
  `status` enum('pending','processing','sent','failed') NOT NULL DEFAULT 'pending',
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `available_at` datetime NOT NULL DEFAULT current_timestamp(),
  `locked_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`email_id`),
  KEY `idx_email_delivery_ready` (`status`,`available_at`,`email_id`),
  KEY `idx_email_delivery_locked` (`status`,`locked_at`)
) ENGINE=InnoDB AUTO_INCREMENT=46 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `employers`
--

DROP TABLE IF EXISTS `employers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employers` (
  `employer_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `company_name` varchar(150) NOT NULL,
  `industry` varchar(100) NOT NULL,
  `contact_name` varchar(150) NOT NULL,
  `contact_email` varchar(150) NOT NULL,
  `industrial_supervisor_email` varchar(150) DEFAULT NULL,
  `contact_phone` varchar(20) NOT NULL,
  `website` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `company_description` text DEFAULT NULL,
  `profile_verification_status` enum('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified',
  `profile_reviewed_by` int(11) DEFAULT NULL,
  `profile_reviewed_at` datetime DEFAULT NULL,
  `profile_review_reason` text DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `allowed_radius_m` smallint(5) unsigned NOT NULL DEFAULT 200,
  `consent_listed` tinyint(1) DEFAULT 0,
  `added_by_admin_id` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`employer_id`),
  KEY `added_by_admin_id` (`added_by_admin_id`),
  KEY `idx_employers_user_id` (`user_id`),
  KEY `idx_employers_company_name` (`company_name`),
  KEY `idx_employers_profile_verification` (`profile_verification_status`),
  CONSTRAINT `employers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `employers_ibfk_2` FOREIGN KEY (`added_by_admin_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_employers_profile_reviewed_by` FOREIGN KEY (`profile_reviewed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `evaluation_form_templates`
--

DROP TABLE IF EXISTS `evaluation_form_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `evaluation_form_templates` (
  `form_template_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `form_type` enum('employer','university_supervisor','presentation') NOT NULL,
  `scope_faculty_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `version` int(10) unsigned NOT NULL,
  `template_json` longtext NOT NULL,
  `published_by` bigint(20) unsigned NOT NULL,
  `published_at` datetime NOT NULL,
  PRIMARY KEY (`form_template_id`),
  UNIQUE KEY `uq_evaluation_form_template_scope_version` (`form_type`,`scope_faculty_id`,`version`),
  KEY `idx_evaluation_form_template_published` (`form_type`,`scope_faculty_id`,`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `evaluations`
--

DROP TABLE IF EXISTS `evaluations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `evaluations` (
  `evaluation_id` int(11) NOT NULL AUTO_INCREMENT,
  `internship_id` int(11) NOT NULL,
  `employer_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `evaluation_date` date NOT NULL,
  `supervisor_name` varchar(150) NOT NULL,
  `supervisor_title` varchar(100) NOT NULL,
  `supervisor_signature` varchar(255) DEFAULT NULL,
  `score_performance` tinyint(4) NOT NULL CHECK (`score_performance` between 1 and 5),
  `score_communication` tinyint(4) NOT NULL CHECK (`score_communication` between 1 and 5),
  `score_initiative` tinyint(4) NOT NULL CHECK (`score_initiative` between 1 and 5),
  `score_teamwork` tinyint(4) NOT NULL CHECK (`score_teamwork` between 1 and 5),
  `score_professionalism` tinyint(4) NOT NULL CHECK (`score_professionalism` between 1 and 5),
  `assessment_scores` longtext DEFAULT NULL,
  `assessment_responses_json` longtext DEFAULT NULL,
  `assessment_total_score` decimal(6,2) DEFAULT NULL,
  `form_template_id` bigint(20) unsigned DEFAULT NULL,
  `overall_score` decimal(4,2) GENERATED ALWAYS AS ((`score_performance` + `score_communication` + `score_initiative` + `score_teamwork` + `score_professionalism`) / 5) STORED,
  `comments` text NOT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `status` enum('draft','pending','approved','rejected') DEFAULT 'pending',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `submitted_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`evaluation_id`),
  KEY `approved_by` (`approved_by`),
  KEY `idx_evaluations_internship_id` (`internship_id`),
  KEY `idx_evaluations_employer_id` (`employer_id`),
  KEY `idx_evaluations_student_id` (`student_id`),
  KEY `idx_evaluations_status` (`status`),
  CONSTRAINT `evaluations_ibfk_1` FOREIGN KEY (`internship_id`) REFERENCES `internships` (`internship_id`) ON DELETE CASCADE,
  CONSTRAINT `evaluations_ibfk_2` FOREIGN KEY (`employer_id`) REFERENCES `employers` (`employer_id`) ON DELETE CASCADE,
  CONSTRAINT `evaluations_ibfk_3` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `evaluations_ibfk_4` FOREIGN KEY (`approved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `faculties`
--

DROP TABLE IF EXISTS `faculties`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `faculties` (
  `faculty_id` int(11) NOT NULL AUTO_INCREMENT,
  `faculty_name` varchar(150) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`faculty_id`),
  UNIQUE KEY `faculty_name` (`faculty_name`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `faculty_logbook_templates`
--

DROP TABLE IF EXISTS `faculty_logbook_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `faculty_logbook_templates` (
  `faculty_id` bigint(20) unsigned NOT NULL,
  `template_json` longtext NOT NULL,
  `updated_by` bigint(20) unsigned NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`faculty_id`),
  KEY `idx_faculty_logbook_templates_updated_by` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `internship_attendance`
--

DROP TABLE IF EXISTS `internship_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `internship_attendance` (
  `attendance_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `internship_id` int(11) NOT NULL,
  `employer_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `check_in_at` datetime DEFAULT NULL,
  `check_in_latitude` decimal(10,7) DEFAULT NULL,
  `check_in_longitude` decimal(10,7) DEFAULT NULL,
  `check_in_accuracy_m` decimal(8,2) DEFAULT NULL,
  `check_in_distance_m` decimal(10,2) DEFAULT NULL,
  `check_out_at` datetime DEFAULT NULL,
  `check_out_latitude` decimal(10,7) DEFAULT NULL,
  `check_out_longitude` decimal(10,7) DEFAULT NULL,
  `check_out_accuracy_m` decimal(8,2) DEFAULT NULL,
  `check_out_distance_m` decimal(10,2) DEFAULT NULL,
  `allowed_radius_m` smallint(5) unsigned DEFAULT NULL,
  `status` enum('needs_review','full_day','half_day','absent','excused') NOT NULL DEFAULT 'absent',
  `review_decision` enum('not_required','pending','approved','rejected') NOT NULL DEFAULT 'not_required',
  `review_note` text DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`attendance_id`),
  UNIQUE KEY `uq_internship_attendance_student_day` (`student_id`,`attendance_date`),
  KEY `idx_internship_attendance_internship_date` (`internship_id`,`attendance_date`),
  KEY `idx_internship_attendance_employer_date` (`employer_id`,`attendance_date`),
  KEY `idx_internship_attendance_status_date` (`status`,`attendance_date`),
  KEY `fk_internship_attendance_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_internship_attendance_employer` FOREIGN KEY (`employer_id`) REFERENCES `employers` (`employer_id`),
  CONSTRAINT `fk_internship_attendance_internship` FOREIGN KEY (`internship_id`) REFERENCES `internships` (`internship_id`),
  CONSTRAINT `fk_internship_attendance_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_internship_attendance_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `internship_mark_evaluations`
--

DROP TABLE IF EXISTS `internship_mark_evaluations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `internship_mark_evaluations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `evaluator_id` bigint(20) unsigned NOT NULL,
  `stage` enum('coursework','presentation') NOT NULL,
  `evaluator_role` enum('uni_supervisor','employer','panel_lecturer') NOT NULL,
  `score` decimal(5,2) NOT NULL,
  `max_score` int(11) NOT NULL,
  `form_template_id` bigint(20) unsigned DEFAULT NULL,
  `criteria_scores_json` longtext DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `locked` tinyint(1) NOT NULL DEFAULT 1,
  `score_organization_format` decimal(5,2) DEFAULT NULL,
  `score_chapter_one` decimal(5,2) DEFAULT NULL,
  `score_chapter_two` decimal(5,2) DEFAULT NULL,
  `score_chapter_three` decimal(5,2) DEFAULT NULL,
  `score_chapter_four` decimal(5,2) DEFAULT NULL,
  `score_references` decimal(5,2) DEFAULT NULL,
  `score_appendices` decimal(5,2) DEFAULT NULL,
  `score_presentation_skills` decimal(5,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_internship_mark_student_evaluator_stage` (`student_id`,`evaluator_id`,`stage`),
  KEY `idx_internship_mark_stage_student` (`stage`,`student_id`),
  KEY `idx_internship_mark_evaluator` (`evaluator_id`,`submitted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Temporary table structure for view `internship_mark_results`
--

DROP TABLE IF EXISTS `internship_mark_results`;
/*!50001 DROP VIEW IF EXISTS `internship_mark_results`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `internship_mark_results` AS SELECT
 1 AS `student_id`,
  1 AS `coursework_mark`,
  1 AS `presentation_mark`,
  1 AS `final_mark` */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `internship_opportunities`
--

DROP TABLE IF EXISTS `internship_opportunities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `internship_opportunities` (
  `opportunity_id` int(11) NOT NULL AUTO_INCREMENT,
  `employer_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `slots_available` int(11) NOT NULL,
  `academic_year` varchar(9) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `application_deadline` date DEFAULT NULL,
  `location` varchar(150) DEFAULT NULL,
  `supervisor_name` varchar(150) DEFAULT NULL,
  `supervisor_email` varchar(150) DEFAULT NULL,
  `status` enum('open','closed') DEFAULT 'open',
  `posted_by` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`opportunity_id`),
  KEY `posted_by` (`posted_by`),
  KEY `idx_opportunities_employer_id` (`employer_id`),
  KEY `idx_opportunities_status` (`status`),
  CONSTRAINT `internship_opportunities_ibfk_1` FOREIGN KEY (`employer_id`) REFERENCES `employers` (`employer_id`) ON DELETE CASCADE,
  CONSTRAINT `internship_opportunities_ibfk_2` FOREIGN KEY (`posted_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `internship_period_schedules`
--

DROP TABLE IF EXISTS `internship_period_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `internship_period_schedules` (
  `schedule_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `is_current` tinyint(1) NOT NULL DEFAULT 1,
  `started_at` datetime DEFAULT NULL,
  `started_by` int(11) DEFAULT NULL,
  `reminder_sent_at` datetime DEFAULT NULL,
  `started_notifications_sent_at` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `check_in_start` time NOT NULL DEFAULT '07:00:00',
  `check_in_end` time NOT NULL DEFAULT '10:00:00',
  `check_out_start` time NOT NULL DEFAULT '16:00:00',
  `check_out_end` time NOT NULL DEFAULT '19:00:00',
  `minimum_attendance_percentage` decimal(5,2) NOT NULL DEFAULT 75.00,
  PRIMARY KEY (`schedule_id`),
  KEY `idx_internship_period_current` (`is_current`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `internship_placements`
--

DROP TABLE IF EXISTS `internship_placements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `internship_placements` (
  `placement_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `company_name` varchar(150) NOT NULL,
  `company_address` varchar(255) DEFAULT NULL,
  `supervisor_name` varchar(150) DEFAULT NULL,
  `supervisor_email` varchar(150) DEFAULT NULL,
  `supervisor_phone` varchar(20) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `academic_year` varchar(9) DEFAULT NULL,
  `acceptance_letter` varchar(255) NOT NULL,
  `additional_notes` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `resubmission_allowed` tinyint(1) NOT NULL DEFAULT 0,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `admin_remarks` text DEFAULT NULL,
  `submitted_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`placement_id`),
  KEY `reviewed_by` (`reviewed_by`),
  KEY `idx_status` (`status`),
  KEY `idx_faculty` (`faculty_id`),
  KEY `idx_student` (`student_id`),
  CONSTRAINT `internship_placements_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `internship_placements_ibfk_2` FOREIGN KEY (`faculty_id`) REFERENCES `faculties` (`faculty_id`),
  CONSTRAINT `internship_placements_ibfk_3` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `internship_reports`
--

DROP TABLE IF EXISTS `internship_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `internship_reports` (
  `report_id` int(11) NOT NULL AUTO_INCREMENT,
  `internship_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `report_type` enum('mid_internship','final','progress','other') NOT NULL DEFAULT 'mid_internship',
  `file_path` varchar(255) NOT NULL,
  `submission_date` datetime DEFAULT current_timestamp(),
  `status` enum('submitted','reviewed') DEFAULT 'submitted',
  `admin_remarks` text DEFAULT NULL,
  PRIMARY KEY (`report_id`),
  KEY `idx_reports_internship_id` (`internship_id`),
  KEY `idx_reports_student_id` (`student_id`),
  KEY `idx_reports_status` (`status`),
  KEY `idx_report_type` (`report_type`),
  CONSTRAINT `internship_reports_ibfk_1` FOREIGN KEY (`internship_id`) REFERENCES `internships` (`internship_id`) ON DELETE CASCADE,
  CONSTRAINT `internship_reports_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `internship_status_log`
--

DROP TABLE IF EXISTS `internship_status_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `internship_status_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `internship_id` int(11) NOT NULL,
  `old_status` varchar(30) NOT NULL,
  `new_status` varchar(30) NOT NULL,
  `changed_by` int(11) NOT NULL,
  `changed_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `internship_id` (`internship_id`),
  KEY `changed_by` (`changed_by`),
  CONSTRAINT `internship_status_log_ibfk_1` FOREIGN KEY (`internship_id`) REFERENCES `internships` (`internship_id`) ON DELETE CASCADE,
  CONSTRAINT `internship_status_log_ibfk_2` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `internships`
--

DROP TABLE IF EXISTS `internships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `internships` (
  `internship_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `employer_id` int(11) NOT NULL,
  `opportunity_id` int(11) DEFAULT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `academic_year` varchar(9) NOT NULL,
  `upcoming_cycle_id` int(10) unsigned DEFAULT NULL,
  `year_of_study` tinyint(3) unsigned DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `location` varchar(150) NOT NULL,
  `supervisor_name` varchar(150) NOT NULL,
  `supervisor_email` varchar(150) NOT NULL,
  `status` enum('pending','in_progress','completed') NOT NULL,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`internship_id`),
  KEY `opportunity_id` (`opportunity_id`),
  KEY `idx_internships_student_id` (`student_id`),
  KEY `idx_internships_employer_id` (`employer_id`),
  KEY `idx_internships_status` (`status`),
  KEY `idx_internships_academic_year` (`academic_year`),
  KEY `idx_internships_upcoming_cycle` (`upcoming_cycle_id`),
  CONSTRAINT `internships_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `internships_ibfk_2` FOREIGN KEY (`employer_id`) REFERENCES `employers` (`employer_id`) ON DELETE CASCADE,
  CONSTRAINT `internships_ibfk_3` FOREIGN KEY (`opportunity_id`) REFERENCES `internship_opportunities` (`opportunity_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `message` varchar(255) NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`),
  KEY `idx_notifications_user_id` (`user_id`),
  KEY `idx_notifications_is_read` (`is_read`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=109 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `participant_access_group_grants`
--

DROP TABLE IF EXISTS `participant_access_group_grants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `participant_access_group_grants` (
  `grant_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `role` varchar(20) NOT NULL,
  `faculty_id` bigint(20) unsigned DEFAULT NULL,
  `access_until` datetime NOT NULL,
  `reason` text NOT NULL,
  `granted_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`grant_id`),
  KEY `idx_participant_access_group_role_scope_until` (`role`,`faculty_id`,`access_until`),
  KEY `idx_participant_access_group_granted_by` (`granted_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `password_resets`
--

DROP TABLE IF EXISTS `password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_resets` (
  `reset_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`reset_id`),
  UNIQUE KEY `token` (`token`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `password_resets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `presentation_sessions`
--

DROP TABLE IF EXISTS `presentation_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `presentation_sessions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `faculty_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('pending','active','closed') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `active_student_slot` bigint(20) unsigned GENERATED ALWAYS AS (case when `status` = 'active' then `student_id` else NULL end) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_presentation_sessions_active_student` (`active_student_slot`),
  KEY `idx_presentation_sessions_status_created` (`status`,`created_at`),
  KEY `idx_presentation_sessions_student` (`student_id`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `site_settings`
--

DROP TABLE IF EXISTS `site_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `site_settings` (
  `setting_id` tinyint(4) NOT NULL DEFAULT 1,
  `site_name` varchar(150) NOT NULL,
  `site_logo_path` varchar(255) NOT NULL,
  `site_motto` varchar(255) DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`setting_id`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `site_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `students`
--

DROP TABLE IF EXISTS `students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students` (
  `student_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `student_number` varchar(10) NOT NULL,
  `registration_number` varchar(30) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `course` varchar(150) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(150) NOT NULL,
  `resume_path` varchar(255) DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `results_published` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`student_id`),
  UNIQUE KEY `student_number` (`student_number`),
  UNIQUE KEY `registration_number` (`registration_number`),
  KEY `idx_students_student_number` (`student_number`),
  KEY `idx_students_faculty_id` (`faculty_id`),
  KEY `idx_students_user_id` (`user_id`),
  CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `students_ibfk_2` FOREIGN KEY (`faculty_id`) REFERENCES `faculties` (`faculty_id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supervision_log`
--

DROP TABLE IF EXISTS `supervision_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supervision_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `period_id` int(11) NOT NULL,
  `assignment_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`log_id`),
  KEY `idx_period` (`period_id`),
  CONSTRAINT `fk_sl_period` FOREIGN KEY (`period_id`) REFERENCES `supervision_periods` (`period_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supervision_periods`
--

DROP TABLE IF EXISTS `supervision_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supervision_periods` (
  `period_id` int(11) NOT NULL AUTO_INCREMENT,
  `assignment_id` int(11) NOT NULL,
  `period_number` tinyint(4) NOT NULL,
  `period_label` varchar(50) NOT NULL,
  `start_date` date NOT NULL,
  `expected_end_date` date NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  `completed_by` int(11) DEFAULT NULL,
  `status` enum('pending','done','inactive') NOT NULL DEFAULT 'pending',
  `supervisor_comment` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `expired_notified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`period_id`),
  KEY `idx_assignment` (`assignment_id`),
  KEY `idx_status` (`status`),
  CONSTRAINT `fk_sp_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `supervisor_assignments` (`assignment_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supervisor_assignments`
--

DROP TABLE IF EXISTS `supervisor_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supervisor_assignments` (
  `assignment_id` int(11) NOT NULL AUTO_INCREMENT,
  `supervisor_id` int(11) NOT NULL,
  `internship_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` datetime NOT NULL,
  `status` enum('active','completed','cancelled') NOT NULL DEFAULT 'active',
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`assignment_id`),
  UNIQUE KEY `unique_assignment` (`supervisor_id`,`internship_id`),
  KEY `idx_supervisor` (`supervisor_id`),
  KEY `idx_internship` (`internship_id`),
  KEY `fk_sa_admin` (`assigned_by`),
  CONSTRAINT `fk_sa_admin` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sa_internship` FOREIGN KEY (`internship_id`) REFERENCES `internships` (`internship_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sa_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `university_supervisors` (`supervisor_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `university_supervisor_evaluations`
--

DROP TABLE IF EXISTS `university_supervisor_evaluations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `university_supervisor_evaluations` (
  `evaluation_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `internship_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `supervisor_id` bigint(20) unsigned NOT NULL,
  `supervision_number` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `form_template_id` bigint(20) unsigned DEFAULT NULL,
  `form_responses_json` longtext DEFAULT NULL,
  `form_total_score` decimal(6,2) DEFAULT NULL,
  `faculty_id` bigint(20) unsigned NOT NULL,
  `score_technical_learning` tinyint(3) unsigned NOT NULL,
  `remark_technical_learning` varchar(1000) DEFAULT NULL,
  `score_planning_organising` tinyint(3) unsigned NOT NULL,
  `remark_planning_organising` varchar(1000) DEFAULT NULL,
  `score_professionalism` tinyint(3) unsigned NOT NULL,
  `remark_professionalism` varchar(1000) DEFAULT NULL,
  `score_communication` tinyint(3) unsigned NOT NULL,
  `remark_communication` varchar(1000) DEFAULT NULL,
  `score_motivation_commitment` tinyint(3) unsigned NOT NULL,
  `remark_motivation_commitment` varchar(1000) DEFAULT NULL,
  `score_responsiveness_flexibility` tinyint(3) unsigned NOT NULL,
  `remark_responsiveness_flexibility` varchar(1000) DEFAULT NULL,
  `score_analysis_judgement` tinyint(3) unsigned NOT NULL,
  `remark_analysis_judgement` varchar(1000) DEFAULT NULL,
  `general_remarks` text DEFAULT NULL,
  `status` enum('draft','pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `submitted_at` datetime NOT NULL,
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_reason` text DEFAULT NULL,
  PRIMARY KEY (`evaluation_id`),
  UNIQUE KEY `uq_university_supervisor_evaluations_assignment_round` (`internship_id`,`supervisor_id`,`supervision_number`),
  KEY `idx_university_supervisor_evaluations_faculty_status` (`faculty_id`,`status`,`submitted_at`),
  KEY `idx_university_supervisor_evaluations_supervisor` (`supervisor_id`,`submitted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `university_supervisors`
--

DROP TABLE IF EXISTS `university_supervisors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `university_supervisors` (
  `supervisor_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `staff_id` varchar(50) DEFAULT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `department` varchar(150) DEFAULT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `title` varchar(50) DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`supervisor_id`),
  UNIQUE KEY `unique_email` (`email`),
  KEY `idx_user` (`user_id`),
  KEY `idx_faculty` (`faculty_id`),
  CONSTRAINT `fk_supervisor_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supervisor_messages`
--

DROP TABLE IF EXISTS `supervisor_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supervisor_messages` (
  `message_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `assignment_id` int(11) NOT NULL,
  `internship_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `supervisor_id` int(11) NOT NULL,
  `message_body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `read_at` datetime DEFAULT NULL,
  PRIMARY KEY (`message_id`),
  KEY `idx_supervisor_messages_inbox` (`supervisor_id`,`read_at`,`created_at`),
  KEY `idx_supervisor_messages_student` (`student_id`,`created_at`),
  CONSTRAINT `fk_supervisor_messages_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `supervisor_assignments` (`assignment_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_supervisor_messages_internship` FOREIGN KEY (`internship_id`) REFERENCES `internships` (`internship_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_supervisor_messages_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_supervisor_messages_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `university_supervisors` (`supervisor_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supervisor_message_replies`
--

DROP TABLE IF EXISTS `supervisor_message_replies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supervisor_message_replies` (
  `reply_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `message_id` bigint(20) unsigned NOT NULL,
  `supervisor_id` int(11) NOT NULL,
  `reply_body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reply_id`),
  KEY `idx_supervisor_message_replies_thread` (`message_id`,`created_at`),
  CONSTRAINT `fk_supervisor_message_replies_message` FOREIGN KEY (`message_id`) REFERENCES `supervisor_messages` (`message_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_supervisor_message_replies_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `university_supervisors` (`supervisor_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `upcoming_internship_cycles`
--

DROP TABLE IF EXISTS `upcoming_internship_cycles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `upcoming_internship_cycles` (
  `cycle_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `academic_year` varchar(20) NOT NULL,
  `target_year_of_study` tinyint(3) unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `requirements` text DEFAULT NULL,
  `additional_information` text DEFAULT NULL,
  `email_sent_count` int(10) unsigned NOT NULL DEFAULT 0,
  `email_failed_count` int(10) unsigned NOT NULL DEFAULT 0,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`cycle_id`),
  UNIQUE KEY `uq_upcoming_cycle_year_study` (`academic_year`,`target_year_of_study`),
  KEY `idx_upcoming_cycle_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_access_extensions`
--

DROP TABLE IF EXISTS `user_access_extensions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_access_extensions` (
  `extension_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `access_until` datetime NOT NULL,
  `reason` text NOT NULL,
  `granted_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`extension_id`),
  KEY `idx_access_extensions_user_until` (`user_id`,`access_until`),
  KEY `idx_access_extensions_granted_by` (`granted_by`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_tokens`
--

DROP TABLE IF EXISTS `user_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_tokens` (
  `token_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `token` (`token`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `user_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(150) NOT NULL,
  `full_name` varchar(150) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','employer','student','supervisor') NOT NULL,
  `admin_scope` enum('main','faculty') DEFAULT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `status` enum('active','disabled') DEFAULT 'active',
  `profile_photo` varchar(255) DEFAULT NULL,
  `force_password_change` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `deleted_at` datetime DEFAULT NULL,
  `two_factor_enabled` tinyint(1) DEFAULT 0,
  `two_factor_secret` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`),
  KEY `created_by` (`created_by`),
  KEY `idx_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_status` (`status`),
  KEY `idx_users_faculty_id` (`faculty_id`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculties` (`faculty_id`) ON DELETE SET NULL,
  CONSTRAINT `users_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=38 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Final view structure for view `internship_mark_results`
--

/*!50001 DROP VIEW IF EXISTS `internship_mark_results`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `internship_mark_results` AS select `completed`.`student_id` AS `student_id`,`completed`.`coursework_mark` AS `coursework_mark`,`completed`.`presentation_mark` AS `presentation_mark`,case when `completed`.`coursework_mark` is not null and `completed`.`presentation_mark` is not null then `completed`.`coursework_mark` + `completed`.`presentation_mark` else NULL end AS `final_mark` from (select `stage_marks`.`student_id` AS `student_id`,max(case when `stage_marks`.`stage` = 'coursework' then `stage_marks`.`rounded_average` end) AS `coursework_mark`,max(case when `stage_marks`.`stage` = 'presentation' then `stage_marks`.`rounded_average` end) AS `presentation_mark` from (select `internship_mark_evaluations`.`student_id` AS `student_id`,`internship_mark_evaluations`.`stage` AS `stage`,round(avg(`internship_mark_evaluations`.`score`),0) AS `rounded_average` from `internship_mark_evaluations` where `internship_mark_evaluations`.`locked` = 1 group by `internship_mark_evaluations`.`student_id`,`internship_mark_evaluations`.`stage` having count(0) = 3) `stage_marks` group by `stage_marks`.`student_id`) `completed` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-17 20:54:47
