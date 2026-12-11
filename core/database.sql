-- ============================================================================
-- HouseRent (houserent.app) - MySQL Database Schema & Bangladesh Seed Data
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
-- 2. Cascading Locations (Country -> Division -> District/City -> Area/Upazila)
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
-- Seed Data: Official Bangladesh Divisions, Districts/Cities & Areas/Upazilas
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
(14, 12,   'area',     'Nasirabad');

-- Additional Dhaka City Metro Thanas & Areas
INSERT INTO locations (parent_id, level, name) VALUES
(3, 'area', 'Adabor'),
(3, 'area', 'Azimpur'),
(3, 'area', 'Banasree'),
(3, 'area', 'Baridhara'),
(3, 'area', 'Basabo'),
(3, 'area', 'Bashundhara R/A'),
(3, 'area', 'Cantonment'),
(3, 'area', 'Dakshinkhan'),
(3, 'area', 'Demra'),
(3, 'area', 'Farmgate'),
(3, 'area', 'Gulshan 1'),
(3, 'area', 'Gulshan 2'),
(3, 'area', 'Hazaribagh'),
(3, 'area', 'Jatrabari'),
(3, 'area', 'Kafrul'),
(3, 'area', 'Kallyanpur'),
(3, 'area', 'Kamrangirchar'),
(3, 'area', 'Khilgaon'),
(3, 'area', 'Khilkhet'),
(3, 'area', 'Lalbagh'),
(3, 'area', 'Lalmatia'),
(3, 'area', 'Malibagh'),
(3, 'area', 'Middle Badda'),
(3, 'area', 'Mirpur 1'),
(3, 'area', 'Mirpur 2'),
(3, 'area', 'Mirpur 10'),
(3, 'area', 'Mirpur 12'),
(3, 'area', 'Moghbazar'),
(3, 'area', 'Mohakhali'),
(3, 'area', 'Motijheel'),
(3, 'area', 'Mugda'),
(3, 'area', 'New Market'),
(3, 'area', 'Niketan'),
(3, 'area', 'Nikunja'),
(3, 'area', 'Pallabi'),
(3, 'area', 'Paltan'),
(3, 'area', 'Panthapath'),
(3, 'area', 'Rampura'),
(3, 'area', 'Shahbagh'),
(3, 'area', 'Shyamoli'),
(3, 'area', 'Tejgaon'),
(3, 'area', 'Uttarkhan'),
(3, 'area', 'Wari');

