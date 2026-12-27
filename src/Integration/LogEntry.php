<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

use DateTimeImmutable;

/**
 * Uma chamada ao Fiscal Hub, para a aba de requisições. Nunca leva a chave.
 */
final class LogEntry
{
    public function __construct(
        public readonly string $operation,
        public readonly bool $successful,
        public readonly int $durationMs,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?string $reference = null,
        public readonly ?int $statusCode = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
    ) {
    }
}
