<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

use DateTimeImmutable;
use DateTimeZone;
use QuantumTecnology\FalconFiscalHub\Integration\Contracts\SettingsStore;

/**
 * A configuração lida do armazenamento, com tipo e com os padrões seguros:
 * valor ausente ou inválido nunca faz emitir mais do que o esperado.
 */
final class Settings
{
    public function __construct(
        private SettingsStore $store,
        private DateTimeZone $timezone = new DateTimeZone('America/Sao_Paulo'),
    ) {
    }

    public function apiKey(): string
    {
        return trim((string) $this->store->get(SettingsSchema::API_KEY));
    }

    /** O começo da chave, para a tela mostrar qual está salva. */
    public function maskedApiKey(): ?string
    {
        $key = $this->apiKey();

        return '' === $key ? null : substr($key, 0, $this->hasTestKey() ? 17 : 12) . '…';
    }

    public function hasTestKey(): bool
    {
        return str_starts_with($this->apiKey(), 'ffx_test_');
    }

    public function natureOperationId(): string
    {
        return trim((string) $this->store->get(SettingsSchema::NATURE_OPERATION_ID));
    }

    public function isConfigured(): bool
    {
        return '' !== $this->apiKey() && '' !== $this->natureOperationId();
    }

    /**
     * Data inválida vale como ausente: não emitir nada é mais seguro do que
     * emitir o histórico inteiro.
     */
    public function startAt(): ?DateTimeImmutable
    {
        $value = trim((string) $this->store->get(SettingsSchema::START_AT));
        $date  = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->timezone);

        return false === $date || $date->format('Y-m-d') !== $value ? null : $date;
    }

    public function emitAfterDays(): int
    {
        $value = trim((string) $this->store->get(SettingsSchema::EMIT_AFTER_DAYS));

        return ctype_digit($value) && (int) $value <= SettingsSchema::MAX_EMIT_AFTER_DAYS
            ? (int) $value
            : SettingsSchema::DEFAULT_EMIT_AFTER_DAYS;
    }

    public function testMode(): bool
    {
        return '1' === $this->store->get(SettingsSchema::TEST_MODE);
    }

    public function enabled(): bool
    {
        return '1' === $this->store->get(SettingsSchema::ENABLED);
    }

    public function latestVersion(): ?string
    {
        $value = trim((string) $this->store->get(SettingsSchema::LATEST_VERSION));

        return '' === $value ? null : $value;
    }
}