-- Remaining 13 Districts of Dhaka Division
INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Dhaka District (Upazilas)');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Ashulia'), (@c, 'area', 'Dhamrai'), (@c, 'area', 'Dohar'),
(@c, 'area', 'Keraniganj'), (@c, 'area', 'Nawabganj'), (@c, 'area', 'Savar');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Gazipur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Gazipur Sadar'), (@c, 'area', 'Joydebpur'), (@c, 'area', 'Kaliakair'),
(@c, 'area', 'Kaliganj'), (@c, 'area', 'Kapasia'), (@c, 'area', 'Sreepur'), (@c, 'area', 'Tongi');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Narayanganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Araihazar'), (@c, 'area', 'Bandar'), (@c, 'area', 'Chashara'),
(@c, 'area', 'Fatullah'), (@c, 'area', 'Narayanganj Sadar'), (@c, 'area', 'Rupganj'),
(@c, 'area', 'Siddhirganj'), (@c, 'area', 'Sonargaon');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Narsingdi');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Belabo'), (@c, 'area', 'Monohardi'), (@c, 'area', 'Narsingdi Sadar'),
(@c, 'area', 'Palash'), (@c, 'area', 'Raipura'), (@c, 'area', 'Shibpur');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Tangail');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Basail'), (@c, 'area', 'Bhuapur'), (@c, 'area', 'Delduar'),
(@c, 'area', 'Ghatail'), (@c, 'area', 'Gopalpur'), (@c, 'area', 'Kalihati'),
(@c, 'area', 'Madhupur'), (@c, 'area', 'Mirzapur'), (@c, 'area', 'Nagarpur'),
(@c, 'area', 'Sakhipur'), (@c, 'area', 'Tangail Sadar');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Manikganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Daulatpur'), (@c, 'area', 'Ghior'), (@c, 'area', 'Harirampur'),
(@c, 'area', 'Manikganj Sadar'), (@c, 'area', 'Saturia'), (@c, 'area', 'Shibalaya'), (@c, 'area', 'Singair');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Munshiganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Gazaria'), (@c, 'area', 'Lohajang'), (@c, 'area', 'Munshiganj Sadar'),
(@c, 'area', 'Sirajdikhan'), (@c, 'area', 'Sreenagar'), (@c, 'area', 'Tongibari');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Kishoreganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Austagram'), (@c, 'area', 'Bajitpur'), (@c, 'area', 'Bhairab'),
(@c, 'area', 'Hossainpur'), (@c, 'area', 'Itna'), (@c, 'area', 'Karimganj'),
(@c, 'area', 'Katiadi'), (@c, 'area', 'Kishoreganj Sadar'), (@c, 'area', 'Kuliarchar'),
(@c, 'area', 'Mithamain'), (@c, 'area', 'Nikli'), (@c, 'area', 'Pakundia'), (@c, 'area', 'Tarail');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Faridpur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Alfadanga'), (@c, 'area', 'Bhanga'), (@c, 'area', 'Boalmari'),
(@c, 'area', 'Charbhadrasan'), (@c, 'area', 'Faridpur Sadar'), (@c, 'area', 'Madhukhali'),
(@c, 'area', 'Nagarkanda'), (@c, 'area', 'Sadarpur'), (@c, 'area', 'Saltha');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Gopalganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Gopalganj Sadar'), (@c, 'area', 'Kashiani'), (@c, 'area', 'Kotalipara'),
(@c, 'area', 'Muksudpur'), (@c, 'area', 'Tungipara');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Madaripur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Kalkini'), (@c, 'area', 'Madaripur Sadar'), (@c, 'area', 'Rajoir'), (@c, 'area', 'Shibchar');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Rajbari');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Baliakandi'), (@c, 'area', 'Goalanda'), (@c, 'area', 'Kalukhali'),
(@c, 'area', 'Pangsha'), (@c, 'area', 'Rajbari Sadar');

INSERT INTO locations (parent_id, level, name) VALUES (2, 'city', 'Shariatpur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bhedarganj'), (@c, 'area', 'Damudya'), (@c, 'area', 'Gosairhat'),
(@c, 'area', 'Naria'), (@c, 'area', 'Shariatpur Sadar'), (@c, 'area', 'Zajira');

