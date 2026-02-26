<?php declare(strict_types=1);

namespace Fib\PriceProposal\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1763100000AddPriceProposalMinimumCustomField extends MigrationStep
{
    private const FIELD_SET_ID = 'f9b9a5b5e6a4465fb25f8e73aebc01b1';
    private const FIELD_ID = '2f43b767b9bc45ea9f7b63c5f7b11f12';

    public function getCreationTimestamp(): int
    {
        return 1763100000;
    }

    public function update(Connection $connection): void
    {
        $exists = $connection->fetchOne(<<<SQL
            SELECT 1
            FROM custom_field
            WHERE `name` = "fib_price_proposal_minimum_price"
        SQL);

        if ($exists) {
            return;
        }

        $connection->insert('custom_field', [
            'id' => Uuid::fromHexToBytes(self::FIELD_ID),
            'name' => 'fib_price_proposal_minimum_price',
            'type' => 'float',
            'config' => json_encode([
                'label' => [
                    'de-DE' => 'Mindestpreisvorschlag',
                    'en-GB' => 'Minimum price proposal',
                ],
                'customFieldType' => 'number',
                'componentName' => 'sw-field',
                'type' => 'number',
                'numberType' => 'float',
                'min' => 0,
                'step' => 0.01,
                'helpText' => [
                    'de-DE' => 'Preisvorschläge unter diesem Betrag werden automatisch abgelehnt.',
                    'en-GB' => 'Price proposals below this amount are rejected automatically.',
                ],
            ], JSON_THROW_ON_ERROR),
            'set_id' => Uuid::fromHexToBytes(self::FIELD_SET_ID),
            'active' => 1,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
