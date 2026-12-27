<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration\Pdo;

use DateTimeImmutable;
use PDO;
use QuantumTecnology\FalconFiscalHub\Integration\Contracts\NoteStore;
use QuantumTecnology\FalconFiscalHub\Integration\LogEntry;
use QuantumTecnology\FalconFiscalHub\Integration\Note;

/**
 * Notas e log em PDO, com as listagens das abas Notas e Requisições.
 */
final class PdoNoteStore extends PdoTable implements NoteStore
{
    public function find(string $reference, bool $isTest): ?Note
    {
        $row = $this->execute(
            "SELECT * FROM {$this->prefix}notes WHERE reference = ? AND is_test = ?",
            [$reference, (int) $isTest],
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->toNote($row) : null;
    }

    public function save(Note $note): void
    {
        $this->upsert('notes', [
            'reference'  => $note->reference,
            'is_test'    => (int) $note->isTest,
            'status'     => $note->status,
            'attempts'   => $note->attempts,
            'invoice_id' => $note->invoiceId,
            'number'     => $note->number,
            'access_key' => $note->accessKey,
            'identified' => (int) $note->identified,
            'last_error' => $note->lastError,
            'emitted_at' => self::toDatabase($note->emittedAt),
            'updated_at' => self::toDatabase(new DateTimeImmutable()),
        ], ['reference', 'is_test']);
    }

    public function closed(array $references, bool $isTest): array
    {
        if ([] === $references) {
            return [];
        }

        $marks = implode(', ', array_fill(0, count($references), '?'));

        /** @var list<string> $closed */
        $closed = $this->execute(
            "SELECT reference FROM {$this->prefix}notes WHERE is_test = ? AND status <> ? AND reference IN ({$marks})",
            [(int) $isTest, Note::STATUS_PENDING, ...array_values($references)],
        )->fetchAll(PDO::FETCH_COLUMN);

        return $closed;
    }

    public function log(LogEntry $entry): void
    {
        $this->execute(
            "INSERT INTO {$this->prefix}logs (operation, reference, successful, status_code, duration_ms, error_code, error_message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $entry->operation,
                $entry->reference,
                (int) $entry->successful,
                $entry->statusCode,
                $entry->durationMs,
                $entry->errorCode,
                $entry->errorMessage,
                self::toDatabase($entry->createdAt),
            ],
        );
    }

    /**
     * Para a aba Notas, das mais novas para as mais antigas.
     *
     * @return list<Note>
     */
    public function notes(int $page = 1, int $perPage = 20, ?string $status = null): array
    {
        $where  = null === $status ? '' : 'WHERE status = ?';
        $values = null === $status ? [] : [$status];

        $rows = $this->execute(
            "SELECT * FROM {$this->prefix}notes {$where} ORDER BY id DESC LIMIT ? OFFSET ?",
            [...$values, $perPage, max(0, $page - 1) * $perPage],
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map(fn (array $row): Note => $this->toNote($row), $rows);
    }

    /**
     * Para a aba Requisições, das mais novas para as mais antigas.
     *
     * @return list<LogEntry>
     */
    public function logs(int $page = 1, int $perPage = 20): array
    {
        $rows = $this->execute(
            "SELECT * FROM {$this->prefix}logs ORDER BY id DESC LIMIT ? OFFSET ?",
            [$perPage, max(0, $page - 1) * $perPage],
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn (array $row): LogEntry => new LogEntry(
            operation: (string) $row['operation'],
            successful: (bool) $row['successful'],
            durationMs: (int) $row['duration_ms'],
            createdAt: self::fromDatabase((string) $row['created_at']) ?? new DateTimeImmutable(),
            reference: self::nullable($row['reference']),
            statusCode: null === $row['status_code'] ? null : (int) $row['status_code'],
            errorCode: self::nullable($row['error_code']),
            errorMessage: self::nullable($row['error_message']),
        ), $rows);
    }

    /** Apaga o log anterior à data. As notas nunca são apagadas. */
    public function pruneLogs(DateTimeImmutable $before): int
    {
        return $this->execute("DELETE FROM {$this->prefix}logs WHERE created_at < ?", [self::toDatabase($before)])->rowCount();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toNote(array $row): Note
    {
        $note             = new Note((string) $row['reference'], (bool) $row['is_test']);
        $note->status     = (string) $row['status'];
        $note->attempts   = (int) $row['attempts'];
        $note->invoiceId  = self::nullable($row['invoice_id']);
        $note->number     = self::nullable($row['number']);
        $note->accessKey  = self::nullable($row['access_key']);
        $note->identified = (bool) $row['identified'];
        $note->lastError  = self::nullable($row['last_error']);
        $note->emittedAt  = self::fromDatabase(self::nullable($row['emitted_at']));

        return $note;
    }

    private static function nullable(mixed $value): ?string
    {
        return null === $value ? null : (string) $value;
    }
}
