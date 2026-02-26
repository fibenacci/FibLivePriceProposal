<?php declare(strict_types=1);

namespace Fib\PriceProposal;

use Fib\PriceProposal\Core\PriceProposal\Event\PriceProposalAcceptedEvent;
use Fib\PriceProposal\Core\PriceProposal\Event\PriceProposalRejectedEvent;
use Fib\PriceProposal\Core\PriceProposal\Event\PriceProposalSubmittedEvent;
use Shopware\Core\Content\Flow\Dispatching\Action\SendMailAction;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Shopware\Core\Framework\Uuid\Uuid;

class FibPriceProposal extends Plugin
{
    private const PRICE_PROPOSAL_TEMPLATE_TYPE = 'fib_price_proposal';
    private const PRICE_PROPOSAL_SUBMITTED_FLOW_NAME = 'Price proposal submitted';
    private const PRICE_PROPOSAL_ACCEPTED_FLOW_NAME = 'Price proposal accepted';
    private const PRICE_PROPOSAL_REJECTED_FLOW_NAME = 'Price proposal rejected';
    private const PRICE_PROPOSAL_SUBMITTED_TEMPLATE_DESCRIPTION = 'Fib Price Proposal (Submitted)';
    private const PRICE_PROPOSAL_ACCEPTED_TEMPLATE_DESCRIPTION = 'Fib Price Proposal (Accepted)';
    private const PRICE_PROPOSAL_REJECTED_TEMPLATE_DESCRIPTION = 'Fib Price Proposal (Rejected)';

