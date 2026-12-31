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
