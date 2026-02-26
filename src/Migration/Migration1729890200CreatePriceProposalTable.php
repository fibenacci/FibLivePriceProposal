<?php declare(strict_types=1);

namespace Fib\PriceProposal\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1729890200CreatePriceProposalTable extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1729890200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<SQL
            CREATE TABLE IF NOT EXISTS `fib_price_proposal` (
                `id` BINARY(16) NOT NULL,
                `product_id` BINARY(16) NOT NULL,
                `product_version_id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NULL,
                `customer_id` BINARY(16) NULL,
                `currency_id` BINARY(16) NOT NULL,
                `email` VARCHAR(255) NOT NULL,
                `status` VARCHAR(32) NOT NULL,
                `requested_price` DECIMAL(20,6) NOT NULL,
                `final_price` DECIMAL(20,6) NULL,
                `message` LONGTEXT NULL,
                `decision_message` LONGTEXT NULL,
                `token` VARCHAR(64) NOT NULL,
                `token_expires_at` DATETIME(3) NULL,
                `decision_at` DATETIME(3) NULL,
                `redeemed_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.fib_price_proposal.token` (`token`),
                KEY `idx.fib_price_proposal.product_id` (`product_id`),
                KEY `idx.fib_price_proposal.customer_id` (`customer_id`),
                KEY `idx.fib_price_proposal.status` (`status`),
                CONSTRAINT `fk.fib_price_proposal.product_id` FOREIGN KEY (`product_id`, `product_version_id`)
                    REFERENCES `product` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.fib_price_proposal.customer_id` FOREIGN KEY (`customer_id`)
                    REFERENCES `customer` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk.fib_price_proposal.currency_id` FOREIGN KEY (`currency_id`)
                    REFERENCES `currency` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk.fib_price_proposal.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
