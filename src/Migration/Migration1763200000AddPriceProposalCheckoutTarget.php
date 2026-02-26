<?php declare(strict_types=1);

namespace Fib\PriceProposal\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1763200000AddPriceProposalCheckoutTarget extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1763200000;
    }

    public function update(Connection $connection): void
    {
        $columns = [];

        if (method_exists($connection, 'createSchemaManager')) {
            $schemaManager = $connection->createSchemaManager();
        } else {
            /** @phpstan-ignore-next-line DBAL 2 compatibility */
            $schemaManager = $connection->getSchemaManager();
        }

        foreach (array_keys($schemaManager->listTableColumns('fib_price_proposal')) as $columnName) {
            $columns[] = strtolower($columnName);
        }

        if (in_array('checkout_target', $columns, true)) {
            return;
        }

        $connection->executeStatement(
            'ALTER TABLE `fib_price_proposal` ADD COLUMN `checkout_target` VARCHAR(32) NULL AFTER `completed_at`'
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
