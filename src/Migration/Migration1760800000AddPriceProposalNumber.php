<?php declare(strict_types=1);

namespace Fib\PriceProposal\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1760800000AddPriceProposalNumber extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1760800000;
    }

    public function update(Connection $connection): void
    {
        $schemaManager = $this->getSchemaManager($connection);
        $priceProposalColumns = array_map(
            static fn (string $column): string => strtolower($column),
            array_keys($schemaManager->listTableColumns('fib_price_proposal'))
        );

        $connection->executeStatement(<<<SQL
            CREATE TABLE IF NOT EXISTS `fib_price_proposal_number_sequence` (
                `technical_name` VARCHAR(64) NOT NULL,
                `counter` BIGINT NOT NULL DEFAULT 0,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`technical_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        SQL);

        $connection->executeStatement(<<<SQL
            INSERT INTO `fib_price_proposal_number_sequence` (`technical_name`, `counter`, `created_at`)
            VALUES (:technicalName, 0, NOW(3))
            ON DUPLICATE KEY UPDATE `technical_name` = `technical_name`
        SQL,
            ['technicalName' => 'fib_price_proposal']
        );

        if (!\in_array('proposal_number', $priceProposalColumns, true)) {
            $connection->executeStatement(<<<SQL
                ALTER TABLE `fib_price_proposal`
                ADD COLUMN `proposal_number` VARCHAR(64) NULL AFTER `email`
            SQL);
        }

        $indexExists = (bool) $connection->fetchOne(<<<SQL
                SELECT COUNT(*)
                FROM INFORMATION_SCHEMA.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = :tableName
                  AND INDEX_NAME = :indexName
            SQL,
            [
                'tableName' => 'fib_price_proposal',
                'indexName' => 'uniq.fib_price_proposal.proposal_number',
            ]
        );

        if (!$indexExists) {
            $connection->executeStatement(<<<SQL
                CREATE UNIQUE INDEX `uniq.fib_price_proposal.proposal_number`
                ON `fib_price_proposal` (`proposal_number`)
            SQL);
        }

        // Backfill existing rows deterministically by creation order.
        $connection->executeStatement(
            <<<SQL
UPDATE `fib_price_proposal` p
JOIN (
    SELECT q.id,
           CONCAT(
               'PP-',
               DATE_FORMAT(q.created_at, '%Y'),
               '-',
               LPAD((@rn := @rn + 1), 6, '0')
           ) AS generated_number
    FROM (
        SELECT id, created_at
        FROM `fib_price_proposal`
        WHERE `proposal_number` IS NULL
        ORDER BY created_at ASC, id ASC
    ) q
    JOIN (SELECT @rn := 0) seed
) n ON n.id = p.id
SET p.proposal_number = n.generated_number
WHERE p.proposal_number IS NULL
SQL
        );

        $maxCounter = (int) $connection->fetchOne(
            <<<SQL
SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(`proposal_number`, '-', -1) AS UNSIGNED)), 0)
FROM `fib_price_proposal`
WHERE `proposal_number` IS NOT NULL
SQL
        );

        $connection->executeStatement(
            <<<SQL
UPDATE `fib_price_proposal_number_sequence`
SET `counter` = GREATEST(`counter`, :counter), `updated_at` = NOW(3)
WHERE `technical_name` = :technicalName
SQL,
            [
                'counter' => $maxCounter,
                'technicalName' => 'fib_price_proposal',
            ]
        );

        $columnIsNullable = $connection->fetchOne(
            <<<SQL
SELECT IS_NULLABLE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = :tableName
  AND COLUMN_NAME = :columnName
SQL,
            [
                'tableName' => 'fib_price_proposal',
                'columnName' => 'proposal_number',
            ]
        );

        if ($columnIsNullable === 'YES') {
            $connection->executeStatement(
                <<<SQL
ALTER TABLE `fib_price_proposal`
MODIFY COLUMN `proposal_number` VARCHAR(64) NOT NULL
SQL);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function getSchemaManager(Connection $connection): AbstractSchemaManager
    {
        if (method_exists($connection, 'createSchemaManager')) {
            return $connection->createSchemaManager();
        }

        /** @phpstan-ignore-next-line */
        return $connection->getSchemaManager();
    }
}
