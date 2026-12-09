-- Nario Labs CMS schema (MySQL 5.7+ / MariaDB 10.3+)

CREATE TABLE IF NOT EXISTS admins (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(60)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    last_login    DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One table for everything the site showcases: partners, clients, products and games.
CREATE TABLE IF NOT EXISTS items (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type        ENUM('partner','client','product','game') NOT NULL,
    name        VARCHAR(150) NOT NULL,
    url         VARCHAR(255) NOT NULL DEFAULT '',
    logo        VARCHAR(255) NOT NULL DEFAULT '',
    preview     VARCHAR(255) NOT NULL DEFAULT '',
    tagline     VARCHAR(255) NOT NULL DEFAULT '',
    description TEXT NULL,
    status      VARCHAR(40)  NOT NULL DEFAULT '',
    category    VARCHAR(80)  NOT NULL DEFAULT '',
    size        ENUM('sm','wide','tall','lg') NOT NULL DEFAULT 'sm',
    accent      VARCHAR(7)   NOT NULL DEFAULT '',
    embed       TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order  INT NOT NULL DEFAULT 0,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_type (type, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120) NOT NULL,
    email      VARCHAR(160) NOT NULL,
    phone      VARCHAR(40)  NOT NULL DEFAULT '',
    company    VARCHAR(160) NOT NULL DEFAULT '',
    interest   VARCHAR(60)  NOT NULL DEFAULT '',
    budget     VARCHAR(60)  NOT NULL DEFAULT '',
    message    TEXT NOT NULL,
    ip         VARCHAR(45)  NOT NULL DEFAULT '',
    is_read    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    skey   VARCHAR(60) PRIMARY KEY,
    svalue TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Invoice generator (also in data/migrations/2026-12-09-invoices.sql)
CREATE TABLE IF NOT EXISTS `invoices` (
  `id`             int unsigned NOT NULL AUTO_INCREMENT,
  `number`         varchar(40)  NOT NULL,
  `doc_type`       varchar(20)  NOT NULL DEFAULT 'invoice',
  `status`         varchar(20)  NOT NULL DEFAULT 'draft',
  `currency`       char(3)      NOT NULL DEFAULT 'KES',
  `headline`       varchar(200) NOT NULL DEFAULT '',
  `summary`        text,
  `reference`      varchar(100) NOT NULL DEFAULT '',
  `issue_date`     date         NOT NULL,
  `due_date`       date         DEFAULT NULL,
  `client_name`    varchar(160) NOT NULL DEFAULT '',
  `client_company` varchar(160) NOT NULL DEFAULT '',
  `client_email`   varchar(160) NOT NULL DEFAULT '',
  `client_phone`   varchar(60)  NOT NULL DEFAULT '',
  `client_address` text,
  `client_tax_id`  varchar(60)  NOT NULL DEFAULT '',
  `discount_type`  varchar(10)  NOT NULL DEFAULT 'none',
  `discount_value` decimal(15,2) NOT NULL DEFAULT '0.00',
  `tax_label`      varchar(30)  NOT NULL DEFAULT 'VAT',
  `tax_rate`       decimal(6,3) NOT NULL DEFAULT '0.000',
  `subtotal`       decimal(15,2) NOT NULL DEFAULT '0.00',
  `discount_total` decimal(15,2) NOT NULL DEFAULT '0.00',
  `tax_total`      decimal(15,2) NOT NULL DEFAULT '0.00',
  `total`          decimal(15,2) NOT NULL DEFAULT '0.00',
  `amount_paid`    decimal(15,2) NOT NULL DEFAULT '0.00',
  `notes`          text,
  `payment_info`   text,
  `terms`          text,
  `version`        int unsigned NOT NULL DEFAULT '1',
  `created_by`     varchar(60)  NOT NULL DEFAULT '',
  `updated_by`     varchar(60)  NOT NULL DEFAULT '',
  `created_at`     datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_number` (`number`),
  KEY `idx_status` (`status`, `issue_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bill of quantities: one row per line item or section heading.
CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id`          int unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id`  int unsigned NOT NULL,
  `sort_order`  int          NOT NULL DEFAULT '0',
  `kind`        varchar(10)  NOT NULL DEFAULT 'item',
  `description` varchar(255) NOT NULL DEFAULT '',
  `details`     text,
  `unit`        varchar(30)  NOT NULL DEFAULT '',
  `qty`         decimal(15,3) NOT NULL DEFAULT '0.000',
  `rate`        decimal(15,2) NOT NULL DEFAULT '0.00',
  `amount`      decimal(15,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `idx_invoice` (`invoice_id`, `sort_order`),
  CONSTRAINT `fk_items_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every save is a new version: who, when, what changed, and a full JSON snapshot.
CREATE TABLE IF NOT EXISTS `invoice_revisions` (
  `id`          int unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id`  int unsigned NOT NULL,
  `version`     int unsigned NOT NULL,
  `action`      varchar(20)  NOT NULL DEFAULT 'updated',
  `summary`     text,
  `note`        varchar(255) NOT NULL DEFAULT '',
  `snapshot`    longtext     NOT NULL,
  `file`        varchar(255) NOT NULL DEFAULT '',
  `total`       decimal(15,2) NOT NULL DEFAULT '0.00',
  `changed_by`  varchar(60)  NOT NULL DEFAULT '',
  `ip`          varchar(45)  NOT NULL DEFAULT '',
  `created_at`  datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoice_version` (`invoice_id`, `version`),
  CONSTRAINT `fk_revisions_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
