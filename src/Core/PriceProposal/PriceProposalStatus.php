<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal;

final class PriceProposalStatus
{
    public const NEW = 'new';
    public const ACCEPTED = 'accepted';
    public const COMPLETED = 'completed';
    public const REJECTED = 'rejected';

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [
            self::NEW,
            self::ACCEPTED,
            self::COMPLETED,
            self::REJECTED,
        ];
    }
}
