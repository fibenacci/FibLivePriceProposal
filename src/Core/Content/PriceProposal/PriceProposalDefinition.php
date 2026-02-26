<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\Content\PriceProposal;

use Shopware\Core\Checkout\Customer\CustomerDefinition;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\CreatedAtField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ReferenceVersionField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\UpdatedAtField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\Currency\CurrencyDefinition;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;

class PriceProposalDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'fib_price_proposal';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return PriceProposalEntity::class;
    }

    public function getCollectionClass(): string
    {
        return PriceProposalCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('product_id', 'productId', ProductDefinition::class))->addFlags(new Required()),
            (new ReferenceVersionField(ProductDefinition::class, 'product_version_id'))->addFlags(new Required()),
            new FkField('sales_channel_id', 'salesChannelId', SalesChannelDefinition::class),
            new FkField('customer_id', 'customerId', CustomerDefinition::class),
            new FkField('order_id', 'orderId', OrderDefinition::class),
            new ReferenceVersionField(OrderDefinition::class, 'order_version_id'),
            (new FkField('currency_id', 'currencyId', CurrencyDefinition::class))->addFlags(new Required()),
            (new StringField('email', 'email'))->addFlags(new Required()),
            (new StringField('proposal_number', 'proposalNumber', 64))->addFlags(new Required()),
            (new StringField('status', 'status', 32))->addFlags(new Required()),
            (new FloatField('requested_price', 'requestedPrice'))->addFlags(new Required()),
            new FloatField('final_price', 'finalPrice'),
            new LongTextField('message', 'message'),
            new LongTextField('decision_message', 'decisionMessage'),
            (new StringField('token', 'token', 64))->addFlags(new Required()),
            new DateTimeField('token_expires_at', 'tokenExpiresAt'),
            new DateTimeField('decision_at', 'decisionAt'),
            new DateTimeField('redeemed_at', 'redeemedAt'),
            new DateTimeField('completed_at', 'completedAt'),
            new StringField('checkout_target', 'checkoutTarget', 32),

            new ManyToOneAssociationField('product', 'product_id', ProductDefinition::class, 'id', false),
            new ManyToOneAssociationField('customer', 'customer_id', CustomerDefinition::class, 'id', true),
            new ManyToOneAssociationField('order', 'order_id', OrderDefinition::class, 'id', true),
            new ManyToOneAssociationField('currency', 'currency_id', CurrencyDefinition::class, 'id', false),
            new ManyToOneAssociationField('salesChannel', 'sales_channel_id', SalesChannelDefinition::class, 'id', true),

            new CreatedAtField(),
            new UpdatedAtField(),
        ]);
    }
}
