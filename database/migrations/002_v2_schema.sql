-- CampusFix v1 -> v2.0 Non-Destructive Idempotent Schema Migration
-- Target: MySQL 8.4+, InnoDB, utf8mb4_unicode_ci
-- Preserves all existing `users` and `maintenance_requests` rows while
-- upgrading to the v2.0 7-table schema with soft-deactivation and RESTRICT FKs.

-- ============================================================================
-- 1. Upgrade `users` table
-- ============================================================================

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('student','teacher','staff','maintenance','admin') NOT NULL DEFAULT 'student',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY users_email_unique (email),
    KEY idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE users
SET role = 'student'
WHERE role IS NULL OR role NOT IN ('student','teacher','staff','maintenance','admin');

ALTER TABLE users
    MODIFY COLUMN role ENUM('student','teacher','staff','maintenance','admin') NOT NULL DEFAULT 'student';

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'status'
        ),
        'SELECT 1',
        'ALTER TABLE users ADD COLUMN status ENUM(''active'',''inactive'') NOT NULL DEFAULT ''active'' AFTER role'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'updated_at'
        ),
        'SELECT 1',
        'ALTER TABLE users ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND INDEX_NAME = 'idx_users_role_status'
        ),
        'SELECT 1',
        'ALTER TABLE users ADD KEY idx_users_role_status (role, status)'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================================
-- 2. Create `categories` table & seed 7 default active categories
-- ============================================================================

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_categories_name (name),
    KEY idx_categories_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO categories (name, description) VALUES
    ('Plumbing', 'Water leaks, clogged drains, faucets, restrooms, and piping issues'),
    ('Electrical', 'Lighting, outlets, switches, circuit breakers, and power issues'),
    ('Furniture', 'Desks, chairs, tables, cabinets, and classroom or office furnishings'),
    ('Classroom', 'Whiteboards, projectors, doors, windows, and instructional room fixtures'),
    ('Computer Equipment', 'Workstations, monitors, lab PCs, printers, and AV hardware'),
    ('Facility', 'HVAC, air conditioning, roofing, flooring, signage, and general building maintenance'),
    ('Other', 'General maintenance requests that do not fit another category');

-- ============================================================================
-- 3. Upgrade `maintenance_requests` table (non-destructive backfill)
-- ============================================================================

CREATE TABLE IF NOT EXISTS maintenance_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_number VARCHAR(32) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    location VARCHAR(255) NOT NULL,
    problem_title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium',
    status ENUM('Pending','In Progress','Completed') NOT NULL DEFAULT 'Pending',
    assigned_to INT UNSIGNED NULL DEFAULT NULL,
    completed_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_mr_request_number (request_number),
    KEY idx_mr_user_created (user_id, created_at),
    KEY idx_mr_category (category_id),
    KEY idx_mr_status_created (status, created_at),
    KEY idx_mr_assigned_status (assigned_to, status),
    KEY idx_mr_completed_by (completed_by),
    KEY idx_mr_location_cat (location, category_id),
    CONSTRAINT fk_mr_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_mr_category
        FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_mr_assigned_to
        FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_mr_completed_by
        FOREIGN KEY (completed_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3a. request_number
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'request_number'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN request_number VARCHAR(32) NULL AFTER id'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE maintenance_requests
SET request_number = CONCAT('MR-', YEAR(created_at), '-', LPAD(id, 5, '0'))
WHERE request_number IS NULL OR request_number = '';

ALTER TABLE maintenance_requests
    MODIFY COLUMN request_number VARCHAR(32) NOT NULL;

-- 3b. category_id (backfill from legacy problem_type when present)
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'category_id'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN category_id INT UNSIGNED NULL AFTER user_id'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'problem_type'
        ),
        'UPDATE maintenance_requests mr
         LEFT JOIN categories c ON LOWER(TRIM(mr.problem_type)) = LOWER(c.name)
         LEFT JOIN categories fallback ON fallback.name = ''Other''
         SET mr.category_id = COALESCE(c.id, fallback.id)
         WHERE mr.category_id IS NULL',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE maintenance_requests mr
JOIN categories fallback ON fallback.name = 'Other'
SET mr.category_id = fallback.id
WHERE mr.category_id IS NULL;

ALTER TABLE maintenance_requests
    MODIFY COLUMN category_id INT UNSIGNED NOT NULL;