-- Additional Chattogram City Areas & All Remaining Districts of Chattogram Division
INSERT INTO locations (parent_id, level, name) VALUES
(12, 'area', 'Akbarshah'),
(12, 'area', 'Bahaddarhat'),
(12, 'area', 'Bakalia'),
(12, 'area', 'Bayazid'),
(12, 'area', 'Chandgaon'),
(12, 'area', 'Chawkbazar'),
(12, 'area', 'Double Mooring'),
(12, 'area', 'EPZ'),
(12, 'area', 'GEC Circle'),
(12, 'area', 'Halishahar'),
(12, 'area', 'Khulshi'),
(12, 'area', 'Kotwali'),
(12, 'area', 'Muradpur'),
(12, 'area', 'Pahartali'),
(12, 'area', 'Panchlaish'),
(12, 'area', 'Patenga');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Chattogram District (Upazilas)');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Anwara'), (@c, 'area', 'Banshkhali'), (@c, 'area', 'Boalkhali'),
(@c, 'area', 'Chandanaish'), (@c, 'area', 'Fatikchhari'), (@c, 'area', 'Hathazari'),
(@c, 'area', 'Karnaphuli'), (@c, 'area', 'Lohagara'), (@c, 'area', 'Mirsharai'),
(@c, 'area', 'Patiya'), (@c, 'area', 'Rangunia'), (@c, 'area', 'Raozan'),
(@c, 'area', 'Sandwip'), (@c, 'area', 'Satkania'), (@c, 'area', 'Sitakunda');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', "Cox's Bazar");
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Chakaria'), (@c, 'area', "Cox's Bazar Sadar"), (@c, 'area', 'Eidgaon'),
(@c, 'area', 'Kolatoli'), (@c, 'area', 'Kutubdia'), (@c, 'area', 'Maheshkhali'),
(@c, 'area', 'Pekua'), (@c, 'area', 'Ramu'), (@c, 'area', 'Teknaf'), (@c, 'area', 'Ukhiya');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Cumilla');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Barura'), (@c, 'area', 'Brahmanpara'), (@c, 'area', 'Burichang'),
(@c, 'area', 'Chandina'), (@c, 'area', 'Chauddagram'), (@c, 'area', 'Cumilla Sadar'),
(@c, 'area', 'Cumilla Sadar Dakshin'), (@c, 'area', 'Daudkandi'), (@c, 'area', 'Debidwar'),
(@c, 'area', 'Homna'), (@c, 'area', 'Kandirpar'), (@c, 'area', 'Kotbari'),
(@c, 'area', 'Laksam'), (@c, 'area', 'Muradnagar'), (@c, 'area', 'Nangalkot');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Feni');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Chhagalnaiya'), (@c, 'area', 'Daganbhuiyan'), (@c, 'area', 'Feni Sadar'),
(@c, 'area', 'Fulgazi'), (@c, 'area', 'Parshuram'), (@c, 'area', 'Sonagazi');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Brahmanbaria');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Akhaura'), (@c, 'area', 'Ashuganj'), (@c, 'area', 'Bancharampur'),
(@c, 'area', 'Bijoynagar'), (@c, 'area', 'Brahmanbaria Sadar'), (@c, 'area', 'Kasba'),
(@c, 'area', 'Nabinagar'), (@c, 'area', 'Nasirnagar'), (@c, 'area', 'Sarail');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Noakhali');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Begumganj (Chowmuhani)'), (@c, 'area', 'Chatkhil'), (@c, 'area', 'Companiganj'),
(@c, 'area', 'Hatiya'), (@c, 'area', 'Kabirhat'), (@c, 'area', 'Noakhali Sadar (Maijdee)'),
(@c, 'area', 'Senbagh'), (@c, 'area', 'Sonaimuri'), (@c, 'area', 'Subarnachar');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Chandpur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Chandpur Sadar'), (@c, 'area', 'Faridganj'), (@c, 'area', 'Haimchar'),
(@c, 'area', 'Hajiganj'), (@c, 'area', 'Kachua'), (@c, 'area', 'Matlab Dakshin'),
(@c, 'area', 'Matlab Uttar'), (@c, 'area', 'Shahrasti');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Lakshmipur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Kamalnagar'), (@c, 'area', 'Lakshmipur Sadar'), (@c, 'area', 'Raipur'),
(@c, 'area', 'Ramganj'), (@c, 'area', 'Ramgati');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Rangamati');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Baghaichhari'), (@c, 'area', 'Barkal'), (@c, 'area', 'Kaptai'),
(@c, 'area', 'Kawkhali'), (@c, 'area', 'Langadu'), (@c, 'area', 'Rangamati Sadar');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Bandarban');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Alikadam'), (@c, 'area', 'Bandarban Sadar'), (@c, 'area', 'Lama'),
(@c, 'area', 'Naikhongchhari'), (@c, 'area', 'Rowangchhari'), (@c, 'area', 'Ruma'), (@c, 'area', 'Thanchi');

INSERT INTO locations (parent_id, level, name) VALUES (11, 'city', 'Khagrachhari');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Dighinala'), (@c, 'area', 'Khagrachhari Sadar'), (@c, 'area', 'Lakshmichhari'),
(@c, 'area', 'Mahalchhari'), (@c, 'area', 'Manikchhari'), (@c, 'area', 'Matiranga'),
(@c, 'area', 'Panchhari'), (@c, 'area', 'Ramgarh');

