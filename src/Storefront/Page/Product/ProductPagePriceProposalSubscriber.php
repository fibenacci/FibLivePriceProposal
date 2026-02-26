<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Page\Product;

use Fib\PriceProposal\Storefront\Struct\CustomerPriceProposalStruct;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class ProductPagePriceProposalSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ProductPriceProposalLoader $priceProposalLoader
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductPageLoadedEvent::class => 'addPriceProposalInformation',
        ];
    }

    public function addPriceProposalInformation(ProductPageLoadedEvent $event): void
    {
        $product = $event->getPage()->getProduct();
        if (!$product instanceof SalesChannelProductEntity) {
            return;
        }

        $proposals = $this->priceProposalLoader->load($product->getId(), $event->getSalesChannelContext());
        if ($proposals->count() === 0) {
            return;
        }

        $product->addExtension(
            CustomerPriceProposalStruct::EXTENSION_NAME,
            new CustomerPriceProposalStruct($proposals)
        );
    }
}
