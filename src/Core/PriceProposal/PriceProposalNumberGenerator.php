<?php declare(strict_types=1);

namespace Fib\PriceProposal\Core\PriceProposal;

use Doctrine\DBAL\Connection;

class PriceProposalNumberGenerator
{
    private const TECHNICAL_NAME = 'fib_price_proposal';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function generateNext(): string
    {
        $nextCounter = (int) $this->connection->transactional(function (): int {
            $row = $this->connection->fetchAssociative(
                <<<SQL
                    SELECT `counter`
                    FROM `fib_price_proposal_number_sequence`
                    WHERE `technical_name` = :technicalName
                    FOR UPDATE
                SQL,
                ['technicalName' => self::TECHNICAL_NAME]
            );

            if ($row === false) {
                $this->connection->executeStatement(
                    <<<SQL
                        INSERT INTO `fib_price_proposal_number_sequence` (`technical_name`, `counter`, `created_at`)
                        VALUES (:technicalName, 0, NOW(3))
                        ON DUPLICATE KEY UPDATE `technical_name` = `technical_name`
                    SQL,
                    ['technicalName' => self::TECHNICAL_NAME]
                );

                $row = ['counter' => 0];
            }

            $nextCounter = ((int) ($row['counter'] ?? 0)) + 1;

            $this->connection->executeStatement(
                <<<SQL
                    UPDATE `fib_price_proposal_number_sequence`
                    SET `counter` = :counter, `updated_at` = NOW(3)
                    WHERE `technical_name` = :technicalName
                SQL,
                [
                    'counter' => $nextCounter,
                    'technicalName' => self::TECHNICAL_NAME,
                ]
            );

            return $nextCounter;
        });

        return sprintf('PP-%s-%06d', (new \DateTimeImmutable())->format('Y'), $nextCounter);
    }
}