-- Rajshahi Division (8 Districts + City)
INSERT INTO locations (parent_id, level, name) VALUES (1, 'division', 'Rajshahi Division');
SET @d = LAST_INSERT_ID();

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Rajshahi City');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Boalia'), (@c, 'area', 'Kazla'), (@c, 'area', 'Laxmipur'),
(@c, 'area', 'Motihar'), (@c, 'area', 'Padma Residential'), (@c, 'area', 'Rajpara'),
(@c, 'area', 'Shaheb Bazar'), (@c, 'area', 'Talaimari'), (@c, 'area', 'Uposhohor');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Rajshahi District (Upazilas)');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bagha'), (@c, 'area', 'Bagmara'), (@c, 'area', 'Charghat'),
(@c, 'area', 'Durgapur'), (@c, 'area', 'Godagari'), (@c, 'area', 'Mohanpur'),
(@c, 'area', 'Paba'), (@c, 'area', 'Puthia'), (@c, 'area', 'Tanore');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Bogura');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Adamdighi'), (@c, 'area', 'Bogura Sadar'), (@c, 'area', 'Dhunat'),
(@c, 'area', 'Dupchanchia'), (@c, 'area', 'Gabtali'), (@c, 'area', 'Kahaloo'),
(@c, 'area', 'Satmatha'), (@c, 'area', 'Shajahanpur'), (@c, 'area', 'Sherpur'), (@c, 'area', 'Shibganj');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Pabna');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Atgharia'), (@c, 'area', 'Bera'), (@c, 'area', 'Bhangura'),
(@c, 'area', 'Chatmohar'), (@c, 'area', 'Faridpur (Pabna)'), (@c, 'area', 'Ishwardi'),
(@c, 'area', 'Pabna Sadar'), (@c, 'area', 'Santhia'), (@c, 'area', 'Sujanagar');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Sirajganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Belkuchi'), (@c, 'area', 'Chauhali'), (@c, 'area', 'Kamarkhanda'),
(@c, 'area', 'Kazipur'), (@c, 'area', 'Raiganj'), (@c, 'area', 'Shahjadpur'),
(@c, 'area', 'Sirajganj Sadar'), (@c, 'area', 'Tarash'), (@c, 'area', 'Ullapara');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Naogaon');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Atrai'), (@c, 'area', 'Badalgachhi'), (@c, 'area', 'Dhamoirhat'),
(@c, 'area', 'Manda'), (@c, 'area', 'Mohadevpur'), (@c, 'area', 'Naogaon Sadar'),
(@c, 'area', 'Niamatpur'), (@c, 'area', 'Patnitala'), (@c, 'area', 'Sapahar');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Natore');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bagatipara'), (@c, 'area', 'Baraigram'), (@c, 'area', 'Gurudaspur'),
(@c, 'area', 'Lalpur'), (@c, 'area', 'Naldanga'), (@c, 'area', 'Natore Sadar'), (@c, 'area', 'Singra');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Chapainawabganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bholahat'), (@c, 'area', 'Chapainawabganj Sadar'), (@c, 'area', 'Gomastapur'),
(@c, 'area', 'Nachole'), (@c, 'area', 'Shibganj');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Joypurhat');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Akkelpur'), (@c, 'area', 'Joypurhat Sadar'), (@c, 'area', 'Kalai'),
(@c, 'area', 'Khetlal'), (@c, 'area', 'Panchbibi');

