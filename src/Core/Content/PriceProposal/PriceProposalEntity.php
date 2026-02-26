<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\Content\PriceProposal;

use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;

class PriceProposalEntity extends Entity
{
    use EntityIdTrait;

    protected string $productId;

    protected string $productVersionId;

    protected ?string $salesChannelId = null;

    protected ?string $customerId = null;

    protected ?string $orderId = null;

    protected ?string $orderVersionId = null;

    protected string $currencyId;

    protected string $email;

    protected string $proposalNumber;

    protected string $status;

    protected float $requestedPrice = 0.0;

    protected ?string $finalPrice = null;

    protected ?string $message = null;

    protected ?string $decisionMessage = null;

    protected string $token;

    protected ?\DateTimeInterface $tokenExpiresAt = null;

    protected ?\DateTimeInterface $decisionAt = null;

    protected ?\DateTimeInterface $redeemedAt = null;

    protected ?\DateTimeInterface $completedAt = null;

    protected ?string $checkoutTarget = null;

    protected ?ProductEntity $product = null;

    protected ?CustomerEntity $customer = null;

    protected ?OrderEntity $order = null;

    protected ?CurrencyEntity $currency = null;

    protected ?SalesChannelEntity $salesChannel = null;

    public function getProductId(): string
    {
        return $this->productId;
    }

    public function setProductId(string $productId): void
    {
        $this->productId = $productId;
    }

    public function getProductVersionId(): string
    {
        return $this->productVersionId;
    }

    public function setProductVersionId(string $productVersionId): void
    {
        $this->productVersionId = $productVersionId;
    }

    public function getSalesChannelId(): ?string
    {
        return $this->salesChannelId;
    }

    public function setSalesChannelId(?string $salesChannelId): void
    {
        $this->salesChannelId = $salesChannelId;
    }

    public function getCustomerId(): ?string
    {
        return $this->customerId;
    }

    public function setCustomerId(?string $customerId): void
    {
        $this->customerId = $customerId;
    }

    public function getOrderId(): ?string
    {
        return $this->orderId;
    }

    public function setOrderId(?string $orderId): void
    {
        $this->orderId = $orderId;
    }

    public function getOrderVersionId(): ?string
    {
        return $this->orderVersionId;
    }

    public function setOrderVersionId(?string $orderVersionId): void
    {
        $this->orderVersionId = $orderVersionId;
    }

    public function getCurrencyId(): string
    {
        return $this->currencyId;
    }

    public function setCurrencyId(string $currencyId): void
    {
        $this->currencyId = $currencyId;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = $email;
    }

    public function getProposalNumber(): string
    {
        return $this->proposalNumber;
    }

    public function setProposalNumber(string $proposalNumber): void
    {
        $this->proposalNumber = $proposalNumber;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function getRequestedPrice(): float
    {
        return $this->requestedPrice;
    }

    public function setRequestedPrice(float $requestedPrice): void
    {
        $this->requestedPrice = $requestedPrice;
    }

    public function getFinalPrice(): ?string
    {
        return $this->finalPrice;
    }

    public function setFinalPrice(?string $finalPrice): void
    {
        $this->finalPrice = $finalPrice;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): void
    {
        $this->message = $message;
    }

    public function getDecisionMessage(): ?string
    {
        return $this->decisionMessage;
    }

    public function setDecisionMessage(?string $decisionMessage): void
    {
        $this->decisionMessage = $decisionMessage;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function setToken(string $token): void
    {
        $this->token = $token;
    }

    public function getTokenExpiresAt(): ?\DateTimeInterface
    {
        return $this->tokenExpiresAt;
    }

    public function setTokenExpiresAt(?\DateTimeInterface $tokenExpiresAt): void
    {
        $this->tokenExpiresAt = $tokenExpiresAt;
    }

    public function getDecisionAt(): ?\DateTimeInterface
    {
        return $this->decisionAt;
    }

    public function setDecisionAt(?\DateTimeInterface $decisionAt): void
    {
        $this->decisionAt = $decisionAt;
    }

    public function getRedeemedAt(): ?\DateTimeInterface
    {
        return $this->redeemedAt;
    }

    public function setRedeemedAt(?\DateTimeInterface $redeemedAt): void
    {
        $this->redeemedAt = $redeemedAt;
    }

    public function getCompletedAt(): ?\DateTimeInterface
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeInterface $completedAt): void
    {
        $this->completedAt = $completedAt;
    }

    public function getCheckoutTarget(): ?string
    {
        return $this->checkoutTarget;
    }

    public function setCheckoutTarget(?string $checkoutTarget): void
    {
        $this->checkoutTarget = $checkoutTarget;
    }

    public function getProduct(): ?ProductEntity
    {
        return $this->product;
    }

    public function setProduct(?ProductEntity $product): void
    {
        $this->product = $product;
    }

    public function getCustomer(): ?CustomerEntity
    {
        return $this->customer;
    }

    public function setCustomer(?CustomerEntity $customer): void
    {
        $this->customer = $customer;
    }

    public function getOrder(): ?OrderEntity
    {
        return $this->order;
    }

    public function setOrder(?OrderEntity $order): void
    {
        $this->order = $order;
    }

    public function getCurrency(): ?CurrencyEntity
    {
        return $this->currency;
    }

    public function setCurrency(?CurrencyEntity $currency): void
    {
        $this->currency = $currency;
    }

    public function getSalesChannel(): ?SalesChannelEntity
    {
        return $this->salesChannel;
    }

    public function setSalesChannel(?SalesChannelEntity $salesChannel): void
    {
        $this->salesChannel = $salesChannel;
    }
}
