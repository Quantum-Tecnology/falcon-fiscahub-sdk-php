<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Tests\Support;

use DateTimeImmutable;
use PDO;
use QuantumTecnology\FalconFiscalHub\Integration\Integration;
use QuantumTecnology\FalconFiscalHub\Integration\Payment;
use QuantumTecnology\FalconFiscalHub\Integration\Pdo\PdoNoteStore;
use QuantumTecnology\FalconFiscalHub\Integration\Pdo\PdoSettingsStore;
use QuantumTecnology\FalconFiscalHub\Integration\Taker;

/**
 * A integração montada com o banco de verdade e a API falsa.
 *
 * Banco: SQLite em memória, ou o de `FISCALHUB_TEST_DSN` (as tabelas são
 * apagadas a cada teste: use um banco descartável).
 */
final class IntegrationKit
{
    public const LIVE_KEY = 'ffx_abcdefgh_12345678901234567890';
    public const TEST_KEY = 'ffx_test_abcdefgh_12345678901234567890';
    public const SECRET   = '0123456789abcdef0123456789abcdef';

    public PDO $pdo;

    public PdoSettingsStore $settings;

    public PdoNoteStore $notes;

    public FakeFiscalHub $api;

    public ArrayPayments $payments;

    public Integration $integration;

    /** @param array<string, string> $settings */
    public function __construct(array $settings = [])
    {
        $this->pdo      = self::database();
        $this->settings = new PdoSettingsStore($this->pdo, self::SECRET);
        $this->notes    = new PdoNoteStore($this->pdo);
        $this->api      = new FakeFiscalHub();
        $this->payments = new ArrayPayments([
            self::payment('old', '2026-11-30'),
            self::payment('p1', '2026-12-02', new Taker('123.456.789-01', 'Ana — Silva', 'ana@example.com', ['cep' => '13465-000'])),
            self::payment('p2', '2026-12-05'),
            self::payment('recent', '2026-12-19'),
        ]);

        foreach ($settings + [
            'api_key'             => self::LIVE_KEY,
            'nature_operation_id' => 'nat-1',
            'start_at'            => '2026-12-01',
            'enabled'             => '1',
        ] as $key => $value) {
            $this->settings->set($key, $value);
        }

        $this->integration = new Integration(
            'https://fiscal.example.com',
            $this->settings,
            $this->notes,
            $this->payments,
            'php',
            $this->api,
            static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-20 12:00:00'),
        );
    }

    public static function testing(): self
    {
        $kit                   = new self(['api_key' => self::TEST_KEY, 'test_mode' => '1', 'enabled' => '0']);
        $kit->api->environment = 'homologation';

        return $kit;
    }

    public static function payment(string $reference, string $paidAt, ?Taker $taker = null, float $amount = 49.9): Payment
    {
        return new Payment($reference, $amount, new DateTimeImmutable($paidAt . ' 10:00:00'), 'Plano mensal', $taker);
    }

    private static function database(): PDO
    {
        $pdo = new PDO(
            getenv('FISCALHUB_TEST_DSN') ?: 'sqlite::memory:',
            getenv('FISCALHUB_TEST_USER') ?: null,
            getenv('FISCALHUB_TEST_PASSWORD') ?: null,
        );

        foreach (['settings', 'notes', 'logs'] as $table) {
            $pdo->exec("DROP TABLE IF EXISTS fiscalhub_{$table}");
        }

        $sql = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/sql/' . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . '.sql');

        foreach (array_filter(array_map('trim', explode(';', (string) preg_replace('/--.*$/m', '', $sql)))) as $statement) {
            $pdo->exec($statement);
        }

        return $pdo;
    }
}
