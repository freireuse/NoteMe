-- ============================================================================
-- NoteMe : UPGRADE for a database that was already built from the OLD files
-- (customization.sql, product_cart.sql, product_seed.sql, orders.sql).
-- If you are installing from scratch, use database.sql instead and skip this.
-- Run each block once. "Duplicate column name" on block 1 just means it is done.
-- ============================================================================
USE noteme;
SET NAMES utf8mb4;

-- 1. Payment status for customization requests
ALTER TABLE customization_requests
    ADD COLUMN payment_status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending'
    AFTER payment_method;

-- 2. Customer support inquiries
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

-- 3. Admin account.   username: admin     password: Admin@123
INSERT IGNORE INTO users (username, name, age, email, address, password_hash, role) VALUES
('admin', 'NoteMe Admin', 30, 'admin@noteme.local', 'NoteMe HQ, Philippines',
 '$2y$10$hHeFi0SvP0YxZ3tIjJi1GOesr.pvpUnZszK1Lw3Ac63w4pbnFjmpa', 'admin');