-- Sylhet Division (4 Districts + City)
INSERT INTO locations (parent_id, level, name) VALUES (1, 'division', 'Sylhet Division');
SET @d = LAST_INSERT_ID();

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Sylhet City');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Akhalia'), (@c, 'area', 'Amberkhana'), (@c, 'area', 'Kumarpara'),
(@c, 'area', 'Mirabazar'), (@c, 'area', 'Modina Market'), (@c, 'area', 'Shahjalal Uposhohor'),
(@c, 'area', 'Shibgonj'), (@c, 'area', 'South Surma'), (@c, 'area', 'Subidbazar'),
(@c, 'area', 'Tilagor'), (@c, 'area', 'Zindabazar');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Sylhet District (Upazilas)');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Balaganj'), (@c, 'area', 'Beanibazar'), (@c, 'area', 'Bishwanath'),
(@c, 'area', 'Companiganj'), (@c, 'area', 'Dakshin Surma'), (@c, 'area', 'Fenchuganj'),
(@c, 'area', 'Golapganj'), (@c, 'area', 'Gowainghat'), (@c, 'area', 'Jaintiapur'),
(@c, 'area', 'Kanaighat'), (@c, 'area', 'Osmani Nagar'), (@c, 'area', 'Zakiganj');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Moulvibazar');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Barlekha'), (@c, 'area', 'Juri'), (@c, 'area', 'Kamalganj'),
(@c, 'area', 'Kulaura'), (@c, 'area', 'Moulvibazar Sadar'), (@c, 'area', 'Rajnagar'), (@c, 'area', 'Sreemangal');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Habiganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Ajmiriganj'), (@c, 'area', 'Bahubal'), (@c, 'area', 'Baniachong'),
(@c, 'area', 'Chunarughat'), (@c, 'area', 'Habiganj Sadar'), (@c, 'area', 'Lakhai'),
(@c, 'area', 'Madhabpur'), (@c, 'area', 'Nabiganj'), (@c, 'area', 'Shaistaganj');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Sunamganj');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bishwamvarpur'), (@c, 'area', 'Chhatak'), (@c, 'area', 'Derai'),
(@c, 'area', 'Dharampasha'), (@c, 'area', 'Dowarabazar'), (@c, 'area', 'Jagannathpur'),
(@c, 'area', 'Jamalganj'), (@c, 'area', 'Shalla'), (@c, 'area', 'Sunamganj Sadar'), (@c, 'area', 'Tahirpur');

-- Khulna Division (10 Districts + City)
INSERT INTO locations (parent_id, level, name) VALUES (1, 'division', 'Khulna Division');
SET @d = LAST_INSERT_ID();

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Khulna City');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Boyra'), (@c, 'area', 'Daulatpur'), (@c, 'area', 'Gollamari'),
(@c, 'area', 'Khalishpur'), (@c, 'area', 'Nirala'), (@c, 'area', 'Rupsha'),
(@c, 'area', 'Shib Bari'), (@c, 'area', 'Sonadanga');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Khulna District (Upazilas)');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Batiaghata'), (@c, 'area', 'Dacope'), (@c, 'area', 'Dighalia'),
(@c, 'area', 'Dumuria'), (@c, 'area', 'Koyra'), (@c, 'area', 'Paikgachha'),
(@c, 'area', 'Phultala'), (@c, 'area', 'Terokhada');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Jashore');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Abhaynagar (Noapara)'), (@c, 'area', 'Bagherpara'), (@c, 'area', 'Benapole'),
(@c, 'area', 'Chaugachha'), (@c, 'area', 'Jashore Sadar'), (@c, 'area', 'Jhikargachha'),
(@c, 'area', 'Keshabpur'), (@c, 'area', 'Manirampur'), (@c, 'area', 'Sharsha');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Kushtia');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bheramara'), (@c, 'area', 'Daulatpur (Kushtia)'), (@c, 'area', 'Khoksa'),
(@c, 'area', 'Kumarkhali'), (@c, 'area', 'Kushtia Sadar'), (@c, 'area', 'Mirpur (Kushtia)');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Satkhira');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Assasuni'), (@c, 'area', 'Debhata'), (@c, 'area', 'Kalaroa'),
(@c, 'area', 'Kaliganj'), (@c, 'area', 'Satkhira Sadar'), (@c, 'area', 'Shyamnagar'), (@c, 'area', 'Tala');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Bagerhat');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bagerhat Sadar'), (@c, 'area', 'Chitalmari'), (@c, 'area', 'Fakirhat'),
(@c, 'area', 'Kachua'), (@c, 'area', 'Mollahat'), (@c, 'area', 'Mongla'),
(@c, 'area', 'Morrelganj'), (@c, 'area', 'Rampal'), (@c, 'area', 'Sarankhola');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Jhenaidah');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Harinakunda'), (@c, 'area', 'Jhenaidah Sadar'), (@c, 'area', 'Kaliganj'),
(@c, 'area', 'Kotchandpur'), (@c, 'area', 'Maheshpur'), (@c, 'area', 'Shailkupa');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Magura');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Magura Sadar'), (@c, 'area', 'Mohammadpur (Magura)'), (@c, 'area', 'Shalikha'), (@c, 'area', 'Sreepur');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Narail');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Kalia'), (@c, 'area', 'Lohagara (Narail)'), (@c, 'area', 'Narail Sadar');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Chuadanga');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Alamdanga'), (@c, 'area', 'Chuadanga Sadar'), (@c, 'area', 'Damurhuda'), (@c, 'area', 'Jibannagar');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Meherpur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Gangni'), (@c, 'area', 'Meherpur Sadar'), (@c, 'area', 'Mujibnagar');

