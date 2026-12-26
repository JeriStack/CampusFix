-- CampusFix v2.0 Development Seed Data
-- DEV-ONLY: Do NOT execute in production environments.
-- This script never inserts users or hardcoded passwords. It seeds default
-- categories and sample requests/updates/notifications only when existing
-- active users are already present in `users`.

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

-- Resolve existing active users by role (without creating accounts or credentials)
SET @reporter_id := (
    SELECT id FROM users
    WHERE status = 'active' AND role IN ('student', 'teacher', 'staff')
    ORDER BY id ASC
    LIMIT 1
);
SET @reporter_id := COALESCE(
    @reporter_id,
    (SELECT id FROM users WHERE status = 'active' ORDER BY id ASC LIMIT 1)
);

SET @maintainer_id := (
    SELECT id FROM users
    WHERE status = 'active' AND role = 'maintenance'
    ORDER BY id ASC
    LIMIT 1
);
SET @maintainer_id := COALESCE(
    @maintainer_id,
    (SELECT id FROM users WHERE status = 'active' AND role = 'admin' ORDER BY id ASC LIMIT 1),
    @reporter_id
);

SET @cat_electrical := (SELECT id FROM categories WHERE name = 'Electrical' LIMIT 1);
SET @cat_plumbing   := (SELECT id FROM categories WHERE name = 'Plumbing' LIMIT 1);
SET @cat_computer   := (SELECT id FROM categories WHERE name = 'Computer Equipment' LIMIT 1);

-- Sample Request 1: Pending
INSERT IGNORE INTO maintenance_requests (
    request_number, user_id, category_id, location, problem_title, description,
    priority, status, assigned_to, completed_by, completed_at
)
SELECT
    'MR-2026-00001',
    @reporter_id,
    @cat_electrical,
    'Academic Building B - Room 204',
    'Flickering overhead LED panel',
    'Two ceiling LED panels near the front whiteboard flicker continuously during class.',
    'High',
    'Pending',
    NULL,
    NULL,
    NULL
FROM DUAL
WHERE @reporter_id IS NOT NULL AND @cat_electrical IS NOT NULL;

-- Sample Request 2: In Progress
INSERT IGNORE INTO maintenance_requests (
    request_number, user_id, category_id, location, problem_title, description,
    priority, status, assigned_to, completed_by, completed_at
)
SELECT
    'MR-2026-00002',
    @reporter_id,
    @cat_plumbing,
    'Science Wing - Lab 102',
    'Leaking shutoff valve under sink',
    'Water steadily drips from the cold-water shutoff valve underneath the east wash station.',
    'Urgent',
    'In Progress',
    @maintainer_id,
    NULL,
    NULL
FROM DUAL
WHERE @reporter_id IS NOT NULL AND @cat_plumbing IS NOT NULL;

-- Sample Request 3: Completed
INSERT IGNORE INTO maintenance_requests (
    request_number, user_id, category_id, location, problem_title, description,
    priority, status, assigned_to, completed_by, completed_at
)
SELECT
    'MR-2026-00003',
    @reporter_id,
    @cat_computer,
    'IT Center - Room 305',
    'Projector HDMI wall plate loose',
    'The HDMI wall input near the instructor podium intermittently disconnects when bumped.',
    'Medium',
    'Completed',
    @maintainer_id,
    @maintainer_id,
    CURRENT_TIMESTAMP
FROM DUAL
WHERE @reporter_id IS NOT NULL AND @cat_computer IS NOT NULL;

SET @req1_id := (SELECT id FROM maintenance_requests WHERE request_number = 'MR-2026-00001' LIMIT 1);
SET @req2_id := (SELECT id FROM maintenance_requests WHERE request_number = 'MR-2026-00002' LIMIT 1);
SET @req3_id := (SELECT id FROM maintenance_requests WHERE request_number = 'MR-2026-00003' LIMIT 1);

-- Sample Maintenance Updates (idempotent)
INSERT INTO maintenance_updates (request_id, user_id, old_status, new_status, notes, is_internal)
SELECT @req1_id, @reporter_id, NULL, 'Pending', 'Request submitted via CampusFix portal.', 0
FROM DUAL
WHERE @req1_id IS NOT NULL AND @reporter_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM maintenance_updates
      WHERE request_id = @req1_id AND old_status IS NULL AND new_status = 'Pending'
  );

INSERT INTO maintenance_updates (request_id, user_id, old_status, new_status, notes, is_internal)
SELECT @req2_id, @reporter_id, NULL, 'Pending', 'Request submitted via CampusFix portal.', 0
FROM DUAL
WHERE @req2_id IS NOT NULL AND @reporter_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM maintenance_updates
      WHERE request_id = @req2_id AND old_status IS NULL AND new_status = 'Pending'
  );

INSERT INTO maintenance_updates (request_id, user_id, old_status, new_status, notes, is_internal)
SELECT @req2_id, @maintainer_id, 'Pending', 'In Progress', 'Technician dispatched; replacement valve ordered from stockroom.', 0
FROM DUAL
WHERE @req2_id IS NOT NULL AND @maintainer_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM maintenance_updates
      WHERE request_id = @req2_id AND old_status = 'Pending' AND new_status = 'In Progress'
  );

INSERT INTO maintenance_updates (request_id, user_id, old_status, new_status, notes, is_internal)
SELECT @req3_id, @reporter_id, NULL, 'Pending', 'Request submitted via CampusFix portal.', 0
FROM DUAL
WHERE @req3_id IS NOT NULL AND @reporter_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM maintenance_updates
      WHERE request_id = @req3_id AND old_status IS NULL AND new_status = 'Pending'
  );

INSERT INTO maintenance_updates (request_id, user_id, old_status, new_status, notes, is_internal)
SELECT @req3_id, @maintainer_id, 'Pending', 'In Progress', 'Inspecting HDMI wall plate and cable harness.', 1
FROM DUAL
WHERE @req3_id IS NOT NULL AND @maintainer_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM maintenance_updates
      WHERE request_id = @req3_id AND old_status = 'Pending' AND new_status = 'In Progress'
  );

INSERT INTO maintenance_updates (request_id, user_id, old_status, new_status, notes, is_internal)
SELECT @req3_id, @maintainer_id, 'In Progress', 'Completed', 'Replaced HDMI wall coupler and verified video output.', 0
FROM DUAL
WHERE @req3_id IS NOT NULL AND @maintainer_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM maintenance_updates
      WHERE request_id = @req3_id AND old_status = 'In Progress' AND new_status = 'Completed'
  );

-- Sample Notifications (idempotent)
INSERT INTO notifications (user_id, request_id, title, message, is_read, read_at)
SELECT
    @reporter_id,
    @req2_id,
    'Request MR-2026-00002 is now In Progress',
    'A maintenance technician has been assigned to your plumbing request in Science Wing - Lab 102.',
    0,
    NULL
FROM DUAL
WHERE @req2_id IS NOT NULL AND @reporter_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM notifications
      WHERE user_id = @reporter_id
        AND request_id = @req2_id
        AND title = 'Request MR-2026-00002 is now In Progress'
  );

INSERT INTO notifications (user_id, request_id, title, message, is_read, read_at)
SELECT
    @reporter_id,
    @req3_id,
    'Request MR-2026-00003 Completed',
    'Your computer equipment request in IT Center - Room 305 has been completed.',
    1,
    CURRENT_TIMESTAMP
FROM DUAL
WHERE @req3_id IS NOT NULL AND @reporter_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM notifications
      WHERE user_id = @reporter_id
        AND request_id = @req3_id
        AND title = 'Request MR-2026-00003 Completed'
  );
