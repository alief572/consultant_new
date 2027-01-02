-- Masa berlaku password 3 bulan. NULL berarti user wajib ganti password.
-- Jalankan satu kali di db_consultant_new, SEBELUM kode fitur ini naik.
-- Rollback: ALTER TABLE `users` DROP COLUMN `password_changed_at`;
ALTER TABLE `users`
  ADD COLUMN `password_changed_at` DATETIME NULL DEFAULT NULL AFTER `password`;
