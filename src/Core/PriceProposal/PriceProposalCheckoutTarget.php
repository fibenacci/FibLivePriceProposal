<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal;

final class PriceProposalCheckoutTarget
{
    public const CART = 'cart';
    public const CHECKOUT = 'checkout';

    public static function normalize(?string $value): string
    {
        return $value === self::CART ? self::CART : self::CHECKOUT;
    }
}
