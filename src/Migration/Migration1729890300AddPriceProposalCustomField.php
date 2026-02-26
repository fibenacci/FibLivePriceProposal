<?php declare(strict_types=1);

namespace Fib\PriceProposal\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1729890300AddPriceProposalCustomField extends MigrationStep
{
    private const FIELD_SET_ID = 'f9b9a5b5e6a4465fb25f8e73aebc01b1';
    private const FIELD_ID = 'da6a7c8df4df4cc7b194d3d739f1b05b';

    public function getCreationTimestamp(): int
    {
        return 1729890300;
    }

    public function update(Connection $connection): void
    {
        $this->createFieldSet($connection);
        $this->createField($connection);
        $this->createRelation($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function createFieldSet(Connection $connection): void
    {
        $exists = $connection->fetchOne(<<<SQL
            SELECT 1
            FROM custom_field_set
            WHERE `name` = "fib_price_proposal"
        SQL);

        if ($exists) {
            return;
        }

        $connection->insert('custom_field_set', [
            'id' => Uuid::fromHexToBytes(self::FIELD_SET_ID),
            'name' => 'fib_price_proposal',
            'config' => json_encode([
                'label' => [
                    'de-DE' => 'Preisvorschlag',
                    'en-GB' => 'Price proposal',
                ],
            ], JSON_THROW_ON_ERROR),
            'active' => 1,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    private function createField(Connection $connection): void
    {
        $exists = $connection->fetchOne(<<<SQL
            SELECT 1
            FROM custom_field
            WHERE `name` = "fib_price_proposal_enabled"
        SQL);

        if ($exists) {
            return;
        }

        $connection->insert('custom_field', [
            'id' => Uuid::fromHexToBytes(self::FIELD_ID),
            'name' => 'fib_price_proposal_enabled',
            'type' => 'bool',
            'config' => json_encode([
                'label' => [
                    'de-DE' => 'Preisvorschläge erlaubt',
                    'en-GB' => 'Allow price proposals',
                ],
                'customFieldType' => 'switch',
                'componentName' => 'sw-field',
                'type' => 'switch',
            ], JSON_THROW_ON_ERROR),
            'set_id' => Uuid::fromHexToBytes(self::FIELD_SET_ID),
            'active' => 1,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    private function createRelation(Connection $connection): void
    {
        $exists = $connection->fetchOne(<<<SQL
            SELECT 1
            FROM custom_field_set_relation
            WHERE `set_id` = :set
              AND `entity_name` = "product"
        SQL,
            ['set' => Uuid::fromHexToBytes(self::FIELD_SET_ID)]
        );

        if ($exists) {
            return;
        }

        $connection->insert('custom_field_set_relation', [
            'id' => Uuid::fromHexToBytes(Uuid::randomHex()),
            'set_id' => Uuid::fromHexToBytes(self::FIELD_SET_ID),
            'entity_name' => 'product',
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }
}
