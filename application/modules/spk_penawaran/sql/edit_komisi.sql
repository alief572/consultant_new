-- Fitur Edit Komisi SPK (untuk SPK yang sudah terkunci: Waiting Approval / Approved)
-- Aman dijalankan berulang kali.

-- 1. Tabel log perubahan komisi
CREATE TABLE IF NOT EXISTS `kons_tr_spk_komisi_log` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `id_spk_penawaran` VARCHAR(50) NOT NULL,
  `data_lama` TEXT,
  `data_baru` TEXT,
  `alasan` TEXT NOT NULL,
  `created_by` VARCHAR(50) DEFAULT NULL,
  `created_date` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `id_spk_penawaran` (`id_spk_penawaran`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Permission. Berikan ke user/group yang boleh edit komisi lewat menu permission.
-- id_menu / nm_menu disamakan dengan SPK_penawaran.View supaya satu grup di UI permission.
INSERT INTO `permissions` (`nm_permission`, `ket`, `id_menu`, `nm_menu`, `created_on`, `created_by`)
SELECT 'SPK_penawaran.EditKomisi', 'Edit Komisi',
  (SELECT p.id_menu FROM permissions p WHERE p.nm_permission = 'SPK_penawaran.View' LIMIT 1),
  (SELECT p.nm_menu FROM permissions p WHERE p.nm_permission = 'SPK_penawaran.View' LIMIT 1),
  NOW(), 'system' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE nm_permission = 'SPK_penawaran.EditKomisi');
