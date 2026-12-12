-- Kidlat Electricity Billing App - database schema (MySQL 5.7+ / MariaDB 10.2+)
--
-- WARNING: drops and recreates every Kidlat table, erasing existing data.
--
-- Normally loaded by setup.php (see run_schema() in includes/seed.php).
-- To import by hand, select your database in phpMyAdmin first: the database
-- name is not set here because it comes from DB_NAME in config/config.php.

SET NAMES utf8mb4;

-- Children first, so foreign keys never block a drop.
DROP TABLE IF EXISTS admin_log;
DROP TABLE IF EXISTS security_answers;
DROP TABLE IF EXISTS password_tokens;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS bill_charges;
DROP TABLE IF EXISTS bills;
DROP TABLE IF EXISTS daily_usage;
DROP TABLE IF EXISTS service_accounts;
DROP TABLE IF EXISTS promotions;
DROP TABLE IF EXISTS rates;
DROP TABLE IF EXISTS users;

-- People who can log in: customers, and the super admin who sees everyone.
-- "pending" = registered but no password set yet. "disabled" = turned off by the super admin.
CREATE TABLE users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name     VARCHAR(120) NOT NULL,
    email         VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NULL,
    status        ENUM('pending', 'active', 'disabled') NOT NULL DEFAULT 'pending',
    role          ENUM('user', 'superadmin') NOT NULL DEFAULT 'user',
    failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until  DATETIME NULL,
    recovery_failed       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    recovery_locked_until DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Electricity accounts. user_id stays NULL until a customer registers or links it.
CREATE TABLE service_accounts (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NULL,
    account_name    VARCHAR(120) NOT NULL,
    account_number  VARCHAR(30)  NOT NULL,
    meter_number    VARCHAR(30)  NOT NULL,
    service_address VARCHAR(255) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_service_accounts_account (account_number),
    UNIQUE KEY uq_service_accounts_meter (meter_number),
    KEY idx_service_accounts_user (user_id),
    CONSTRAINT fk_service_accounts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One meter reading per account per day.
CREATE TABLE daily_usage (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_account_id INT UNSIGNED NOT NULL,
    usage_date         DATE NOT NULL,
    kwh                DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_daily_usage_day (service_account_id, usage_date),
    CONSTRAINT fk_daily_usage_account FOREIGN KEY (service_account_id) REFERENCES service_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Price per kWh. The newest row on or before the billing date applies.
CREATE TABLE rates (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    effective_from        DATE NOT NULL,
    generation_rate       DECIMAL(10,4) NOT NULL,
    transmission_rate     DECIMAL(10,4) NOT NULL,
    distribution_rate     DECIMAL(10,4) NOT NULL,
    system_loss_rate      DECIMAL(10,4) NOT NULL,
    universal_charge_rate DECIMAL(10,4) NOT NULL,
    vat_percent           DECIMAL(5,2) NOT NULL DEFAULT 12.00,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rates_effective_from (effective_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Discounts. max_kwh NULL = no usage limit, valid_to NULL = no end date.
CREATE TABLE promotions (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title          VARCHAR(100) NOT NULL,
    description    VARCHAR(255) NOT NULL DEFAULT '',
    discount_type  ENUM('percent', 'fixed') NOT NULL,
    discount_value DECIMAL(10,2) NOT NULL,
    applies_to     ENUM('total', 'generation', 'transmission', 'distribution', 'system_loss') NOT NULL DEFAULT 'total',
    max_kwh        DECIMAL(10,2) NULL,
    valid_from     DATE NOT NULL,
    valid_to       DATE NULL,
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One bill per account per billing period. "Overdue" is worked out from due_date.
CREATE TABLE bills (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_account_id INT UNSIGNED NOT NULL,
    bill_number        VARCHAR(30) NOT NULL,
    period_start       DATE NOT NULL,
    period_end         DATE NOT NULL,
    due_date           DATE NOT NULL,
    kwh_consumed       DECIMAL(10,2) NOT NULL,
    total_amount       DECIMAL(12,2) NOT NULL,
    status             ENUM('Open', 'Paid') NOT NULL DEFAULT 'Open',
    paid_at            DATETIME NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bills_number (bill_number),
    UNIQUE KEY uq_bills_period (service_account_id, period_start),
    CONSTRAINT fk_bills_account FOREIGN KEY (service_account_id) REFERENCES service_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The lines that add up to a bill. Promotions are stored as negative amounts.
CREATE TABLE bill_charges (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bill_id     INT UNSIGNED NOT NULL,
    charge_type ENUM('generation', 'transmission', 'distribution', 'system_loss', 'government_tax', 'universal_charge', 'promotion') NOT NULL,
    label       VARCHAR(150) NOT NULL,
    rate        DECIMAL(10,4) NULL,
    amount      DECIMAL(12,2) NOT NULL,
    sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_bill_charges_bill (bill_id, sort_order),
    CONSTRAINT fk_bill_charges_bill FOREIGN KEY (bill_id) REFERENCES bills (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every payment attempt. Only the card brand and last 4 digits are ever kept.
CREATE TABLE payments (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bill_id            INT UNSIGNED NOT NULL,
    user_id            INT UNSIGNED NOT NULL,
    amount             DECIMAL(12,2) NOT NULL,
    card_type          ENUM('credit', 'debit') NOT NULL,
    card_brand         VARCHAR(20) NOT NULL,
    card_last4         CHAR(4) NOT NULL,
    cardholder_name    VARCHAR(120) NOT NULL,
    status             ENUM('Approved', 'Declined') NOT NULL,
    authorization_code VARCHAR(20) NULL,
    decline_reason     VARCHAR(150) NULL,
    gateway_reference  VARCHAR(40) NOT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_reference (gateway_reference),
    KEY idx_payments_bill (bill_id),
    KEY idx_payments_user (user_id, created_at),
    CONSTRAINT fk_payments_bill FOREIGN KEY (bill_id) REFERENCES bills (id),
    CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-time links for setting or resetting a password (SHA-256 hash only).
CREATE TABLE password_tokens (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    purpose    ENUM('set', 'reset') NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at    DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_tokens_hash (token_hash),
    KEY idx_password_tokens_user (user_id, purpose),
    CONSTRAINT fk_password_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each customer's three security questions for "Forgot password". question_key points to
-- SECURITY_QUESTIONS in includes/auth.php; only a bcrypt hash of the answer is stored.
CREATE TABLE security_answers (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NOT NULL,
    question_key VARCHAR(40) NOT NULL,
    answer_hash  VARCHAR(255) NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_security_answers_question (user_id, question_key),
    CONSTRAINT fk_security_answers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What the super admin changed, and when.
CREATE TABLE admin_log (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_id   INT UNSIGNED NOT NULL,
    action     VARCHAR(60) NOT NULL,
    details    VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_admin_log_created (created_at),
    CONSTRAINT fk_admin_log_user FOREIGN KEY (admin_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
