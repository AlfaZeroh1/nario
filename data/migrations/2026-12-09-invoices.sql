-- Nario Labs: invoice generator tables.
-- The CMS creates these automatically the first time you open Invoices,
-- so running this file by hand is optional:
--   mysql -u <user> -p nario < data/migrations/2026-12-09-invoices.sql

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
