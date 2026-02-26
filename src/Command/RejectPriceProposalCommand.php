<?php declare(strict_types=1);

namespace Fib\PriceProposal\Command;

use Fib\PriceProposal\Core\PriceProposal\PriceProposalDecisionService;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'fib:price-proposal:reject',
    description: 'Lehnt einen Preisvorschlag ab und informiert den Kunden'
)]
class RejectPriceProposalCommand extends Command
{
    public function __construct(
        private readonly PriceProposalDecisionService $decisionService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('proposalId', InputArgument::REQUIRED, 'ID des Preisvorschlags');
        $this->addOption('message', null, InputOption::VALUE_REQUIRED, 'Nachricht an den Kunden');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $proposalIdArgument = $input->getArgument('proposalId');
        if (!is_string($proposalIdArgument) || $proposalIdArgument === '') {
            $output->writeln('<error>Ungueltige proposalId.</error>');

            return self::FAILURE;
        }

        $proposalId = $proposalIdArgument;
        $messageOption = $input->getOption('message');
        $message = is_string($messageOption) && $messageOption !== '' ? $messageOption : null;

        $this->decisionService->reject($proposalId, $message, Context::createDefaultContext());
        $output->writeln(sprintf('<info>Preisvorschlag %s abgelehnt.</info>', $proposalId));

        return self::SUCCESS;
    }
}
