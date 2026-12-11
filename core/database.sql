-- ============================================================================
-- HouseRent (houserent.app) — MySQL Database Schema & Realistic Demo Seed Data
-- ============================================================================

CREATE DATABASE IF NOT EXISTS houserent
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE houserent;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS payout_requests;
DROP TABLE IF EXISTS point_transactions;
DROP TABLE IF EXISTS status_reports;
DROP TABLE IF EXISTS team_up_requests;
DROP TABLE IF EXISTS team_ups;
DROP TABLE IF EXISTS listing_images;
DROP TABLE IF EXISTS listings;
DROP TABLE IF EXISTS locations;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. Users (House Hunters, Contributors/Scouts, System Admins)
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    phone VARCHAR(30) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user', 'contributor', 'admin') NOT NULL DEFAULT 'user',
    points_balance INT NOT NULL DEFAULT 0,
    mfs_number VARCHAR(30) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_users_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Cascading Locations (Country -> Division -> City -> Area)
-- ----------------------------------------------------------------------------
CREATE TABLE locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parent_id INT NULL,
    level ENUM('country', 'division', 'city', 'area') NOT NULL,
    name VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_locations_parent_level (parent_id, level),
    CONSTRAINT fk_locations_parent
        FOREIGN KEY (parent_id) REFERENCES locations(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Rental Listings (Active + Grayed-Out Historical Vacancy Archive)
-- ----------------------------------------------------------------------------
CREATE TABLE listings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    country_id INT NOT NULL,
    division_id INT NOT NULL,
    city_id INT NOT NULL,
    area_id INT NOT NULL,
    title VARCHAR(180) NOT NULL,
    category ENUM('flat', 'bachelor', 'office', 'room_sublet', 'godown_sublet') NOT NULL DEFAULT 'flat',
    monthly_rent INT NOT NULL,
    advance_deposit INT NOT NULL DEFAULT 0,
    bedrooms TINYINT NOT NULL DEFAULT 1,
    bathrooms TINYINT NOT NULL DEFAULT 1,
    floor_info VARCHAR(50) NOT NULL DEFAULT '',
    address_line VARCHAR(255) NOT NULL,
    landlord_phone VARCHAR(30) NOT NULL,
    normalized_phone VARCHAR(20) NOT NULL,
    description TEXT NULL,
    status ENUM('pending', 'active', 'grayed_out', 'rejected') NOT NULL DEFAULT 'active',
    phone_views INT NOT NULL DEFAULT 0,
    marked_rented_at DATETIME NULL,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_listings_normalized_phone (normalized_phone),
    INDEX idx_listings_status_area (status, area_id),
    INDEX idx_listings_category_rent (category, monthly_rent),
    CONSTRAINT fk_listings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_listings_country FOREIGN KEY (country_id) REFERENCES locations(id),
    CONSTRAINT fk_listings_division FOREIGN KEY (division_id) REFERENCES locations(id),
    CONSTRAINT fk_listings_city FOREIGN KEY (city_id) REFERENCES locations(id),
    CONSTRAINT fk_listings_area FOREIGN KEY (area_id) REFERENCES locations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Listing Images (Signboard + Optional Exterior/Interior + Auto-Merged)
-- ----------------------------------------------------------------------------
CREATE TABLE listing_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    image_type ENUM('signboard', 'exterior', 'interior') NOT NULL DEFAULT 'signboard',
    uploaded_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_listing_images_listing (listing_id),
    CONSTRAINT fk_listing_images_listing
        FOREIGN KEY (listing_id) REFERENCES listings(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_listing_images_user
        FOREIGN KEY (uploaded_by) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Co-Tenant Team-Up Groups
-- ----------------------------------------------------------------------------
CREATE TABLE team_ups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INT NOT NULL,
    user_id INT NOT NULL,
    slots_needed TINYINT NOT NULL,
    slots_filled TINYINT NOT NULL DEFAULT 1,
    rent_per_person INT NOT NULL,
    move_in_month VARCHAR(40) NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    contact_phone VARCHAR(30) NOT NULL,
    status ENUM('open', 'filled', 'closed') NOT NULL DEFAULT 'open',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_team_ups_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE,
    CONSTRAINT fk_team_ups_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Co-Tenant Team-Up Join Requests
-- ----------------------------------------------------------------------------
CREATE TABLE team_up_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    team_up_id INT NOT NULL,
    user_id INT NOT NULL,
    message VARCHAR(255) NOT NULL DEFAULT '',
    contact_phone VARCHAR(30) NOT NULL,
    status ENUM('pending', 'accepted', 'declined') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_team_up_req_group FOREIGN KEY (team_up_id) REFERENCES team_ups(id) ON DELETE CASCADE,
    CONSTRAINT fk_team_up_req_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Vacancy & Rented Status Reports
-- ----------------------------------------------------------------------------
CREATE TABLE status_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INT NOT NULL,
    user_id INT NOT NULL,
    report_type ENUM('rented', 'vacant_again', 'wrong_number') NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    status ENUM('pending', 'verified', 'dismissed') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_status_reports_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE,
    CONSTRAINT fk_status_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Contributor Point Transactions Ledger
-- ----------------------------------------------------------------------------
CREATE TABLE point_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    listing_id INT NULL,
    points INT NOT NULL,
    reason VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_point_tx_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_point_tx_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Contributor MFS Payout Requests (bKash / Nagad)
-- ----------------------------------------------------------------------------
CREATE TABLE payout_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    points_redeemed INT NOT NULL,
    amount_bdt DECIMAL(10, 2) NOT NULL,
    mfs_provider ENUM('bKash', 'Nagad') NOT NULL,
    mfs_number VARCHAR(30) NOT NULL,
    status ENUM('pending', 'paid', 'rejected') NOT NULL DEFAULT 'pending',
    admin_note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME NULL,
    CONSTRAINT fk_payout_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed Data: Demo Users (Password for all 3 accounts: password123)
-- ============================================================================
INSERT INTO users (id, name, email, phone, password_hash, role, points_balance, mfs_number) VALUES
(1, 'System Admin', 'admin@houserent.app', '01711000001', '$2y$10$KAVPwk4kpTQNNhw840xjc.Yo.5BZ0ZkQFrWMN2UvjFeMhM/PyWm0G', 'admin', 0, NULL),
(2, 'Rafi Scout', 'scout@houserent.app', '01711000002', '$2y$10$KAVPwk4kpTQNNhw840xjc.Yo.5BZ0ZkQFrWMN2UvjFeMhM/PyWm0G', 'contributor', 145, '01711000002'),
(3, 'Nadia Hunter', 'hunter@houserent.app', '01711000003', '$2y$10$KAVPwk4kpTQNNhw840xjc.Yo.5BZ0ZkQFrWMN2UvjFeMhM/PyWm0G', 'user', 0, NULL);

-- ============================================================================
-- Seed Data: Cascading Locations (Bangladesh + Spain)
-- ============================================================================
INSERT INTO locations (id, parent_id, level, name) VALUES
(1,  NULL, 'country',  'Bangladesh'),
(2,  1,    'division', 'Dhaka Division'),
(3,  2,    'city',     'Dhaka City'),
(4,  3,    'area',     'Uttara'),
(5,  3,    'area',     'Mirpur'),
(6,  3,    'area',     'Dhanmondi'),
(7,  3,    'area',     'Mohammadpur'),
(8,  3,    'area',     'Badda'),
(9,  3,    'area',     'Aftab Nagar'),
(10, 3,    'area',     'Banani'),
(11, 1,    'division', 'Chattogram Division'),
(12, 11,   'city',     'Chattogram City'),
(13, 12,   'area',     'Agrabad'),
(14, 12,   'area',     'Nasirabad'),
(15, NULL, 'country',  'Spain'),
(16, 15,   'division', 'Catalonia'),
(17, 16,   'city',     'Barcelona'),
(18, 17,   'area',     'Eixample'),
(19, 17,   'area',     'Sant Gervasi');

-- ============================================================================
-- Seed Data: 6 Demo Listings (5 Active across Dhaka & Barcelona + 1 Grayed-Out)
-- ============================================================================
INSERT INTO listings (
    id, user_id, country_id, division_id, city_id, area_id,
    title, category, monthly_rent, advance_deposit, bedrooms, bathrooms,
    floor_info, address_line, landlord_phone, normalized_phone,
    description, status, phone_views, marked_rented_at, last_seen_at
) VALUES
(
    1, 2, 1, 2, 3, 4,
    '3-Bed Family Flat near Uttara Sector 10 Park',
    'flat', 24000, 48000, 3, 2, '4th Floor',
    'House 18, Road 7, Sector 10, Uttara',
    '01712-345678', '01712345678',
    'Spotted paper To-Let board on main gate. South-facing flat with lift and parking available.',
    'active', 14, NULL, NOW()
),
(
    2, 2, 1, 2, 3, 6,
    '2-Bed Bright Flat on Dhanmondi Road 9/A',
    'flat', 28000, 56000, 2, 2, '3rd Floor',
    'House 42, Road 9/A, Dhanmondi',
    '+8801819-223344', '01819223344',
    'Clean family or working-bachelor flat spotted on street To-Let sign. Ideal for 2-person Team-Up.',
    'active', 23, NULL, NOW()
),
(
    3, 2, 1, 2, 3, 5,
    'Single Room Sublet in Mirpur 10 (Attached Balcony)',
    'room_sublet', 6500, 6500, 1, 1, '5th Floor',
    'Lane 4, Block C, Mirpur 10',
    '01911-556677', '01911556677',
    'Quiet single-room sublet for student or job holder. Gas, water, and Wi-Fi shared equally.',
    'active', 9, NULL, NOW()
),
(
    4, 2, 1, 2, 3, 8,
    '650 sq ft Ground Floor Godown (Gudam) Sublet in Middle Badda',
    'godown_sublet', 18000, 36000, 0, 1, 'Ground Floor',
    'Plot 11, Link Road, Middle Badda',
    '01611-889900', '01611889900',
    'Dry storage godown sublet with wide shutter entrance suitable for e-commerce inventory or wholesale stock.',
    'active', 7, NULL, NOW()
),
(
    5, 2, 15, 16, 17, 18,
    '2-Bed Sunny Apartment in Eixample, Barcelona',
    'flat', 1450, 2900, 2, 1, '2nd Floor',
    'Carrer de Mallorca 214, Eixample',
    '+34 612 345 678', '34612345678',
    'Street balcony Se Alquila signboard spotted near metro. Monthly rent in EUR (1450).',
    'active', 5, NULL, NOW()
),
(
    6, 2, 1, 2, 3, 9,
    '2-Bed Lake-View Flat in Aftab Nagar Block C',
    'flat', 19500, 39000, 2, 2, '6th Floor',
    'House 9, Road 3, Block C, Aftab Nagar',
    '01715-445566', '01715445566',
    'Archived historical To-Let record kept for rent benchmarking and future vacancy auto-restore.',
    'grayed_out', 31, DATE_SUB(NOW(), INTERVAL 4 MONTH), DATE_SUB(NOW(), INTERVAL 4 MONTH)
);

-- ============================================================================
-- Seed Data: Sample Team-Up & Contributor Point Transactions
-- ============================================================================
INSERT INTO team_ups (id, listing_id, user_id, slots_needed, slots_filled, rent_per_person, move_in_month, note, contact_phone, status) VALUES
(1, 2, 3, 2, 1, 14000, 'Next Month', 'Looking for 1 non-smoking student or software intern to split this 2-bed Dhanmondi flat.', '01711000003', 'open');

INSERT INTO point_transactions (id, user_id, listing_id, points, reason) VALUES
(1, 2, 1, 85, 'Approved To-Let signboard upload + interior details'),
(2, 2, 2, 60, 'Approved To-Let signboard upload + verified phone');
