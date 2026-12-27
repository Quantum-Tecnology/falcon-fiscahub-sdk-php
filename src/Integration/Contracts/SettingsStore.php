<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration\Contracts;

/**
 * Onde a configuração fica guardada. As chaves são as de `SettingsSchema`.
 *
 * ⚠️ `api_key` precisa ser guardada CIFRADA e nunca voltar inteira para a tela.
 */
interface SettingsStore
{
    public function get(string $key): ?string;

    /** `null` apaga o valor. */
    public function set(string $key, ?string $value): void;
}
