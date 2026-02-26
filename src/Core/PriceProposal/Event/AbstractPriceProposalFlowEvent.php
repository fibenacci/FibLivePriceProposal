<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal\Event;

use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\EventData\ObjectType;
use Shopware\Core\Framework\Event\EventData\ScalarValueType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\ProductAware;
use Shopware\Core\Framework\Event\SalesChannelAware;
use Symfony\Contracts\EventDispatcher\Event;

abstract class AbstractPriceProposalFlowEvent extends Event implements FlowEventAware, MailAware, SalesChannelAware, ProductAware, ScalarValuesAware
{
    public const PRICE_PROPOSAL = 'priceProposal';
    public const CHECKOUT_URL = 'checkoutUrl';

    /**
     * @param array<string, mixed> $priceProposal
     */
    public function __construct(
        private readonly Context $context,
        private readonly string $salesChannelId,
        private readonly string $productId,
        private readonly MailRecipientStruct $recipients,
        private readonly array $priceProposal,
        private readonly ?string $checkoutUrl = null
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add(self::PRICE_PROPOSAL, new ObjectType())
            ->add(self::CHECKOUT_URL, new ScalarValueType('string'))
            ->add(ProductAware::PRODUCT, new EntityType(ProductDefinition::class));
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getSalesChannelId(): string
    {
        return $this->salesChannelId;
    }

    public function getMailStruct(): MailRecipientStruct
    {
        return $this->recipients;
    }

    public function getProductId(): string
    {
        return $this->productId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        $values = [
            self::PRICE_PROPOSAL => $this->priceProposal,
        ];

        if ($this->checkoutUrl !== null) {
            $values[self::CHECKOUT_URL] = $this->checkoutUrl;
        }

        return $values;
    }
}
