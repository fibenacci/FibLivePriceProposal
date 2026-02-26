<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal\Exception;

use Shopware\Core\Framework\ShopwareHttpException;
use Symfony\Component\HttpFoundation\Response;

class PriceProposalException extends ShopwareHttpException
{
    protected int $statusCode = Response::HTTP_BAD_REQUEST;

    private function __construct(string $message, array $parameters = [], private readonly string $errorCode = 'FIB_PRICE_PROPOSAL__GENERIC', int $statusCode = Response::HTTP_BAD_REQUEST)
    {
        parent::__construct($message, $parameters);
        $this->statusCode = $statusCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public static function productNotEligible(string $productId): self
    {
        return new self(
            'fibLiveAuction.error.priceProposal.productNotEligible',
            ['productId' => $productId],
            'FIB_PRICE_PROPOSAL__PRODUCT_NOT_ELIGIBLE'
        );
    }

    public static function invalidAmount(): self
    {
        return new self(
            'fibLiveAuction.error.priceProposal.invalidAmount',
            [],
            'FIB_PRICE_PROPOSAL__INVALID_AMOUNT'
        );
    }

    public static function emailMissing(): self
    {
        return new self(
            'fibLiveAuction.error.priceProposal.emailMissing',
            [],
            'FIB_PRICE_PROPOSAL__EMAIL_MISSING'
        );
    }

    public static function proposalNotFound(string $idOrToken): self
    {
        return new self(
            'fibLiveAuction.error.priceProposal.notFound',
            ['id' => $idOrToken],
            'FIB_PRICE_PROPOSAL__NOT_FOUND',
            Response::HTTP_NOT_FOUND
        );
    }

    public static function proposalExpired(): self
    {
        return new self(
            'fibLiveAuction.error.priceProposal.expired',
            [],
            'FIB_PRICE_PROPOSAL__EXPIRED'
        );
    }

    public static function proposalNotAccepted(): self
    {
        return new self(
            'fibLiveAuction.error.priceProposal.notAccepted',
            [],
            'FIB_PRICE_PROPOSAL__NOT_ACCEPTED'
        );
    }

    public static function proposalAlreadyRedeemed(): self
    {
        return new self(
            'fibLiveAuction.error.priceProposal.alreadyRedeemed',
            [],
            'FIB_PRICE_PROPOSAL__ALREADY_REDEEMED'
        );
    }

    public static function checkoutNotPossible(): self
    {
        return new self(
            'fibLiveAuction.error.priceProposal.checkoutNotPossible',
            [],
            'FIB_PRICE_PROPOSAL__CHECKOUT_NOT_POSSIBLE'
        );
    }
}