-- Barishal Division (6 Districts + City)
INSERT INTO locations (parent_id, level, name) VALUES (1, 'division', 'Barishal Division');
SET @d = LAST_INSERT_ID();

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Barishal City');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Alekkanda'), (@c, 'area', 'Banglabazar'), (@c, 'area', 'C&B Road'),
(@c, 'area', 'Kawnia'), (@c, 'area', 'Nathullabad'), (@c, 'area', 'Rupatali'), (@c, 'area', 'Sadar Road');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Barishal District (Upazilas)');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Agailjhara'), (@c, 'area', 'Babuganj'), (@c, 'area', 'Bakerganj'),
(@c, 'area', 'Banaripara'), (@c, 'area', 'Gournadi'), (@c, 'area', 'Hizla'),
(@c, 'area', 'Mehendiganj'), (@c, 'area', 'Muladi'), (@c, 'area', 'Wazirpur');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Patuakhali');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bauphal'), (@c, 'area', 'Dashmina'), (@c, 'area', 'Dumki'),
(@c, 'area', 'Galachipa'), (@c, 'area', 'Kalapara (Kuakata)'), (@c, 'area', 'Mirzaganj'),
(@c, 'area', 'Patuakhali Sadar'), (@c, 'area', 'Rangabali');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Bhola');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bhola Sadar'), (@c, 'area', 'Borhanuddin'), (@c, 'area', 'Char Fasson'),
(@c, 'area', 'Daulatkhan'), (@c, 'area', 'Lalmohan'), (@c, 'area', 'Manpura'), (@c, 'area', 'Tazumuddin');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Pirojpur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bhandaria'), (@c, 'area', 'Indurkani'), (@c, 'area', 'Kawkhali'),
(@c, 'area', 'Mathbaria'), (@c, 'area', 'Nazirpur'), (@c, 'area', 'Nesarabad'), (@c, 'area', 'Pirojpur Sadar');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Barguna');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Amtali'), (@c, 'area', 'Bamna'), (@c, 'area', 'Barguna Sadar'),
(@c, 'area', 'Betagi'), (@c, 'area', 'Patharghata'), (@c, 'area', 'Taltali');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Jhalokathi');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Jhalokathi Sadar'), (@c, 'area', 'Kathalia'), (@c, 'area', 'Nalchity'), (@c, 'area', 'Rajapur');

