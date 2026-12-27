<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

use DateTimeImmutable;

/**
 * A nota de um pagamento: pending → emitted, ou failed depois de MAX_ATTEMPTS.
 */
final class Note
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_EMITTED = 'emitted';
    public const STATUS_FAILED  = 'failed';

    /**
     * Rodadas antes de parar e pedir gente. Com uma rodada por dia, cobre uma
     * instabilidade do fisco sem insistir num erro de cadastro.
     */
    public const MAX_ATTEMPTS = 5;

    public string $status = self::STATUS_PENDING;

    public int $attempts = 0;

    /** O id da nota no Fiscal Hub (para PDF, XML e cancelamento). */
    public ?string $invoiceId = null;

    public ?string $number = null;

    public ?string $accessKey = null;

    /** Saiu com o CPF/CNPJ do cliente? */
    public bool $identified = false;

    public ?string $lastError = null;

    public ?DateTimeImmutable $emittedAt = null;

    public function __construct(
        public readonly string $reference,
        public readonly bool $isTest = false,
    ) {
    }

    /** Emitida ou desistida: a rodada não mexe mais nela. */
    public function isClosed(): bool
    {
        return self::STATUS_PENDING !== $this->status;
    }
}