-- 3c. problem_title (backfill from legacy problem_type/description when present)
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'problem_title'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN problem_title VARCHAR(150) NULL AFTER location'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'problem_type'
        ),
        'UPDATE maintenance_requests
         SET problem_title = LEFT(CONCAT(TRIM(problem_type), '' - '', TRIM(location)), 150)
         WHERE problem_title IS NULL OR problem_title = ''''',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE maintenance_requests
SET problem_title = COALESCE(NULLIF(LEFT(TRIM(description), 150), ''), 'Maintenance Request')
WHERE problem_title IS NULL OR problem_title = '';

ALTER TABLE maintenance_requests
    MODIFY COLUMN problem_title VARCHAR(150) NOT NULL;

-- 3d. priority
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'priority'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN priority ENUM(''Low'',''Medium'',''High'',''Urgent'') NOT NULL DEFAULT ''Medium'' AFTER description'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3e. status
UPDATE maintenance_requests
SET status = 'Pending'
WHERE status IS NULL OR status NOT IN ('Pending','In Progress','Completed');

ALTER TABLE maintenance_requests
    MODIFY COLUMN status ENUM('Pending','In Progress','Completed') NOT NULL DEFAULT 'Pending';

-- 3f. assigned_to & completed_by ordering
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'assigned_to'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN assigned_to INT UNSIGNED NULL DEFAULT NULL AFTER status'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE maintenance_requests
    MODIFY COLUMN completed_by INT UNSIGNED NULL DEFAULT NULL AFTER assigned_to;

-- 3g. updated_at & completed_at
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'updated_at'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'completed_at'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD COLUMN completed_at TIMESTAMP NULL DEFAULT NULL AFTER updated_at'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE maintenance_requests
SET completed_at = created_at
WHERE status = 'Completed' AND completed_at IS NULL;

-- ============================================================================
-- 4. Create new v2 tables (`maintenance_updates`, `attachments`, `notifications`, `login_attempts`)
-- ============================================================================

CREATE TABLE IF NOT EXISTS maintenance_updates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    old_status ENUM('Pending','In Progress','Completed') NULL DEFAULT NULL,
    new_status ENUM('Pending','In Progress','Completed') NULL DEFAULT NULL,
    notes TEXT NULL,
    is_internal TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mu_request_created (request_id, created_at),
    KEY idx_mu_user (user_id),
    CONSTRAINT fk_mu_request
        FOREIGN KEY (request_id) REFERENCES maintenance_requests (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_mu_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attachments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_name VARCHAR(128) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(64) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    uploaded_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_att_file_name (file_name),
    KEY idx_att_request (request_id),
    KEY idx_att_uploaded_by (uploaded_by),
    CONSTRAINT fk_att_request
        FOREIGN KEY (request_id) REFERENCES maintenance_requests (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_att_uploaded_by
        FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    request_id INT UNSIGNED NULL DEFAULT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notif_user_read_created (user_id, is_read, created_at),
    KEY idx_notif_request (request_id),
    CONSTRAINT fk_notif_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notif_request
        FOREIGN KEY (request_id) REFERENCES maintenance_requests (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address VARCHAR(45) NOT NULL,
    email_hash CHAR(64) NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_la_ip_time (ip_address, attempted_at),
    KEY idx_la_email_time (email_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserve any legacy v1 image_path rows in `attachments` before removing the column
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'image_path'
        ),
        'INSERT IGNORE INTO attachments (request_id, original_name, file_name, file_path, mime_type, file_size, uploaded_by, created_at)
         SELECT
             mr.id,
             SUBSTRING_INDEX(mr.image_path, ''/'', -1),
             LEFT(SUBSTRING_INDEX(mr.image_path, ''/'', -1), 128),
             mr.image_path,
             ''application/octet-stream'',
             0,
             mr.user_id,
             mr.created_at
         FROM maintenance_requests mr
         WHERE mr.image_path IS NOT NULL AND TRIM(mr.image_path) <> ''''',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Backfill initial maintenance_updates row for any migrated requests lacking history
INSERT INTO maintenance_updates (request_id, user_id, old_status, new_status, notes, is_internal, created_at)
SELECT mr.id, mr.user_id, NULL, mr.status, 'Migrated from CampusFix v1 schema.', 0, mr.created_at
FROM maintenance_requests mr
WHERE NOT EXISTS (
    SELECT 1 FROM maintenance_updates mu WHERE mu.request_id = mr.id
);

-- ============================================================================
-- 5. Replace legacy v1 FKs/indexes/columns on `maintenance_requests` with v2 contract
-- ============================================================================

-- Drop legacy FKs
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND CONSTRAINT_NAME = 'maintenance_requests_user_fk'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ),
        'ALTER TABLE maintenance_requests DROP FOREIGN KEY maintenance_requests_user_fk',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND CONSTRAINT_NAME = 'maintenance_requests_completed_by_fk'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ),
        'ALTER TABLE maintenance_requests DROP FOREIGN KEY maintenance_requests_completed_by_fk',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Drop legacy indexes
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'maintenance_requests_grouping'
        ),
        'ALTER TABLE maintenance_requests DROP INDEX maintenance_requests_grouping',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'maintenance_requests_user_id'
        ),
        'ALTER TABLE maintenance_requests DROP INDEX maintenance_requests_user_id',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'maintenance_requests_completed_by'
        ),
        'ALTER TABLE maintenance_requests DROP INDEX maintenance_requests_completed_by',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Drop legacy columns after data backfill
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'problem_type'
        ),
        'ALTER TABLE maintenance_requests DROP COLUMN problem_type',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND COLUMN_NAME = 'image_path'
        ),
        'ALTER TABLE maintenance_requests DROP COLUMN image_path',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add v2 indexes on `maintenance_requests`
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'uk_mr_request_number'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD UNIQUE KEY uk_mr_request_number (request_number)'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'idx_mr_user_created'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD KEY idx_mr_user_created (user_id, created_at)'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'idx_mr_category'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD KEY idx_mr_category (category_id)'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'idx_mr_status_created'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD KEY idx_mr_status_created (status, created_at)'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'idx_mr_assigned_status'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD KEY idx_mr_assigned_status (assigned_to, status)'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'idx_mr_completed_by'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD KEY idx_mr_completed_by (completed_by)'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND INDEX_NAME = 'idx_mr_location_cat'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD KEY idx_mr_location_cat (location, category_id)'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add v2 foreign keys on `maintenance_requests`
SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND CONSTRAINT_NAME = 'fk_mr_user'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD CONSTRAINT fk_mr_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND CONSTRAINT_NAME = 'fk_mr_category'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD CONSTRAINT fk_mr_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT ON UPDATE CASCADE'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND CONSTRAINT_NAME = 'fk_mr_assigned_to'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD CONSTRAINT fk_mr_assigned_to FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        EXISTS(
            SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
              AND TABLE_NAME = 'maintenance_requests'
              AND CONSTRAINT_NAME = 'fk_mr_completed_by'
              AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ),
        'SELECT 1',
        'ALTER TABLE maintenance_requests ADD CONSTRAINT fk_mr_completed_by FOREIGN KEY (completed_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
