-- CampusFix v2.0 Database Schema (MySQL 8.4+, InnoDB, utf8mb4_unicode_ci)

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
    ('Other', 'General maintenance requests that do not fit another category'),
    ('Audio / Visual', 'Projectors, smartboards, classroom speakers, and microphones'),
    ('Doors, Locks & Windows', 'Broken locks, door closers, hinges, handles, and window glass'),
    ('Grounds & Exterior', 'Walkways, landscaping, drainage, parking, and campus signage'),
    ('HVAC / Air Conditioning', 'Air conditioning units, ventilation, heating, and ceiling fans'),
    ('Janitorial & Sanitation', 'Spills, waste disposal, restroom supplies, and deep cleaning'),
    ('Lighting', 'Classroom and hallway lights, ballasts, switches, and exterior lamps'),
    ('Network & Wi-Fi', 'Wi-Fi access points, Ethernet ports, and campus connectivity issues'),
    ('Pest Control', 'Insects, rodents, and campus pest management issues'),
    ('Safety & Security', 'Fire extinguishers, emergency exits, railings, alarms, and CCTV');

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
