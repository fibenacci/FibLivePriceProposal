<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Page\Account\PriceProposal;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalCollection;
use Shopware\Core\Checkout\Cart\CartException;
use Shopware\Core\Checkout\Cart\Exception\CustomerNotLoggedInException;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\GenericPageLoader;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class CustomerPriceProposalPageLoader
{
    /**
     * @internal
     */
    public function __construct(
        private readonly GenericPageLoader $genericLoader,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly EntityRepository $priceProposalRepository
    ) {
    }

    /**
     * @throws CustomerNotLoggedInException
     */
    public function load(Request $request, SalesChannelContext $context): CustomerPriceProposalPage
    {
        if (!$context->getCustomerId()) {
            throw CartException::customerNotLoggedIn();
        }

        $page = $this->genericLoader->load($request, $context);
        $page = CustomerPriceProposalPage::createFrom($page);

        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('customerId', $context->getCustomerId()))
            ->addAssociation('product')
            ->addAssociation('order')
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->setLimit(50);

        $result = $this->priceProposalRepository->search($criteria, $context->getContext());

        /** @var PriceProposalCollection $proposals */
        $proposals = $result->getEntities();

        $page->setProposals($proposals);
        $page->setTotal($result->getTotal());

        $this->eventDispatcher->dispatch(
            new CustomerPriceProposalPageLoadedEvent($page, $context, $request)
        );

        return $page;
    }
}
