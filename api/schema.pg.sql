-- PostgreSQL schema (Neon / Railway)
-- Asume base existente (no CREATE DATABASE aquí)
-- Extensiones opcionales (no requeridas)
-- CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

CREATE TABLE IF NOT EXISTS users (
    id BIGSERIAL PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('user','admin')),
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS profiles (
    user_id BIGINT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    avatar_path VARCHAR(255) DEFAULT NULL,
    bio TEXT,
    skills TEXT,
    location VARCHAR(120),
    rating_avg NUMERIC(3,2) NOT NULL DEFAULT 0.00,
    rating_count INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS services (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title VARCHAR(140) NOT NULL,
    description TEXT NOT NULL,
    category VARCHAR(80),
    location VARCHAR(120),
    price NUMERIC(12,2) NOT NULL,
    status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','inactive')),
    is_approved BOOLEAN NOT NULL DEFAULT TRUE,
    rating_avg NUMERIC(3,2) NOT NULL DEFAULT 0.00,
    rating_count INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_services_user ON services(user_id);
CREATE INDEX IF NOT EXISTS idx_services_price ON services(price);
CREATE INDEX IF NOT EXISTS idx_services_category ON services(category);
CREATE INDEX IF NOT EXISTS idx_services_status ON services(status);
CREATE INDEX IF NOT EXISTS idx_services_approved ON services(is_approved);

CREATE TABLE IF NOT EXISTS service_images (
    id BIGSERIAL PRIMARY KEY,
    service_id BIGINT NOT NULL REFERENCES services(id) ON DELETE CASCADE,
    path VARCHAR(255) NOT NULL,
    created_at TIMESTAMPTZ DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_service_images_service ON service_images(service_id);

CREATE TABLE IF NOT EXISTS wallets (
    user_id BIGINT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    balance NUMERIC(12,2) NOT NULL DEFAULT 0.00,
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS wallet_movements (
    id BIGSERIAL PRIMARY KEY,
    wallet_id BIGINT NOT NULL REFERENCES wallets(user_id) ON DELETE CASCADE,
    type TEXT NOT NULL CHECK (type IN ('topup','charge','refund','payout','escrow_hold','escrow_release','transfer_in','transfer_out','withdraw')),
    amount NUMERIC(12,2) NOT NULL,
    description VARCHAR(255),
    ref_id VARCHAR(64),
    created_at TIMESTAMPTZ DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_wallet_mov_wallet ON wallet_movements(wallet_id);

CREATE TABLE IF NOT EXISTS escrows (
    id BIGSERIAL PRIMARY KEY,
    buyer_id BIGINT NOT NULL REFERENCES users(id),
    seller_id BIGINT NOT NULL REFERENCES users(id),
    service_id BIGINT NOT NULL REFERENCES services(id),
    amount NUMERIC(12,2) NOT NULL,
    status TEXT NOT NULL DEFAULT 'hold' CHECK (status IN ('hold','released','refunded','disputed')),
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_escrows_buyer ON escrows(buyer_id);
CREATE INDEX IF NOT EXISTS idx_escrows_seller ON escrows(seller_id);
CREATE INDEX IF NOT EXISTS idx_escrows_status ON escrows(status);

CREATE TABLE IF NOT EXISTS conversations (
    id BIGSERIAL PRIMARY KEY,
    service_id BIGINT NOT NULL REFERENCES services(id) ON DELETE CASCADE,
    buyer_id BIGINT NOT NULL REFERENCES users(id),
    seller_id BIGINT NOT NULL REFERENCES users(id),
    created_at TIMESTAMPTZ DEFAULT NOW(),
    UNIQUE (service_id, buyer_id, seller_id)
);

CREATE TABLE IF NOT EXISTS messages (
    id BIGSERIAL PRIMARY KEY,
    conv_id BIGINT NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,
    sender_id BIGINT NOT NULL REFERENCES users(id),
    body TEXT NOT NULL,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    read_at TIMESTAMPTZ NULL
);

CREATE TABLE IF NOT EXISTS reviews (
    id BIGSERIAL PRIMARY KEY,
    service_id BIGINT NOT NULL REFERENCES services(id) ON DELETE CASCADE,
    rater_id BIGINT NOT NULL REFERENCES users(id),
    rated_user_id BIGINT NOT NULL REFERENCES users(id),
    rating SMALLINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    UNIQUE (service_id, rater_id)
);

CREATE TABLE IF NOT EXISTS notifications (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    type VARCHAR(40) NOT NULL,
    content VARCHAR(255) NOT NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_notif_user_read ON notifications(user_id, is_read);

CREATE TABLE IF NOT EXISTS disputes (
    id BIGSERIAL PRIMARY KEY,
    escrow_id BIGINT NOT NULL REFERENCES escrows(id) ON DELETE CASCADE,
    opened_by BIGINT NOT NULL REFERENCES users(id),
    reason VARCHAR(255) NOT NULL,
    status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','resolved_release','resolved_refund','dismissed')),
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- Datos demo
INSERT INTO users (name, email, password_hash, role)
VALUES ('Admin','admin@demo.com','$2y$10$eXk1ZUq7o0L5A0iGGMbFZew3iVjzV3Jhp2x9QqgNwixCqL6sMnb62','admin')
ON CONFLICT (email) DO NOTHING;

INSERT INTO users (name, email, password_hash, role)
VALUES ('Demo','demo@demo.com','$2y$10$rD9Zbf8F6bZ4fKkYw6m3ZOGD4g5rIR2E2rs8o6TzPzjHb.i8PqEkm','user')
ON CONFLICT (email) DO NOTHING;

INSERT INTO wallets (user_id, balance)
SELECT id, 150.00 FROM users WHERE email='demo@demo.com'
ON CONFLICT (user_id) DO NOTHING;

INSERT INTO profiles (user_id, bio, skills, location)
SELECT id, 'Usuario demo para pruebas', 'diseño,edición,escritura', 'Ciudad Demo'
FROM users WHERE email='demo@demo.com'
ON CONFLICT (user_id) DO NOTHING;

INSERT INTO services (user_id, title, description, category, location, price, status, is_approved)
SELECT (SELECT id FROM users WHERE email='demo@demo.com'),
       'Diseño de logo pro',
       'Logo profesional con 3 propuestas y 2 rondas de revisión. Entrega en 48h.',
       'Diseño', 'Ciudad Demo', 25.00, 'active', TRUE
WHERE NOT EXISTS (SELECT 1 FROM services LIMIT 1);
