-- NoteMe: Design Customization Management
CREATE DATABASE IF NOT EXISTS noteme CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE noteme;
SET NAMES utf8mb4;

-- Skipped automatically if you already have a users table
CREATE TABLE IF NOT EXISTS users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    name          VARCHAR(100) NOT NULL,
    age           INT          NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    address       TEXT         NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('customer','admin') NOT NULL DEFAULT 'customer'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS design_templates (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    description VARCHAR(255) NOT NULL,
    cover_title VARCHAR(60)  NOT NULL,
    tagline     VARCHAR(100) NOT NULL,
    color_class VARCHAR(20)  NOT NULL DEFAULT '',
    base_price  DECIMAL(10,2) NOT NULL DEFAULT 199.00,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS color_palettes (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    name      VARCHAR(60)  NOT NULL UNIQUE,
    colors    VARCHAR(100) NOT NULL DEFAULT '',
    extra_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    is_custom TINYINT(1)   NOT NULL DEFAULT 0,
    is_active TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customization_requests (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    request_code   VARCHAR(30)  NOT NULL UNIQUE,
    user_id        INT          NOT NULL,
    template_id    INT          NOT NULL,
    palette_id     INT          NOT NULL,
    custom_palette VARCHAR(150) NULL,
    instructions   TEXT         NULL,
    customer_name    VARCHAR(100) NULL,
    delivery_address VARCHAR(500) NULL,
    payment_method   VARCHAR(30)  NULL,
    base_price     DECIMAL(10,2) NOT NULL,
    palette_fee    DECIMAL(10,2) NOT NULL,
    total_price    DECIMAL(10,2) NOT NULL,
    status         ENUM('pending','progress','delivered') NOT NULL DEFAULT 'pending',
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    confirmed_at   DATETIME     NULL,
    completed_at   DATETIME     NULL,
    INDEX idx_requests_user (user_id),
    INDEX idx_requests_status (status),
    CONSTRAINT fk_request_template FOREIGN KEY (template_id) REFERENCES design_templates(id),
    CONSTRAINT fk_request_palette  FOREIGN KEY (palette_id)  REFERENCES color_palettes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Starting data (safe to run again)
INSERT IGNORE INTO design_templates (name, description, cover_title, tagline, color_class, base_price) VALUES
('Soft Study Layout',  'Simple and organized pages for class notes and study sessions.', 'Soft Study',         'Notes • Review • Plan',   '',      199.00),
('Creative Portfolio', 'A playful layout for projects and creative work.',               'Creative Portfolio', 'Projects • Ideas • Work', 'peach', 199.00),
('Daily Planner',      'A clean planner for schedules and daily priorities.',            'Daily Planner',      'Plan • Track • Reflect',  'mint',  199.00);

INSERT IGNORE INTO color_palettes (name, colors, extra_fee, is_custom) VALUES
('Lavender Dream', '#b9a7e8,#e9e2fb,#fff7e6',  0.00, 0),
('Blush Pink',     '#f4a9c0,#fbd9e3,#fff7e6',  0.00, 0),
('Warm Cream',     '#f6e7c1,#fff7e6,#d9b98c',  0.00, 0),
('Sage Garden',    '#a9c4a0,#dcead7,#fff7e6',  0.00, 0),
('Soft Blue',      '#a8c8ec,#dbe9f9,#fff7e6',  0.00, 0),
('My own colors',  '',                        50.00, 1);
