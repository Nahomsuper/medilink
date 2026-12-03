<?php
/**
 * Applies the AI chat / clinic session upgrade to an existing MediLink database.
 * Safe to run multiple times. CLI: php database/ai_upgrade.php
 */
require_once __DIR__ . '/../config/database.php';

$cli = PHP_SAPI === 'cli';
if (!$cli) { header('Content-Type: text/html; charset=utf-8'); echo '<pre>'; }

$ddl = [
    'CREATE TABLE IF NOT EXISTS `ai_conversations` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `user_id` INT UNSIGNED NOT NULL,
      `role` VARCHAR(20) NOT NULL,
      `title` VARCHAR(200) NOT NULL DEFAULT "New chat",
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_ai_conv_user` (`user_id`, `updated_at`),
      CONSTRAINT `fk_ai_conv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'CREATE TABLE IF NOT EXISTS `ai_messages` (
      `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      `conversation_id` INT UNSIGNED NOT NULL,
      `sender` ENUM("user","assistant") NOT NULL,
      `message` TEXT NOT NULL,
      `links` TEXT DEFAULT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_ai_msg_conv` (`conversation_id`, `id`),
      CONSTRAINT `fk_ai_msg_conv` FOREIGN KEY (`conversation_id`) REFERENCES `ai_conversations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'CREATE TABLE IF NOT EXISTS `clinic_sessions` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `doctor_id` INT UNSIGNED NOT NULL,
      `title` VARCHAR(180) NOT NULL,
      `purpose` TEXT DEFAULT NULL,
      `session_date` DATE NOT NULL,
      `start_time` TIME NOT NULL,
      `end_time` TIME NOT NULL,
      `capacity` INT UNSIGNED NOT NULL DEFAULT 1,
      `status` ENUM("scheduled","completed","cancelled") NOT NULL DEFAULT "scheduled",
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_session_doctor_date` (`doctor_id`, `session_date`),
      CONSTRAINT `fk_session_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
];

foreach ($ddl as $sql) {
    $mysqli->query($sql);
}

function columnExists(mysqli $db, string $table, string $column): bool
{
    $stmt = $db->prepare('SELECT COUNT(*) AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $c = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    return $c > 0;
}

function constraintExists(mysqli $db, string $table, string $name): bool
{
    $stmt = $db->prepare('SELECT COUNT(*) AS c FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?');
    $stmt->bind_param('ss', $table, $name);
    $stmt->execute();
    $c = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    return $c > 0;
}

if (!columnExists($mysqli, 'appointments', 'session_id')) {
    $mysqli->query('ALTER TABLE `appointments` ADD COLUMN `session_id` INT UNSIGNED DEFAULT NULL AFTER `department_id`');
    echo "Added appointments.session_id\n";
}
if (!constraintExists($mysqli, 'appointments', 'fk_apt_session')) {
    $mysqli->query('ALTER TABLE `appointments` ADD CONSTRAINT `fk_apt_session` FOREIGN KEY (`session_id`) REFERENCES `clinic_sessions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE');
    echo "Added session foreign key\n";
}

echo "AI upgrade complete.\n";
if (!$cli) { echo '<a href="../index.php">Back to MediLink</a></pre>'; }
