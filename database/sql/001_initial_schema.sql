-- MariaDB initial schema. Select your EMPTY task_tracker database before importing.
-- Alternative to `php artisan migrate`, NOT an additional step.
-- All timestamps are UTC. No account or user table is needed.

CREATE TABLE migrations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    migration VARCHAR(255) NOT NULL,
    batch INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    body TEXT NOT NULL,
    context TEXT NULL,
    urgent TINYINT(1) NOT NULL DEFAULT 0,
    due_at DATETIME NULL,
    completed_at DATETIME NULL,
    completion_comment TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    KEY tasks_queue_index (completed_at, urgent, due_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO migrations (migration, batch)
VALUES ('2026_12_10_000000_create_tasks_table', 1);
