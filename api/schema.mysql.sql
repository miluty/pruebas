-- MySQL schema (compatible con XAMPP/WAMP locales)
CREATE DATABASE IF NOT EXISTS redsocialquetzales CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE redsocialquetzales;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS profiles (
    user_id INT UNSIGNED PRIMARY KEY,
    avatar_path VARCHAR(255) DEFAULT NULL,
    bio TEXT,
    skills TEXT,
    location VARCHAR(120),
    rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    rating_count INT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(140) NOT NULL,
    description TEXT NOT NULL,
    category VARCHAR(80),
    location VARCHAR(120),
    price DECIMAL(12,2) NOT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_approved TINYINT(1) NOT NULL DEFAULT 1,
    rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    rating_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_service_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX (user_id), INDEX (price), INDEX (category), INDEX (status), INDEX (is_approved)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id INT UNSIGNED NOT NULL,
    path VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_img_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    INDEX (service_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wallets (
    user_id INT UNSIGNED PRIMARY KEY,
    balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wallet_movements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wallet_id INT UNSIGNED NOT NULL,
    type ENUM('topup','charge','refund','payout','escrow_hold','escrow_release','transfer_in','transfer_out','withdraw') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    description VARCHAR(255),
    ref_id VARCHAR(64),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (wallet_id),
    CONSTRAINT fk_mov_wallet FOREIGN KEY (wallet_id) REFERENCES wallets(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS escrows (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    buyer_id INT UNSIGNED NOT NULL,
    seller_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    status ENUM('hold','released','refunded','disputed') NOT NULL DEFAULT 'hold',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_escrow_buyer FOREIGN KEY (buyer_id) REFERENCES users(id),
    CONSTRAINT fk_escrow_seller FOREIGN KEY (seller_id) REFERENCES users(id),
    CONSTRAINT fk_escrow_service FOREIGN KEY (service_id) REFERENCES services(id),
    INDEX (buyer_id), INDEX (seller_id), INDEX (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS conversations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id INT UNSIGNED NOT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    seller_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_conv (service_id, buyer_id, seller_id),
    CONSTRAINT fk_conv_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conv_id INT UNSIGNED NOT NULL,
    sender_id INT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_msg_conv FOREIGN KEY (conv_id) REFERENCES conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id INT UNSIGNED NOT NULL,
    rater_id INT UNSIGNED NOT NULL,
    rated_user_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_review (service_id, rater_id),
    CONSTRAINT fk_rev_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(40) NOT NULL,
    content VARCHAR(255) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (user_id, is_read),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS disputes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    escrow_id INT UNSIGNED NOT NULL,
    opened_by INT UNSIGNED NOT NULL,
    reason VARCHAR(255) NOT NULL,
    status ENUM('open','resolved_release','resolved_refund','dismissed') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_disp_escrow FOREIGN KEY (escrow_id) REFERENCES escrows(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Datos demo
INSERT INTO users (name, email, password_hash, role)
SELECT 'Admin', 'admin@demo.com', '$2y$10$eXk1ZUq7o0L5A0iGGMbFZew3iVjzV3Jhp2x9QqgNwixCqL6sMnb62', 'admin'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email='admin@demo.com');

INSERT INTO users (name, email, password_hash, role)
SELECT 'Demo', 'demo@demo.com', '$2y$10$rD9Zbf8F6bZ4fKkYw6m3ZOGD4g5rIR2E2rs8o6TzPzjHb.i8PqEkm', 'user'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email='demo@demo.com');

INSERT INTO wallets (user_id, balance)
SELECT id, 150.00 FROM users WHERE email='demo@demo.com'
ON DUPLICATE KEY UPDATE balance = wallets.balance;

INSERT INTO profiles (user_id, bio, skills, location)
SELECT id, 'Usuario demo para pruebas', 'diseño,edición,escritura', 'Ciudad Demo'
FROM users WHERE email='demo@demo.com'
ON DUPLICATE KEY UPDATE bio = VALUES(bio), skills=VALUES(skills), location=VALUES(location);

INSERT INTO services (user_id, title, description, category, location, price, status, is_approved)
SELECT (SELECT id FROM users WHERE email='demo@demo.com'),
       'Diseño de logo pro',
       'Logo profesional con 3 propuestas y 2 rondas de revisión. Entrega en 48h.',
       'Diseño', 'Ciudad Demo', 25.00, 'active', 1
WHERE NOT EXISTS (SELECT 1 FROM services);
