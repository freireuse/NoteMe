-- NoteMe: Checkout, Orders and Payments Management
-- Run AFTER customization.sql (creates users) and product_cart.sql (creates products).
USE noteme;
SET NAMES utf8mb4;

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
