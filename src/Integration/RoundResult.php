<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

/**
 * O que uma rodada fez.
 */
final class RoundResult
{
    public int $emitted = 0;

    public int $pending = 0;

    public int $failed = 0;

    /** Por que a rodada parou no meio (cota, chave recusada, ambiente). */
    public ?string $error = null;

    /**
     * @param string|null $skipped Por que a rodada não tentou nada: `disabled`,
     *                             `not_configured` ou `no_start_date`.
     */
    public function __construct(
        public readonly bool $isTest,
        public readonly ?string $skipped = null,
    ) {
    }

    public function count(Note $note): void
    {
        match ($note->status) {
            Note::STATUS_EMITTED => ++$this->emitted,
            Note::STATUS_FAILED  => ++$this->failed,
            default              => ++$this->pending,
        };
    }

    /** @return array{emitted: int, pending: int, failed: int, test: bool, skipped: string|null, error: string|null} */
    public function toArray(): array
    {
        return [
            'emitted' => $this->emitted,
            'pending' => $this->pending,
            'failed'  => $this->failed,
            'test'    => $this->isTest,
            'skipped' => $this->skipped,
            'error'   => $this->error,
        ];
    }
}
