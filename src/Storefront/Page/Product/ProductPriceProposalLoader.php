<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Page\Product;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class ProductPriceProposalLoader
{
    public function __construct(
        private readonly EntityRepository $priceProposalRepository
    ) {
    }

    public function load(?string $productId, SalesChannelContext $context): PriceProposalCollection
    {
        if ($productId === null || !$context->getCustomerId()) {
            return new PriceProposalCollection();
        }

        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('productId', $productId))
            ->addFilter(new EqualsFilter('customerId', $context->getCustomerId()))
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->setLimit(10);

        /** @var PriceProposalCollection $proposals */
        $proposals = $this->priceProposalRepository
            ->search($criteria, $context->getContext())
            ->getEntities();

        return $proposals;
    }
}
