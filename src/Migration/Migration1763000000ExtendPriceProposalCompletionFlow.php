<?php declare(strict_types=1);

namespace Fib\PriceProposal\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1763000000ExtendPriceProposalCompletionFlow extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1763000000;
    }

    public function update(Connection $connection): void
    {
        $schemaManager = method_exists($connection, 'createSchemaManager')
            ? $connection->createSchemaManager()
            : $connection->getSchemaManager();

        $columns = array_map(
            static fn (string $columnName): string => strtolower($columnName),
            array_keys($schemaManager->listTableColumns('fib_price_proposal'))
        );

        if (!in_array('order_id', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `fib_price_proposal` ADD COLUMN `order_id` BINARY(16) NULL AFTER `customer_id`');
        }

        if (!in_array('order_version_id', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `fib_price_proposal` ADD COLUMN `order_version_id` BINARY(16) NULL AFTER `order_id`');
        }

        if (!in_array('completed_at', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `fib_price_proposal` ADD COLUMN `completed_at` DATETIME(3) NULL AFTER `redeemed_at`');
        }

        $connection->executeStatement(
            'UPDATE `fib_price_proposal` SET `order_version_id` = :liveVersion WHERE `order_id` IS NOT NULL AND `order_version_id` IS NULL',
            ['liveVersion' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        $indexes = $schemaManager->listTableIndexes('fib_price_proposal');
        if (!isset($indexes['idx.fib_price_proposal.order_id'])) {
            $connection->executeStatement('CREATE INDEX `idx.fib_price_proposal.order_id` ON `fib_price_proposal` (`order_id`)');
        }
        if (!isset($indexes['idx.fib_price_proposal.order_reference'])) {
            $connection->executeStatement('CREATE INDEX `idx.fib_price_proposal.order_reference` ON `fib_price_proposal` (`order_id`, `order_version_id`)');
        }

        $foreignKeys = $schemaManager->listTableForeignKeys('fib_price_proposal');
        foreach ($foreignKeys as $foreignKey) {
            if (strtolower($foreignKey->getName()) !== 'fk.fib_price_proposal.order_id') {
                continue;
            }

            $connection->executeStatement('ALTER TABLE `fib_price_proposal` DROP FOREIGN KEY `fk.fib_price_proposal.order_id`');
            break;
        }

        $foreignKeys = $schemaManager->listTableForeignKeys('fib_price_proposal');
        $hasCompositeOrderFk = false;
        foreach ($foreignKeys as $foreignKey) {
            if (strtolower($foreignKey->getName()) !== 'fk.fib_price_proposal.order') {
                continue;
            }

            $hasCompositeOrderFk = true;
            break;
        }

        if (!$hasCompositeOrderFk) {
            $connection->executeStatement(
                'ALTER TABLE `fib_price_proposal` ADD CONSTRAINT `fk.fib_price_proposal.order` FOREIGN KEY (`order_id`, `order_version_id`) REFERENCES `order` (`id`, `version_id`) ON DELETE SET NULL ON UPDATE CASCADE'
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
