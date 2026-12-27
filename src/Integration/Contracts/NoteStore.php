<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration\Contracts;

use QuantumTecnology\FalconFiscalHub\Integration\LogEntry;
use QuantumTecnology\FalconFiscalHub\Integration\Note;

/**
 * O estado da nota de cada pagamento, e o log das chamadas.
 *
 * A nota é única por (reference, isTest): ponha um índice único no banco.
 */
interface NoteStore
{
    public function find(string $reference, bool $isTest): ?Note;

    /** Cria ou atualiza, pela dupla (reference, isTest). */
    public function save(Note $note): void;

    /**
     * Destas referências, quais NÃO devem ser tentadas de novo: as emitidas e
     * as que falharam em definitivo.
     *
     * @param list<string> $references
     *
     * @return list<string>
     */
    public function closed(array $references, bool $isTest): array;

    public function log(LogEntry $entry): void;
}