-- Rangpur Division (8 Districts + City)
INSERT INTO locations (parent_id, level, name) VALUES (1, 'division', 'Rangpur Division');
SET @d = LAST_INSERT_ID();

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Rangpur City');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Carmichael Area'), (@c, 'area', 'Dhap'), (@c, 'area', 'Jahaj Company More'),
(@c, 'area', 'Lalbagh (Rangpur)'), (@c, 'area', 'Modern More'), (@c, 'area', 'Shapla Chattar'), (@c, 'area', 'Tajhat');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Rangpur District (Upazilas)');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Badarganj'), (@c, 'area', 'Gangachhara'), (@c, 'area', 'Kaunia'),
(@c, 'area', 'Mithapukur'), (@c, 'area', 'Pirgachha'), (@c, 'area', 'Pirganj'), (@c, 'area', 'Taraganj');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Dinajpur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Birampur'), (@c, 'area', 'Birganj'), (@c, 'area', 'Bochaganj'),
(@c, 'area', 'Chirirbandar'), (@c, 'area', 'Dinajpur Sadar'), (@c, 'area', 'Fulbari'),
(@c, 'area', 'Ghoraghat'), (@c, 'area', 'Hakimpur (Hili)'), (@c, 'area', 'Parbatipur');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Nilphamari');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Dimla'), (@c, 'area', 'Domar'), (@c, 'area', 'Jaldhaka'),
(@c, 'area', 'Kishoreganj (Nilphamari)'), (@c, 'area', 'Nilphamari Sadar'), (@c, 'area', 'Saidpur');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Kurigram');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bhurungamari'), (@c, 'area', 'Char Rajibpur'), (@c, 'area', 'Chilmari'),
(@c, 'area', 'Kurigram Sadar'), (@c, 'area', 'Nageshwari'), (@c, 'area', 'Phulbari'),
(@c, 'area', 'Rajarhat'), (@c, 'area', 'Raomari'), (@c, 'area', 'Ulipur');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Gaibandha');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Fulchhari'), (@c, 'area', 'Gaibandha Sadar'), (@c, 'area', 'Gobindaganj'),
(@c, 'area', 'Palashbari'), (@c, 'area', 'Sadullapur'), (@c, 'area', 'Saghata'), (@c, 'area', 'Sundarganj');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Lalmonirhat');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Aditmari'), (@c, 'area', 'Hatibandha'), (@c, 'area', 'Kaliganj (Lalmonirhat)'),
(@c, 'area', 'Lalmonirhat Sadar'), (@c, 'area', 'Patgram');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Thakurgaon');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Baliadangi'), (@c, 'area', 'Haripur'), (@c, 'area', 'Pirganj (Thakurgaon)'),
(@c, 'area', 'Ranisankail'), (@c, 'area', 'Thakurgaon Sadar');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Panchagarh');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Atwari'), (@c, 'area', 'Boda'), (@c, 'area', 'Debiganj'),
(@c, 'area', 'Panchagarh Sadar'), (@c, 'area', 'Tetulia');

-- Mymensingh Division (4 Districts + City)
INSERT INTO locations (parent_id, level, name) VALUES (1, 'division', 'Mymensingh Division');
SET @d = LAST_INSERT_ID();

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Mymensingh City');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'BAU Campus Area'), (@c, 'area', 'Charpara'), (@c, 'area', 'Ganginarpar'),
(@c, 'area', 'Kewatkhali'), (@c, 'area', 'Maskanda'), (@c, 'area', 'Shambhuganj'), (@c, 'area', 'Town Hall');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Mymensingh District (Upazilas)');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bhaluka'), (@c, 'area', 'Dhobaura'), (@c, 'area', 'Fulbaria'),
(@c, 'area', 'Gaffargaon'), (@c, 'area', 'Gauripur'), (@c, 'area', 'Haluaghat'),
(@c, 'area', 'Ishwarganj'), (@c, 'area', 'Muktagachha'), (@c, 'area', 'Nandail'),
(@c, 'area', 'Phulpur'), (@c, 'area', 'Tarakanda'), (@c, 'area', 'Trishal');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Jamalpur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Bakshiganj'), (@c, 'area', 'Dewanganj'), (@c, 'area', 'Islampur'),
(@c, 'area', 'Jamalpur Sadar'), (@c, 'area', 'Madarganj'), (@c, 'area', 'Melandaha'), (@c, 'area', 'Sarishabari');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Netrokona');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Atpara'), (@c, 'area', 'Barhatta'), (@c, 'area', 'Durgapur (Netrokona)'),
(@c, 'area', 'Kalmakanda'), (@c, 'area', 'Kendua'), (@c, 'area', 'Khaliajuri'),
(@c, 'area', 'Madan'), (@c, 'area', 'Mohanganj'), (@c, 'area', 'Netrokona Sadar'), (@c, 'area', 'Purbadhala');

INSERT INTO locations (parent_id, level, name) VALUES (@d, 'city', 'Sherpur');
SET @c = LAST_INSERT_ID();
INSERT INTO locations (parent_id, level, name) VALUES
(@c, 'area', 'Jhenaigati'), (@c, 'area', 'Nakla'), (@c, 'area', 'Nalitabari'),
(@c, 'area', 'Sherpur Sadar'), (@c, 'area', 'Sreebardi');

