-- ============================================================
-- HOTEL MANAGEMENT SYSTEM - DATABASE SETUP
-- Developer: Shawn Bosire
-- Description: Full schema with seed data
-- ============================================================

CREATE DATABASE IF NOT EXISTS hotel_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hotel_db;

-- ============================================================
-- TABLE: users
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'receptionist', 'housekeeping') NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- TABLE: room_types
-- ============================================================
CREATE TABLE IF NOT EXISTS room_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type_name VARCHAR(50) NOT NULL,
    description TEXT,
    base_price DECIMAL(10,2) NOT NULL,
    capacity INT NOT NULL DEFAULT 2
);

-- ============================================================
-- TABLE: rooms
-- ============================================================
CREATE TABLE IF NOT EXISTS rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_number VARCHAR(10) NOT NULL UNIQUE,
    room_type_id INT NOT NULL,
    floor INT DEFAULT 1,
    status ENUM('available', 'occupied', 'cleaning', 'maintenance') DEFAULT 'available',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_type_id) REFERENCES room_types(id)
);

-- ============================================================
-- TABLE: guests
-- ============================================================
CREATE TABLE IF NOT EXISTS guests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    id_type VARCHAR(30),
    id_number VARCHAR(50),
    address TEXT,
    nationality VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- TABLE: reservations
-- ============================================================
CREATE TABLE IF NOT EXISTS reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_ref VARCHAR(20) NOT NULL UNIQUE,
    guest_id INT NOT NULL,
    room_id INT NOT NULL,
    check_in_date DATE NOT NULL,
    check_out_date DATE NOT NULL,
    num_guests INT DEFAULT 1,
    status ENUM('pending', 'confirmed', 'checked_in', 'checked_out', 'cancelled') DEFAULT 'confirmed',
    special_requests TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (guest_id) REFERENCES guests(id),
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- ============================================================
-- TABLE: check_ins
-- ============================================================
CREATE TABLE IF NOT EXISTS check_ins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    check_in_time DATETIME NOT NULL,
    check_out_time DATETIME,
    processed_by INT,
    notes TEXT,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    FOREIGN KEY (processed_by) REFERENCES users(id)
);

-- ============================================================
-- TABLE: additional_services
-- ============================================================
CREATE TABLE IF NOT EXISTS additional_services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_name VARCHAR(100) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    description TEXT
);

-- ============================================================
-- TABLE: billing
-- ============================================================
CREATE TABLE IF NOT EXISTS billing (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(20) NOT NULL UNIQUE,
    reservation_id INT NOT NULL,
    room_charges DECIMAL(10,2) NOT NULL DEFAULT 0,
    service_charges DECIMAL(10,2) NOT NULL DEFAULT 0,
    tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
    payment_method ENUM('cash', 'card', 'mobile_money', 'bank_transfer') DEFAULT 'cash',
    payment_status ENUM('unpaid', 'partial', 'paid') DEFAULT 'unpaid',
    paid_at DATETIME,
    generated_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    FOREIGN KEY (generated_by) REFERENCES users(id)
);

-- ============================================================
-- TABLE: billing_services (many-to-many: billing <-> services)
-- ============================================================
CREATE TABLE IF NOT EXISTS billing_services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    billing_id INT NOT NULL,
    service_id INT NOT NULL,
    quantity INT DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (billing_id) REFERENCES billing(id),
    FOREIGN KEY (service_id) REFERENCES additional_services(id)
);

-- ============================================================
-- TABLE: housekeeping_tasks
-- ============================================================
CREATE TABLE IF NOT EXISTS housekeeping_tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    assigned_to INT,
    task_type ENUM('cleaning', 'maintenance', 'inspection') DEFAULT 'cleaning',
    priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
    status ENUM('pending', 'in_progress', 'completed') DEFAULT 'pending',
    notes TEXT,
    started_at DATETIME,
    completed_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id),
    FOREIGN KEY (assigned_to) REFERENCES users(id)
);

-- ============================================================
-- SEED DATA: Default Admin User
-- Password: admin123 (bcrypt hashed)
-- ============================================================
INSERT INTO users (full_name, email, password, role) VALUES
('System Administrator', 'admin@hotel.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('Jane Receptionist', 'reception@hotel.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'receptionist'),
('Mike Cleaner', 'housekeeping@hotel.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'housekeeping');

-- NOTE: Default password for all seed users is: password
-- Change immediately after first login!

-- ============================================================
-- SEED DATA: Room Types
-- ============================================================
INSERT INTO room_types (type_name, description, base_price, capacity) VALUES
('Standard Single', 'Cozy room with a single bed, suitable for solo travelers', 3500.00, 1),
('Standard Double', 'Comfortable room with a double bed', 5500.00, 2),
('Deluxe Double', 'Spacious room with a king bed and premium amenities', 8500.00, 2),
('Twin Room', 'Room with two single beds, great for colleagues or friends', 6500.00, 2),
('Suite', 'Luxurious suite with separate living area and premium furnishings', 15000.00, 4),
('Family Room', 'Large room designed for families with multiple beds', 12000.00, 5);

-- ============================================================
-- SEED DATA: Rooms
-- ============================================================
INSERT INTO rooms (room_number, room_type_id, floor, status) VALUES
('101', 1, 1, 'available'), ('102', 1, 1, 'available'), ('103', 2, 1, 'available'),
('104', 2, 1, 'occupied'), ('105', 3, 1, 'available'), ('106', 4, 1, 'cleaning'),
('201', 1, 2, 'available'), ('202', 1, 2, 'available'), ('203', 2, 2, 'available'),
('204', 3, 2, 'occupied'), ('205', 4, 2, 'available'), ('206', 5, 2, 'available'),
('301', 2, 3, 'available'), ('302', 3, 3, 'maintenance'), ('303', 5, 3, 'available'),
('304', 6, 3, 'available'), ('305', 6, 3, 'available'), ('306', 3, 3, 'available');

-- ============================================================
-- SEED DATA: Additional Services
-- ============================================================
INSERT INTO additional_services (service_name, price, description) VALUES
('Airport Pickup', 2000.00, 'One-way transfer from airport'),
('Room Service - Breakfast', 800.00, 'Continental breakfast delivered to room'),
('Room Service - Dinner', 1200.00, 'Dinner delivered to room'),
('Laundry Service', 500.00, 'Per bag laundry and pressing'),
('Mini Bar', 1500.00, 'Mini bar consumption'),
('Extra Bed', 1000.00, 'Additional bed in room'),
('Parking', 300.00, 'Per day parking fee'),
('Spa Treatment', 3000.00, 'One-hour full body massage');
