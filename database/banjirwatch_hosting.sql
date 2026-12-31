-- BanjirWatch Shared-Hosting Database Schema & Seed Data
-- UN SDG 13 (Climate Action) & UN SDG 11 (Sustainable Cities & Communities)
-- Course: BCI2323 Web Development (UMPSA)
-- NOTE: Select your pre-created database in phpMyAdmin first, then import this file.

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS assistance_requests;
DROP TABLE IF EXISTS flood_reports;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Users Table (two roles: admin, user)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    phone VARCHAR(25) DEFAULT NULL,
    district VARCHAR(80) DEFAULT 'Kuantan',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Community Flood Reports Table
CREATE TABLE flood_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    district VARCHAR(80) NOT NULL,
    state VARCHAR(60) NOT NULL DEFAULT 'Pahang',
    severity ENUM('Critical', 'Warning', 'Watch', 'Cleared') NOT NULL DEFAULT 'Warning',
    water_depth_cm INT NOT NULL DEFAULT 30,
    road_status ENUM('Impassable', 'Heavy Vehicles Only', 'Passable with Caution', 'Clear') NOT NULL DEFAULT 'Heavy Vehicles Only',
    pps_shelter VARCHAR(140) DEFAULT NULL,
    description TEXT NOT NULL,
    image_url VARCHAR(500) NOT NULL,
    verified TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_reports_district (district),
    INDEX idx_reports_severity (severity),
    INDEX idx_reports_road (road_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Relief / Evacuation Assistance Requests Table
CREATE TABLE assistance_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_id INT NOT NULL,
    requester_id INT NOT NULL,
    aid_type ENUM('Boat Evacuation', 'Food & Drinking Water', 'PPS Shelter Space', 'Medical Aid') NOT NULL DEFAULT 'Food & Drinking Water',
    people_count INT NOT NULL DEFAULT 1,
    contact_phone VARCHAR(25) NOT NULL,
    notes VARCHAR(300) DEFAULT NULL,
    status ENUM('pending', 'dispatched', 'resolved', 'cancelled') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_aid_report FOREIGN KEY (report_id) REFERENCES flood_reports(id) ON DELETE CASCADE,
    CONSTRAINT fk_aid_user FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_aid_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Demo Users (bcrypt hash for 'password')
INSERT INTO users (full_name, email, password_hash, role, phone, district) VALUES
('En. Hafizuddin (NGO Coordinator)', 'admin@banjirwatch.my', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', '019-9112200', 'Kuantan'),
('Aisyah Rahman', 'aisyah@banjirwatch.my', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user', '013-8845120', 'Kuantan'),
('Farid Zulkifli', 'farid@banjirwatch.my', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user', '017-4490812', 'Temerloh');

-- Seed Realistic Malaysian Flood Reports
INSERT INTO flood_reports (user_id, title, district, state, severity, water_depth_cm, road_status, pps_shelter, description, image_url, verified) VALUES
(2, 'Sungai Isap & Jalan Bypass Kuantan Flash Flood', 'Kuantan', 'Pahang', 'Critical', 85, 'Impassable', 'SK Sungai Isap & Dewan Sukpa', 'Continuous overnight monsoon rain caused Sungai Kuantan drainage overflow near Taman Sungai Isap Perdana. Low vehicles cannot pass; boat volunteers active.', 'https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=1000&q=80', 1),
(1, 'Jalan Gambang Near UMPSA Entrance Waterlogging', 'Gambang', 'Pahang', 'Warning', 45, 'Heavy Vehicles Only', 'Dewan UMPSA Gambang', 'Standing floodwater along the low dip before KM 28 Jalan Gambang. Heavy trucks and 4x4 vehicles can pass slowly; compact cars advised to detour.', 'https://images.unsplash.com/photo-1633376235689-59a1b2c57249?auto=format&fit=crop&w=1000&q=80', 1),
(3, 'Sungai Pahang Rising Near Temerloh Esplanade', 'Temerloh', 'Pahang', 'Warning', 60, 'Heavy Vehicles Only', 'Dewan Tun Razak Temerloh', 'Muddy river discharge has reached warning markers along Kampung Seberang Temerloh. Residents near riverbanks advised to pack essentials early.', 'https://images.unsplash.com/photo-1664848191103-84147f4e3f88?auto=format&fit=crop&w=1000&q=80', 1),
(2, 'Pekan Riverfront Low-Lying Road Watch', 'Pekan', 'Pahang', 'Watch', 25, 'Passable with Caution', 'Dewan Konvensyen Sultan Hj Ahmad Shah', 'High tide coinciding with steady rainfall near Kampung Pulau Jawa. Road still passable with caution; drain levels monitored hourly.', 'https://images.unsplash.com/photo-1633376235689-59a1b2c57249?auto=format&fit=crop&w=1000&q=80', 1),
(3, 'Chukai Town & Kampung Pengkalan Pandan Overflow', 'Kemaman', 'Terengganu', 'Critical', 95, 'Impassable', 'Dewan Berlian MPK Chukai', 'Water rising steadily across low-lying residential lanes in Chukai. Civil defence and NGO rescue teams coordinating evacuation to Dewan Berlian.', 'https://images.unsplash.com/photo-1527277199115-b43f3dcf8a8a?auto=format&fit=crop&w=1000&q=80', 1),
(1, 'Taman Sri Muda Drainage Receding After Downpour', 'Shah Alam', 'Selangor', 'Cleared', 5, 'Clear', 'Dewan MBSA Taman Sri Muda', 'Retention pond pumps operating normally. Earlier ankle-deep puddles have receded and all main access roads are open.', 'https://images.unsplash.com/photo-1664848191103-84147f4e3f88?auto=format&fit=crop&w=1000&q=80', 1);

-- Seed Sample Relief Assistance Requests
INSERT INTO assistance_requests (report_id, requester_id, aid_type, people_count, contact_phone, notes, status) VALUES
(1, 2, 'Food & Drinking Water', 5, '013-8845120', 'Elderly parents at Lorong 14 Sungai Isap need dry rations and drinking water.', 'pending'),
(3, 3, 'PPS Shelter Space', 4, '017-4490812', 'Checking family space at Dewan Tun Razak before nightfall.', 'dispatched'),
(5, 2, 'Boat Evacuation', 3, '013-8845120', 'Water reached porch level, ready for pickup at main gate.', 'resolved');

-- PPS Shelter module (run this on an existing database)
CREATE TABLE IF NOT EXISTS pps_shelters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(140) NOT NULL UNIQUE,
    district VARCHAR(80) NOT NULL,
    capacity INT NOT NULL,
    status ENUM('Open','Full','Closed') NOT NULL DEFAULT 'Open',
    latitude DECIMAL(9,6) NOT NULL,
    longitude DECIMAL(9,6) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pps_district (district)
) ENGINE=InnoDB;

-- Sample data only: capacity and coordinates are approximate
INSERT IGNORE INTO pps_shelters (name, district, capacity, status, latitude, longitude) VALUES
('Dewan UMPSA Gambang','Gambang',300,'Open',3.719800,103.120500),
('Dewan Tun Razak Temerloh','Temerloh',450,'Open',3.450600,102.417600),
('Dewan Konvensyen Sultan Hj Ahmad Shah','Pekan',500,'Closed',3.483600,103.399600),
('Dewan Berlian MPK Chukai','Kemaman',350,'Full',4.233300,103.416700);
