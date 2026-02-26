<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal\Event;

final class PriceProposalRejectedEvent extends AbstractPriceProposalFlowEvent
{
    public const EVENT_NAME = 'fib.price_proposal.rejected';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
