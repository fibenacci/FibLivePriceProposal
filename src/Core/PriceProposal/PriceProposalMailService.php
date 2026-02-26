<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal;

use Fib\PriceProposal\Core\Content\PriceProposal\PriceProposalEntity;
use Shopware\Core\Content\Mail\Service\AbstractMailService;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\Translation\TranslatorInterface;

class PriceProposalMailService
{
    private const CONFIG_PREFIX = 'FibPriceProposal.config.';

    public function __construct(
        private readonly AbstractMailService $mailService,
        private readonly SystemConfigService $configService,
        private readonly TranslatorInterface $translator
    ) {
    }

    public function sendAcceptedMail(PriceProposalEntity $proposal, string $checkoutUrl): void
    {
        $context = Context::createDefaultContext();

        $this->mailService->send([
            'recipients' => [
                $proposal->getEmail() => $proposal->getEmail(),
            ],
            'senderName' => $this->getSenderName(),
            'senderEmail' => $this->getSenderEmail(),
            'contentHtml' => sprintf(
                '<p>%s</p><p><a href="%s">%s</a></p>',
                $this->translator->trans('fibLiveAuction.mail.priceProposal.acceptedBodyIntro'),
                $checkoutUrl,
                $this->translator->trans('fibLiveAuction.mail.priceProposal.acceptedBodyLinkLabel')
            ),
            'contentPlain' => sprintf(
                $this->translator->trans('fibLiveAuction.mail.priceProposal.acceptedBodyPlain'),
                $checkoutUrl
            ),
            'subject' => $this->translator->trans('fibLiveAuction.mail.priceProposal.acceptedSubject'),
        ], $context, []);
    }

    public function sendRejectedMail(PriceProposalEntity $proposal): void
    {
        $message = $proposal->getDecisionMessage() ?: $this->translator->trans('fibLiveAuction.mail.priceProposal.rejectedDefaultMessage');
        $context = Context::createDefaultContext();

        $this->mailService->send([
            'recipients' => [
                $proposal->getEmail() => $proposal->getEmail(),
            ],
            'senderName' => $this->getSenderName(),
            'senderEmail' => $this->getSenderEmail(),
            'contentHtml' => sprintf('<p>%s</p>', $message),
            'contentPlain' => $message,
            'subject' => $this->translator->trans('fibLiveAuction.mail.priceProposal.rejectedSubject'),
        ], $context, []);
    }

    private function getSenderName(): string
    {
        return (string)($this->configService->get(self::CONFIG_PREFIX . 'priceProposalSenderName') ?? 'Live Auction Platform');
    }

    private function getSenderEmail(): string
    {
        return (string)($this->configService->get(self::CONFIG_PREFIX . 'priceProposalSenderEmail') ?? 'no-reply@example.com');
    }
}
