-- Modul Activity Log. Jalankan di database aplikasi (default: db_consultant_new).
-- Aman dijalankan berulang kali.

-- 1. Tabel catatan. ref_id bertipe teks karena banyak ID memuat huruf dan garis miring.
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module` VARCHAR(100) NOT NULL,
  `action` VARCHAR(30) NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `ref_table` VARCHAR(100) DEFAULT NULL,
  `ref_id` VARCHAR(100) DEFAULT NULL,
  `ref_no` VARCHAR(100) DEFAULT NULL,
  `data` LONGTEXT DEFAULT NULL COMMENT 'JSON: old, new, detail_changes',
  `created_by` INT DEFAULT NULL COMMENT 'users.id_user; NULL = Sistem',
  `created_date` DATETIME NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_activity_logs_date` (`created_date`),
  KEY `idx_activity_logs_module` (`module`, `created_date`),
  KEY `idx_activity_logs_ref` (`ref_table`, `ref_id`),
  KEY `idx_activity_logs_user` (`created_by`, `created_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Menu. Level utama, karena submenu Settings tidak tampil untuk non-admin.
INSERT INTO `menus` (`title`, `link`, `icon`, `group_menu`, `parent_id`, `permission_id`, `status`, `order`, `created_on`)
SELECT 'Activity Log', 'activity_log', 'fa fa-history', 1, 0, 0, 1, 98, NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `menus` WHERE `link` = 'activity_log');

-- 3. Izin. Group admin lolos otomatis; pengguna lain diberi izin lewat menu Permissions atau Users.
INSERT INTO `permissions` (`nm_permission`, `ket`, `id_menu`, `nm_menu`, `created_on`, `created_by`)
SELECT 'Activity_Log.View', 'View', m.`id`, 'Activity Log', NOW(), 'system'
FROM `menus` m
WHERE m.`link` = 'activity_log'
  AND NOT EXISTS (SELECT 1 FROM `permissions` WHERE `nm_permission` = 'Activity_Log.View')
LIMIT 1;

UPDATE `menus`
SET `permission_id` = (SELECT `id_permission` FROM `permissions` WHERE `nm_permission` = 'Activity_Log.View' LIMIT 1)
WHERE `link` = 'activity_log';
