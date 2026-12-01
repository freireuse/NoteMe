-- ============================================================================
-- NoteMe : complete database (fresh install)
-- Paste this whole file into phpMyAdmin > SQL tab and press "Go".
-- It is safe to run again: tables use IF NOT EXISTS and seed rows use
-- INSERT IGNORE, so nothing is duplicated and nothing you edited is overwritten.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS noteme CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE noteme;
SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. ACCOUNTS (Members 1-2: sign up / log in / admin)
-- ----------------------------------------------------------------------------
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

-- ----------------------------------------------------------------------------
-- 2. PRODUCTS AND CART (Member 3)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS products (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    product_code VARCHAR(50)   NOT NULL UNIQUE,
    name         VARCHAR(150)  NOT NULL,
    description  TEXT,
    price        DECIMAL(10,2) NOT NULL,
    category     VARCHAR(100),
    image_path   VARCHAR(255),
    is_available TINYINT(1)    NOT NULL DEFAULT 1,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cart_items (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    product_id INT NOT NULL,
    quantity   INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_product (user_id, product_id),
    CONSTRAINT fk_cart_user    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
    CONSTRAINT fk_cart_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    CONSTRAINT chk_cart_quantity CHECK (quantity >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------------------
-- 3. DESIGN CUSTOMIZATION (Member 2/3)
-- ----------------------------------------------------------------------------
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
    id               INT AUTO_INCREMENT PRIMARY KEY,
    request_code     VARCHAR(30)  NOT NULL UNIQUE,
    user_id          INT          NOT NULL,
    template_id      INT          NOT NULL,
    palette_id       INT          NOT NULL,
    custom_palette   VARCHAR(150) NULL,
    instructions     TEXT         NULL,
    customer_name    VARCHAR(100) NULL,
    delivery_address VARCHAR(500) NULL,
    payment_method   VARCHAR(30)  NULL,
    payment_status   ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
    base_price       DECIMAL(10,2) NOT NULL,
    palette_fee      DECIMAL(10,2) NOT NULL,
    total_price      DECIMAL(10,2) NOT NULL,
    status           ENUM('pending','progress','delivered') NOT NULL DEFAULT 'pending',
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    confirmed_at     DATETIME     NULL,
    completed_at     DATETIME     NULL,
    INDEX idx_requests_user (user_id),
    INDEX idx_requests_status (status),
    CONSTRAINT fk_request_template FOREIGN KEY (template_id) REFERENCES design_templates(id),
    CONSTRAINT fk_request_palette  FOREIGN KEY (palette_id)  REFERENCES color_palettes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------------------
-- 4. CHECKOUT, ORDERS AND PAYMENTS (Member 4)
-- ----------------------------------------------------------------------------
-- One row per submitted checkout of ready-made products
CREATE TABLE IF NOT EXISTS orders (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    order_code       VARCHAR(30)   NOT NULL UNIQUE,
    user_id          INT           NOT NULL,
    customer_name    VARCHAR(100)  NOT NULL,
    delivery_address VARCHAR(500)  NOT NULL,
    total_amount     DECIMAL(10,2) NOT NULL,
    payment_method   VARCHAR(30)   NOT NULL,
    order_status     ENUM('pending','progress','delivered') NOT NULL DEFAULT 'pending',
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    confirmed_at     DATETIME      NULL,
    completed_at     DATETIME      NULL,
    INDEX idx_orders_user (user_id),
    INDEX idx_orders_status (order_status),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Products on each order. Name and price are copied at checkout time,
-- so old orders stay correct even if a product is renamed or repriced.
CREATE TABLE IF NOT EXISTS order_items (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    order_id     INT           NOT NULL,
    product_id   INT           NULL,
    product_code VARCHAR(50)   NOT NULL,
    product_name VARCHAR(150)  NOT NULL,
    unit_price   DECIMAL(10,2) NOT NULL,
    quantity     INT           NOT NULL,
    subtotal     DECIMAL(10,2) NOT NULL,
    INDEX idx_items_order (order_id),
    CONSTRAINT fk_items_order   FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
    CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
    CONSTRAINT chk_items_qty CHECK (quantity >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Selected payment method and its status (payments are demo only)
CREATE TABLE IF NOT EXISTS payments (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    order_id       INT           NOT NULL UNIQUE,
    method         VARCHAR(30)   NOT NULL,
    amount         DECIMAL(10,2) NOT NULL,
    payment_status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
    created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at        DATETIME      NULL,
    CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------------------------
-- 5. CUSTOMER SUPPORT (About & Support page > admin "Inquiries")
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS support_inquiries (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT           NULL,
    name         VARCHAR(100)  NOT NULL,
    email        VARCHAR(150)  NOT NULL,
    inquiry_type VARCHAR(40)   NOT NULL,
    message      TEXT          NOT NULL,
    status       ENUM('new','in_progress','resolved') NOT NULL DEFAULT 'new',
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inquiries_status (status),
    CONSTRAINT fk_inquiries_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- STARTING DATA
-- ============================================================================

-- Admin account.   username: admin     password: Admin@123
-- (Log in on login.html with "Admin" selected. Change the password after the demo.)
INSERT IGNORE INTO users (username, name, age, email, address, password_hash, role) VALUES
('admin', 'NoteMe Admin', 30, 'admin@noteme.local', 'NoteMe HQ, Philippines',
 '$2y$10$hHeFi0SvP0YxZ3tIjJi1GOesr.pvpUnZszK1Lw3Ac63w4pbnFjmpa', 'admin');

-- Design templates and color palettes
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

-- Products (20 digital products + 19 Canva collection designs)
INSERT IGNORE INTO products (product_code, name, description, price, category, image_path, is_available) VALUES
('planner', 'Weekly Reset Planner', 'Organize your week with a simple and aesthetic planner.', 149.00, 'Digital Products', NULL, 1),
('study', 'Study Session Kit', 'Stay focused and organized during your study sessions.', 99.00, 'Digital Products', NULL, 1),
('creator', 'Creator Business Bundle', 'Helpful digital templates for content creators and small businesses.', 249.00, 'Digital Products', NULL, 1),
('journal', 'Everyday Digital Journal', 'A digital space for your thoughts, plans, and daily reflections.', 129.00, 'Digital Products', NULL, 1),
('budget', 'Monthly Budget Tracker', 'Track your monthly expenses, savings, and budget.', 119.00, 'Digital Products', NULL, 1),
('habit', 'Habit Tracker Bundle', 'Build consistent routines and track your daily habits.', 89.00, 'Digital Products', NULL, 1),
('notes', 'Aesthetic Digital Notes', 'Keep your notes neat, organized, and easy to review.', 99.00, 'Digital Products', NULL, 1),
('goals', 'Goal Setting Workbook', 'Plan your goals and break them into manageable steps.', 109.00, 'Digital Products', NULL, 1),
('meal', 'Meal Planner', 'Organize your meals and weekly food plans.', 89.00, 'Digital Products', NULL, 1),
('fitness', 'Wellness Journal', 'Keep track of your wellness routines and reflections.', 129.00, 'Digital Products', NULL, 1),
('content', 'Content Calendar', 'Plan and organize your social media content.', 149.00, 'Digital Products', NULL, 1),
('resume', 'Resume Template Kit', 'Create a clean and organized resume.', 99.00, 'Digital Products', NULL, 1),
('finance', 'Savings Challenge Kit', 'Make saving money more organized with simple trackers.', 79.00, 'Digital Products', NULL, 1),
('reading', 'Reading Journal', 'Track your reading progress, notes, and favorite books.', 89.00, 'Digital Products', NULL, 1),
('travel', 'Travel Planner', 'Organize your travel plans, itinerary, and expenses.', 119.00, 'Digital Products', NULL, 1),
('project', 'Project Management Kit', 'Manage tasks, deadlines, and project progress.', 179.00, 'Digital Products', NULL, 1),
('presentation', 'Presentation Template Kit', 'Create organized and visually pleasing presentations.', 159.00, 'Digital Products', NULL, 1),
('business', 'Small Business Starter Kit', 'Useful templates for organizing a small business.', 199.00, 'Digital Products', NULL, 1),
('daily', 'Daily Productivity Kit', 'Plan your daily tasks and keep track of priorities.', 139.00, 'Digital Products', NULL, 1),
('case-file', 'Case File', 'Digital notes and document templates designed to make organizing your schoolwork easier.', 149.00, 'Digital Products', NULL, 1),
('canva-1', 'University Series 01', 'University Series · Campus template', 149.00, 'University Series', 'page-01.jpg', 1),
('canva-2', 'University Series 02', 'University Series · Campus template', 149.00, 'University Series', 'page-02.jpg', 1),
('canva-3', 'University Series 03', 'University Series · Campus template', 149.00, 'University Series', 'page-03.jpg', 1),
('canva-4', 'University Series 04', 'University Series · Campus template', 149.00, 'University Series', 'page-04.jpg', 1),
('canva-5', 'University Series 05', 'University Series · Campus template', 149.00, 'University Series', 'page-05.jpg', 1),
('canva-6', 'Color Combination 01', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-06.jpg', 1),
('canva-7', 'Color Combination 02', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-07.jpg', 1),
('canva-8', 'Color Combination 03', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-08.jpg', 1),
('canva-9', 'Color Combination 04', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-09.jpg', 1),
('canva-10', 'Color Combination 05', 'Color Combinations · Palette variation', 179.00, 'Color Combinations', 'page-10.jpg', 1),
('canva-11', 'Game Series 01', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-11.jpg', 1),
('canva-12', 'Game Series 02', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-12.jpg', 1),
('canva-13', 'Game Series 03', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-13.jpg', 1),
('canva-14', 'Game Series 04', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-14.jpg', 1),
('canva-15', 'Game Series 05', 'Game Series · Spider-Man theme', 199.00, 'Game Series', 'page-15.jpg', 1),
('canva-16', 'Customized Template 01', 'Customized Templates · Personalized design', 249.00, 'Customized Templates', 'page-16.jpg', 1),
('canva-17', 'Customized Template 02', 'Customized Templates · Personalized design', 249.00, 'Customized Templates', 'page-17.jpg', 1),
('canva-18', 'Customized Template 03', 'Customized Templates · Personalized design', 249.00, 'Customized Templates', 'page-18.jpg', 1),
('canva-19', 'Customized Template 04', 'Customized Templates · Personalized design', 249.00, 'Customized Templates', 'page-19.jpg', 1);
