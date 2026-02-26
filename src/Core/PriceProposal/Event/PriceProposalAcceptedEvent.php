<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal\Event;

final class PriceProposalAcceptedEvent extends AbstractPriceProposalFlowEvent
{
    public const EVENT_NAME = 'fib.price_proposal.accepted';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
