-- CampusFix v2.1 Non-Destructive Idempotent Category Expansion Migration
-- Target: MySQL 8.4+, InnoDB, utf8mb4_unicode_ci
-- Preserves all 7 existing categories untouched and adds 9 realistic campus maintenance categories.

INSERT IGNORE INTO categories (name, description) VALUES
    ('Audio / Visual', 'Projectors, smartboards, classroom speakers, and microphones'),
    ('Doors, Locks & Windows', 'Broken locks, door closers, hinges, handles, and window glass'),
    ('Grounds & Exterior', 'Walkways, landscaping, drainage, parking, and campus signage'),
    ('HVAC / Air Conditioning', 'Air conditioning units, ventilation, heating, and ceiling fans'),
    ('Janitorial & Sanitation', 'Spills, waste disposal, restroom supplies, and deep cleaning'),
    ('Lighting', 'Classroom and hallway lights, ballasts, switches, and exterior lamps'),
    ('Network & Wi-Fi', 'Wi-Fi access points, Ethernet ports, and campus connectivity issues'),
    ('Pest Control', 'Insects, rodents, and campus pest management issues'),
    ('Safety & Security', 'Fire extinguishers, emergency exits, railings, alarms, and CCTV');