    protected function getActionEventClasses(): array
    {
        return [
            PriceProposalSubmittedEvent::class,
            PriceProposalAcceptedEvent::class,
            PriceProposalRejectedEvent::class,
        ];
    }

    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        $this->ensurePriceProposalFlows($installContext->getContext());
    }

    public function update(UpdateContext $updateContext): void
    {
        parent::update($updateContext);
        $this->ensurePriceProposalFlows($updateContext->getContext());
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->ensurePriceProposalFlows($activateContext->getContext());
    }

    private function ensurePriceProposalFlows(Context $context): void
    {
        $context->scope(Context::SYSTEM_SCOPE, function (Context $context): void {
            $flowRepository = $this->getRepository('flow.repository');
            $mailTemplateTypeRepository = $this->getRepository('mail_template_type.repository');
            $mailTemplateRepository = $this->getRepository('mail_template.repository');
            $languageRepository = $this->getRepository('language.repository');

            $mailTemplateTypeId = $this->getOrCreatePriceProposalMailTemplateType(
                $mailTemplateTypeRepository,
                $languageRepository,
                $context
            );

            $submittedTemplateId = $this->getOrCreatePriceProposalMailTemplate(
                $mailTemplateRepository,
                $mailTemplateTypeId,
                self::PRICE_PROPOSAL_SUBMITTED_TEMPLATE_DESCRIPTION,
                $this->buildPriceProposalSubmittedTemplateTranslations($languageRepository, $context),
                $context
            );

            $acceptedTemplateId = $this->getOrCreatePriceProposalMailTemplate(
                $mailTemplateRepository,
                $mailTemplateTypeId,
                self::PRICE_PROPOSAL_ACCEPTED_TEMPLATE_DESCRIPTION,
                $this->buildPriceProposalAcceptedTemplateTranslations($languageRepository, $context),
                $context
            );

            $rejectedTemplateId = $this->getOrCreatePriceProposalMailTemplate(
                $mailTemplateRepository,
                $mailTemplateTypeId,
                self::PRICE_PROPOSAL_REJECTED_TEMPLATE_DESCRIPTION,
                $this->buildPriceProposalRejectedTemplateTranslations($languageRepository, $context),
                $context
            );

            $this->ensurePriceProposalFlow(
                $flowRepository,
                self::PRICE_PROPOSAL_SUBMITTED_FLOW_NAME,
                PriceProposalSubmittedEvent::EVENT_NAME,
                $submittedTemplateId,
                $context
            );

            $this->ensurePriceProposalFlow(
                $flowRepository,
                self::PRICE_PROPOSAL_ACCEPTED_FLOW_NAME,
                PriceProposalAcceptedEvent::EVENT_NAME,
                $acceptedTemplateId,
                $context
            );

            $this->ensurePriceProposalFlow(
                $flowRepository,
                self::PRICE_PROPOSAL_REJECTED_FLOW_NAME,
                PriceProposalRejectedEvent::EVENT_NAME,
                $rejectedTemplateId,
                $context
            );
        });
    }

    private function flowExistsByNameAndEvent(
        EntityRepository $flowRepository,
        string $flowName,
        string $eventName,
        Context $context
    ): bool {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('eventName', $eventName))
            ->addFilter(new EqualsFilter('name', $flowName))
            ->setLimit(1);

        return $flowRepository->searchIds($criteria, $context)->firstId() !== null;
    }

    private function ensurePriceProposalFlow(
        EntityRepository $flowRepository,
        string $flowName,
        string $eventName,
        string $mailTemplateId,
        Context $context
    ): void {
        if ($this->flowExistsByNameAndEvent($flowRepository, $flowName, $eventName, $context)) {
            return;
        }

        $flowRepository->create([[
            'id' => Uuid::randomHex(),
            'name' => $flowName,
            'eventName' => $eventName,
            'active' => true,
            'sequences' => [[
                'id' => Uuid::randomHex(),
                'actionName' => SendMailAction::ACTION_NAME,
                'position' => 1,
                'config' => [
                    'recipient' => ['type' => 'default', 'data' => []],
                    'mailTemplateId' => $mailTemplateId,
                    'documentTypeIds' => [],
                ],
            ]],
        ]], $context);
    }

    private function findMailTemplateId(
        EntityRepository $mailTemplateRepository,
        string $mailTemplateTypeId,
        string $description,
        Context $context
    ): ?string {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('mailTemplateTypeId', $mailTemplateTypeId))
            ->addFilter(new EqualsFilter('translations.description', $description))
            ->setLimit(1);

        return $mailTemplateRepository->searchIds($criteria, $context)->firstId();
    }

    /**
     * @param array<string, array<string, string>> $translations
     */
    private function createMailTemplate(
        EntityRepository $mailTemplateRepository,
        string $mailTemplateTypeId,
        bool $systemDefault,
        string $description,
        array $translations,
        Context $context
    ): string {
        $id = Uuid::randomHex();

        foreach ($translations as $languageId => $data) {
            $translations[$languageId] = [
                ...$data,
                'description' => $description,
            ];
        }

        $mailTemplateRepository->create([[
            'id' => $id,
            'mailTemplateTypeId' => $mailTemplateTypeId,
            'systemDefault' => $systemDefault,
            'translations' => $translations,
        ]], $context);

        return $id;
    }

    private function getOrCreatePriceProposalMailTemplateType(
        EntityRepository $mailTemplateTypeRepository,
        EntityRepository $languageRepository,
        Context $context
    ): string {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('technicalName', self::PRICE_PROPOSAL_TEMPLATE_TYPE))
            ->setLimit(1);

        $existingId = $mailTemplateTypeRepository->searchIds($criteria, $context)->firstId();
        if ($existingId) {
            return $existingId;
        }

        $id = Uuid::randomHex();
        $mailTemplateTypeRepository->create([[
            'id' => $id,
            'technicalName' => self::PRICE_PROPOSAL_TEMPLATE_TYPE,
            'availableEntities' => [
                'product' => 'product',
                'salesChannel' => 'sales_channel',
            ],
            'translations' => $this->buildPriceProposalTemplateTypeTranslations($languageRepository, $context),
        ]], $context);

        return $id;
    }

    /**
     * @param array<string, array<string, string>> $translations
     */
    private function getOrCreatePriceProposalMailTemplate(
        EntityRepository $mailTemplateRepository,
        string $mailTemplateTypeId,
        string $description,
        array $translations,
        Context $context
    ): string {
        $templateId = $this->findMailTemplateId(
            $mailTemplateRepository,
            $mailTemplateTypeId,
            $description,
            $context
        );

        if ($templateId) {
            return $templateId;
        }

        return $this->createMailTemplate(
            $mailTemplateRepository,
            $mailTemplateTypeId,
            false,
            $description,
            $translations,
            $context
        );
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function buildPriceProposalTemplateTypeTranslations(EntityRepository $languageRepository, Context $context): array
    {
        $translations = [];
        $deId = $this->getLanguageId($languageRepository, $context, 'de-DE');
        $enId = $this->getLanguageId($languageRepository, $context, 'en-GB');

        if ($deId) {
            $translations[$deId] = ['name' => 'Preisvorschlag'];
        }

        if ($enId) {
            $translations[$enId] = ['name' => 'Price proposal'];
        }

        if ($translations === []) {
            $translations[Defaults::LANGUAGE_SYSTEM] = ['name' => 'Price proposal'];
        }

        return $translations;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function buildPriceProposalSubmittedTemplateTranslations(EntityRepository $languageRepository, Context $context): array
    {
        $translations = [];
        $deId = $this->getLanguageId($languageRepository, $context, 'de-DE');
        $enId = $this->getLanguageId($languageRepository, $context, 'en-GB');

        if ($deId) {
            $translations[$deId] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Preisvorschlag eingegangen',
                'contentHtml' => $this->getPriceProposalSubmittedTemplateHtmlDe(),
                'contentPlain' => $this->getPriceProposalSubmittedTemplatePlainDe(),
            ];
        }

        if ($enId) {
            $translations[$enId] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Price proposal received',
                'contentHtml' => $this->getPriceProposalSubmittedTemplateHtmlEn(),
                'contentPlain' => $this->getPriceProposalSubmittedTemplatePlainEn(),
            ];
        }

        if ($translations === []) {
            $translations[Defaults::LANGUAGE_SYSTEM] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Price proposal received',
                'contentHtml' => $this->getPriceProposalSubmittedTemplateHtmlEn(),
                'contentPlain' => $this->getPriceProposalSubmittedTemplatePlainEn(),
            ];
        }

        return $translations;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function buildPriceProposalAcceptedTemplateTranslations(EntityRepository $languageRepository, Context $context): array
    {
        $translations = [];
        $deId = $this->getLanguageId($languageRepository, $context, 'de-DE');
        $enId = $this->getLanguageId($languageRepository, $context, 'en-GB');

        if ($deId) {
            $translations[$deId] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Preisvorschlag akzeptiert',
                'contentHtml' => $this->getPriceProposalAcceptedTemplateHtmlDe(),
                'contentPlain' => $this->getPriceProposalAcceptedTemplatePlainDe(),
            ];
        }

        if ($enId) {
            $translations[$enId] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Price proposal accepted',
                'contentHtml' => $this->getPriceProposalAcceptedTemplateHtmlEn(),
                'contentPlain' => $this->getPriceProposalAcceptedTemplatePlainEn(),
            ];
        }

        if ($translations === []) {
            $translations[Defaults::LANGUAGE_SYSTEM] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Price proposal accepted',
                'contentHtml' => $this->getPriceProposalAcceptedTemplateHtmlEn(),
                'contentPlain' => $this->getPriceProposalAcceptedTemplatePlainEn(),
            ];
        }

        return $translations;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function buildPriceProposalRejectedTemplateTranslations(EntityRepository $languageRepository, Context $context): array
    {
        $translations = [];
        $deId = $this->getLanguageId($languageRepository, $context, 'de-DE');
        $enId = $this->getLanguageId($languageRepository, $context, 'en-GB');

        if ($deId) {
            $translations[$deId] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Preisvorschlag abgelehnt',
                'contentHtml' => $this->getPriceProposalRejectedTemplateHtmlDe(),
                'contentPlain' => $this->getPriceProposalRejectedTemplatePlainDe(),
            ];
        }

        if ($enId) {
            $translations[$enId] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Price proposal rejected',
                'contentHtml' => $this->getPriceProposalRejectedTemplateHtmlEn(),
                'contentPlain' => $this->getPriceProposalRejectedTemplatePlainEn(),
            ];
        }

        if ($translations === []) {
            $translations[Defaults::LANGUAGE_SYSTEM] = [
                'senderName' => '{{ salesChannel.name }}',
                'subject' => 'Price proposal rejected',
                'contentHtml' => $this->getPriceProposalRejectedTemplateHtmlEn(),
                'contentPlain' => $this->getPriceProposalRejectedTemplatePlainEn(),
            ];
        }

        return $translations;
    }

    private function getLanguageId(EntityRepository $languageRepository, Context $context, string $localeCode): ?string
    {
        $criteria = (new Criteria())
            ->addAssociation('locale')
            ->addFilter(new EqualsFilter('locale.code', $localeCode))
            ->setLimit(1);

        return $languageRepository->searchIds($criteria, $context)->firstId();
    }

    private function getPriceProposalSubmittedTemplateHtmlDe(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/submitted-de-html.twig');
    }

    private function getPriceProposalSubmittedTemplatePlainDe(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/submitted-de-plain.twig');
    }

    private function getPriceProposalSubmittedTemplateHtmlEn(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/submitted-en-html.twig');
    }

    private function getPriceProposalSubmittedTemplatePlainEn(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/submitted-en-plain.twig');
    }

    private function getPriceProposalAcceptedTemplateHtmlDe(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/accepted-de-html.twig');
    }

    private function getPriceProposalAcceptedTemplatePlainDe(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/accepted-de-plain.twig');
    }

    private function getPriceProposalAcceptedTemplateHtmlEn(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/accepted-en-html.twig');
    }

    private function getPriceProposalAcceptedTemplatePlainEn(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/accepted-en-plain.twig');
    }

    private function getPriceProposalRejectedTemplateHtmlDe(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/rejected-de-html.twig');
    }

    private function getPriceProposalRejectedTemplatePlainDe(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/rejected-de-plain.twig');
    }

    private function getPriceProposalRejectedTemplateHtmlEn(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/rejected-en-html.twig');
    }

    private function getPriceProposalRejectedTemplatePlainEn(): string
    {
        return $this->loadTemplate('/Resources/mails/price-proposal/rejected-en-plain.twig');
    }

    private function loadTemplate(string $relativePath): string
    {
        $path = $this->getPath() . $relativePath;
        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException(sprintf('Missing mail template file: %s', $path));
        }

        return $content;
    }

    private function getRepository(string $serviceId): EntityRepository
    {
        $repository = $this->container->get($serviceId);
        if (!$repository instanceof EntityRepository) {
            throw new \RuntimeException(sprintf('Expected EntityRepository for "%s".', $serviceId));
        }

        return $repository;
    }
}
