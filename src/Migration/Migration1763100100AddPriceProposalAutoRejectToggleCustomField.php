<?php declare(strict_types=1);

namespace Fib\PriceProposal\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1763100100AddPriceProposalAutoRejectToggleCustomField extends MigrationStep
{
    private const FIELD_SET_ID = 'f9b9a5b5e6a4465fb25f8e73aebc01b1';
    private const FIELD_ID = '0f193fd0f4ab47a3b94d494176cf9cf7';

    public function getCreationTimestamp(): int
    {
        return 1763100100;
    }

    public function update(Connection $connection): void
    {
        $exists = $connection->fetchOne(<<<SQL
            SELECT 1
            FROM custom_field
            WHERE `name` = "fib_price_proposal_auto_reject_below_minimum_enabled"
        SQL);

        if ($exists) {
            return;
        }

        $connection->insert('custom_field', [
            'id' => Uuid::fromHexToBytes(self::FIELD_ID),
            'name' => 'fib_price_proposal_auto_reject_below_minimum_enabled',
            'type' => 'bool',
            'config' => json_encode([
                'label' => [
                    'de-DE' => 'Automatisch ablehnen unter Mindestpreis',
                    'en-GB' => 'Auto reject below minimum',
                ],
                'customFieldType' => 'switch',
                'componentName' => 'sw-field',
                'type' => 'switch',
                'helpText' => [
                    'de-DE' => 'Lehnt Preisvorschläge unter dem Mindestpreis für dieses Produkt automatisch ab.',
                    'en-GB' => 'Automatically rejects price proposals below the minimum amount for this product.',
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
