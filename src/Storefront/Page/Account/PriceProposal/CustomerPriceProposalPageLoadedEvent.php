<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Page\Account\PriceProposal;

use Shopware\Core\Framework\Context;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\PageLoadedEvent;
use Symfony\Component\HttpFoundation\Request;

class CustomerPriceProposalPageLoadedEvent extends PageLoadedEvent
{
    protected CustomerPriceProposalPage $page;
    public function __construct(
        CustomerPriceProposalPage $page,
        SalesChannelContext $salesChannelContext,
        Request $request
    ) {
        $this->page = $page;
        parent::__construct($salesChannelContext, $request);
    }

    public function getPage(): CustomerPriceProposalPage
    {
        return $this->page;
    }
}
