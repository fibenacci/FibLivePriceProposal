<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Page\Account\PriceProposal;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalCollection;
use Shopware\Storefront\Page\Page;

class CustomerPriceProposalPage extends Page
{
    protected PriceProposalCollection $proposals;

    protected int $total = 0;

    public function getProposals(): PriceProposalCollection
    {
        return $this->proposals;
    }

    public function setProposals(PriceProposalCollection $proposals): void
    {
        $this->proposals = $proposals;
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function setTotal(int $total): void
    {
        $this->total = $total;
    }
}