-- ============================================================================
-- Seed Data: 7 Demo Listings across Bangladesh (5 Active + 1 Grayed-Out + 1 Pending)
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
    5, 2, 1, 11, 12, 13,
    'Commercial Office Space on Agrabad Access Road, Chattogram',
    'office', 32000, 64000, 2, 2, '2nd Floor',
    'Commerce Tower Lane, Agrabad C/A',
    '01811-778899', '01811778899',
    'Glass-partitioned office suite spotted on ground-floor To-Let board near Agrabad Bank Zone.',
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

-- Pending demo upload in Sylhet (for Admin Moderation queue demonstration)
SELECT id INTO @syl_div FROM locations WHERE level = 'division' AND name = 'Sylhet Division' LIMIT 1;
SELECT id INTO @syl_city FROM locations WHERE parent_id = @syl_div AND name = 'Sylhet City' LIMIT 1;
SELECT id INTO @syl_area FROM locations WHERE parent_id = @syl_city AND name = 'Akhalia' LIMIT 1;

INSERT INTO listings (
    id, user_id, country_id, division_id, city_id, area_id,
    title, category, monthly_rent, advance_deposit, bedrooms, bathrooms,
    floor_info, address_line, landlord_phone, normalized_phone,
    description, status, phone_views, marked_rented_at, last_seen_at
) VALUES (
    7, 2, 1, @syl_div, @syl_city, @syl_area,
    '2-Room Bachelor Flat near SUST Gate, Akhalia',
    'bachelor', 13500, 13500, 2, 1, '2nd Floor',
    'Surma R/A, Akhalia, Sylhet',
    '01718-667788', '01718667788',
    'Student-friendly 2-room bachelor flat with Wi-Fi line and bike parking.',
    'pending', 0, NULL, NOW()
);

-- ============================================================================
-- Seed Data: Listing Demo Images (Offline SVG Signboards & Multi-Photo Galleries)
-- ============================================================================
INSERT INTO listing_images (listing_id, image_path, image_type, uploaded_by) VALUES
(1, 'assets/demo/tolet_1.svg', 'signboard', 2),
(1, 'assets/demo/exterior_1.svg', 'exterior', 2),
(1, 'assets/demo/interior_1.svg', 'interior', 2),
(2, 'assets/demo/tolet_2.svg', 'signboard', 2),
(2, 'assets/demo/interior_1.svg', 'interior', 2),
(3, 'assets/demo/tolet_3.svg', 'signboard', 2),
(4, 'assets/demo/tolet_4.svg', 'signboard', 2),
(5, 'assets/demo/tolet_5.svg', 'signboard', 2),
(6, 'assets/demo/tolet_6.svg', 'signboard', 2),
(7, 'assets/demo/tolet_7.svg', 'signboard', 2);

-- ============================================================================
-- Seed Data: Sample Team-Up, Status Report, Points Ledger & Payout Request
-- ============================================================================
INSERT INTO team_ups (id, listing_id, user_id, slots_needed, slots_filled, rent_per_person, move_in_month, note, contact_phone, status) VALUES
(1, 2, 3, 2, 1, 14000, 'Next Month', 'Looking for 1 non-smoking student or software intern to split this 2-bed Dhanmondi flat.', '01711000003', 'open');

INSERT INTO status_reports (id, listing_id, user_id, report_type, note, status) VALUES
(1, 6, 3, 'vacant_again', 'Passed by Aftab Nagar Block C today and noticed a fresh To-Let board on the gate.', 'pending');

INSERT INTO point_transactions (id, user_id, listing_id, points, reason) VALUES
(1, 2, 1, 85, 'Approved To-Let signboard upload + extra photos + complete details'),
(2, 2, 2, 60, 'Approved To-Let signboard upload + interior photo'),
(3, 2, 3, 50, 'Approved To-Let signboard upload'),
(4, 2, 4, 50, 'Approved To-Let signboard upload'),
(5, 2, NULL, -100, 'MFS payout request (bKash: 01711000002)');

INSERT INTO payout_requests (id, user_id, points_redeemed, amount_bdt, mfs_provider, mfs_number, status, admin_note) VALUES
(1, 2, 100, 100.00, 'bKash', '01711000002', 'pending', NULL);
