<?php declare(strict_types=1);

namespace Fib\PriceProposal\Storefront\Struct;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalCollection;
use Shopware\Core\Framework\Struct\Struct;

class CustomerPriceProposalStruct extends Struct
{
    final public const EXTENSION_NAME = 'fibCustomerPriceProposals';

    public function __construct(private readonly PriceProposalCollection $proposals)
    {
    }

    public function getProposals(): PriceProposalCollection
    {
        return $this->proposals;
    }

    public function hasProposals(): bool
    {
        return $this->proposals->count() > 0;
    }
}
