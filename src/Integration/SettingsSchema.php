<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

use DateTimeImmutable;

/**
 * Os campos da tela de configuração, na ordem em que aparecem.
 *
 * Monte a tela a partir de `fields()`, em vez de fixar os campos no HTML: campo
 * novo numa versão futura aparece sozinho. Valide com `validate()` no servidor.
 */
final class SettingsSchema
{
    public const API_KEY             = 'api_key';
    public const NATURE_OPERATION_ID = 'nature_operation_id';
    public const START_AT            = 'start_at';
    public const EMIT_AFTER_DAYS     = 'emit_after_days';
    public const TEST_MODE           = 'test_mode';
    public const ENABLED             = 'enabled';

    /** Interno: a versão mais nova da integração, avisada pela API. */
    public const LATEST_VERSION = 'latest_version';

    public const DEFAULT_EMIT_AFTER_DAYS = 3;
    public const MAX_EMIT_AFTER_DAYS     = 30;

    /**
     * @return list<array{key: string, label: string, type: string, help: string, default: string|null}>
     */
    public static function fields(): array
    {
        return [
            [
                'key'     => self::API_KEY,
                'label'   => 'Chave de API',
                'type'    => 'secret',
                'help'    => 'Criada no painel do Fiscal Hub, em Chaves de API. A de teste começa com ffx_test_ e só emite em homologação.',
                'default' => null,
            ],
            [
                'key'     => self::NATURE_OPERATION_ID,
                'label'   => 'Natureza de operação',
                'type'    => 'select',
                'help'    => 'O perfil de emissão: empresa, série e códigos de serviço. Só aparecem as habilitadas para NFS-e.',
                'default' => null,
            ],
            [
                'key'     => self::START_AT,
                'label'   => 'Data de início',
                'type'    => 'date',
                'help'    => 'Só pagamentos feitos a partir desta data ganham nota.',
                'default' => null,
            ],
            [
                'key'     => self::EMIT_AFTER_DAYS,
                'label'   => 'Dias após o pagamento',
                'type'    => 'number',
                'help'    => 'Espera antes de emitir, porque um estorno obrigaria a cancelar a nota. Zero emite na rodada seguinte ao pagamento.',
                'default' => (string) self::DEFAULT_EMIT_AFTER_DAYS,
            ],
            [
                'key'     => self::TEST_MODE,
                'label'   => 'Modo de teste',
                'type'    => 'toggle',
                'help'    => 'Cada rodada emite uma nota de homologação, do pagamento mais recente e sem os dados do cliente. Exige chave de teste.',
                'default' => '0',
            ],
            [
                'key'     => self::ENABLED,
                'label'   => 'Integração ativa',
                'type'    => 'toggle',
                'help'    => 'Liga a emissão de notas de verdade. Desligar pausa sem apagar a configuração.',
                'default' => '0',
            ],
        ];
    }

    /**
     * O motivo da recusa, ou null se o valor pode ser salvo. Valor vazio apaga
     * o campo e sempre pode.
     */
    public static function validate(string $key, ?string $value, Settings $current): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return match ($key) {
            self::API_KEY => 1 === preg_match('/^ffx_[A-Za-z0-9_]{20,}$/', $value)
                ? null
                : 'A chave do Fiscal Hub começa com ffx_. Confira se copiou inteira.',
            self::NATURE_OPERATION_ID => strlen($value) <= 64 ? null : 'Natureza de operação inválida.',
            self::START_AT            => self::isDate($value) ? null : 'Use uma data válida (AAAA-MM-DD).',
            self::EMIT_AFTER_DAYS     => ctype_digit($value) && (int) $value <= self::MAX_EMIT_AFTER_DAYS
                ? null
                : 'Informe de 0 a ' . self::MAX_EMIT_AFTER_DAYS . ' dias.',
            self::TEST_MODE => self::validateTestMode($value, $current),
            self::ENABLED   => self::validateEnabled($value, $current),
            default         => 'Campo desconhecido.',
        };
    }

    private static function validateTestMode(string $value, Settings $current): ?string
    {
        if (!in_array($value, ['0', '1'], true)) {
            return 'Valor inválido.';
        }

        return '1' === $value && '' !== $current->apiKey() && !$current->hasTestKey()
            ? 'O modo de teste usa uma chave de teste (ffx_test_). A chave atual é de produção.'
            : null;
    }

    private static function validateEnabled(string $value, Settings $current): ?string
    {
        if (!in_array($value, ['0', '1'], true)) {
            return 'Valor inválido.';
        }

        if ('0' === $value) {
            return null;
        }

        return match (true) {
            '' === $current->apiKey()            => 'Salve a chave de API antes de ativar.',
            $current->hasTestKey()               => 'A chave atual é de teste. Para emitir de verdade, use uma chave de produção.',
            '' === $current->natureOperationId() => 'Escolha a natureza de operação antes de ativar.',
            null === $current->startAt()         => 'Defina a data de início antes de ativar.',
            default                              => null,
        };
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $date && $date->format('Y-m-d') === $value;
    }
}
