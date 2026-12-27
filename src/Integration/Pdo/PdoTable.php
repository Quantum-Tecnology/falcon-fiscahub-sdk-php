<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration\Pdo;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * O que os dois armazenamentos em PDO têm em comum.
 *
 * @internal
 */
abstract class PdoTable
{
    protected string $driver;

    /**
     * @param string $prefix O mesmo prefixo usado ao criar as tabelas de
     *                       `resources/sql`.
     */
    public function __construct(
        protected PDO $pdo,
        protected string $prefix = 'fiscalhub_',
    ) {
        // Vai direto no SQL: nome de tabela não aceita parâmetro.
        if (1 !== preg_match('/^[A-Za-z0-9_]*$/', $prefix)) {
            throw new InvalidArgumentException('O prefixo só aceita letras, números e _.');
        }

        $this->driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /**
     * Insere, ou atualiza se a chave única já existir, num comando só: consultar
     * antes de gravar perderia a corrida entre duas rodadas.
     *
     * @param array<string, string|int|null> $values
     * @param list<string> $unique
     */
    protected function upsert(string $table, array $values, array $unique): void
    {
        $columns = array_keys($values);
        $updates = array_diff($columns, $unique);
        $mysql   = 'mysql' === $this->driver;

        $set = implode(', ', array_map(
            static fn (string $column): string => $column . ' = ' . ($mysql ? "VALUES({$column})" : "excluded.{$column}"),
            $updates,
        ));

        $this->execute(
            sprintf(
                'INSERT INTO %s (%s) VALUES (%s) %s %s',
                $this->prefix . $table,
                implode(', ', $columns),
                implode(', ', array_fill(0, count($columns), '?')),
                $mysql ? 'ON DUPLICATE KEY UPDATE' : 'ON CONFLICT (' . implode(', ', $unique) . ') DO UPDATE SET',
                $set,
            ),
            array_values($values),
        );
    }

    /**
     * @param list<string|int|null> $values
     */
    protected function execute(string $sql, array $values = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);

        // Projeto antigo pode usar PDO no modo silencioso, que devolve false.
        if (false === $statement) {
            throw new RuntimeException('Falha ao preparar o SQL da integração do Fiscal Hub.');
        }

        foreach ($values as $index => $value) {
            $statement->bindValue($index + 1, $value, match (true) {
                null === $value => PDO::PARAM_NULL,
                is_int($value)  => PDO::PARAM_INT,
                default         => PDO::PARAM_STR,
            });
        }

        if (!$statement->execute()) {
            throw new RuntimeException('Falha no banco da integração do Fiscal Hub: ' . ($statement->errorInfo()[2] ?? 'erro desconhecido'));
        }

        return $statement;
    }

    /** As datas são gravadas em UTC, como texto, iguais nos três bancos. */
    protected static function toDatabase(?DateTimeImmutable $date): ?string
    {
        return null === $date ? null : $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    protected static function fromDatabase(?string $date): ?DateTimeImmutable
    {
        return null === $date || '' === $date ? null : new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}
