<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

use QuantumTecnology\FalconFiscalHub\Integration\Contracts\PaymentSource;
use Throwable;

/**
 * Confere a instalação inteira e prova que a mesma referência não emite duas
 * notas. Só emite com chave de TESTE: com a de produção, para antes disso.
 */
final class Doctor
{
    /** @var list<array{check: string, ok: bool, detail: string}> */
    private array $checks = [];

    public function __construct(
        private Integration $integration,
        private PaymentSource $payments,
    ) {
    }

    /**
     * Cada item diz o que foi conferido. Nada do resultado traz a chave nem os
     * dados do cliente: pode ir para a conversa com a IA.
     *
     * @return array{ok: bool, version: string, checks: list<array{check: string, ok: bool, detail: string}>}
     */
    public function run(): array
    {
        $this->checks = [];

        $ok = $this->checkKey()
            && $this->checkNature()
            && $this->checkPayments()
            && $this->checkEmission();

        return ['ok' => $ok, 'version' => Integration::VERSION, 'checks' => $this->checks];
    }

    private function checkKey(): bool
    {
        $settings = $this->integration->settings;

        return $this->add('chave', $settings->hasTestKey(), match (true) {
            '' === $settings->apiKey() => 'Nenhuma chave salva. Cole a chave de teste na tela de configuração.',
            !$settings->hasTestKey()   => 'A chave salva é de produção. O diagnóstico só emite com chave de teste (ffx_test_).',
            default                    => 'Chave de teste salva.',
        });
    }

    private function checkNature(): bool
    {
        $natures = $this->integration->natures();

        if (null === $natures) {
            return $this->add('conexao', false, (string) $this->integration->lastError());
        }

        $this->add('conexao', true, 'A API respondeu e a chave foi aceita.');

        $chosen = $this->integration->settings->natureOperationId();

        foreach ($natures as $nature) {
            if ($nature['id'] !== $chosen) {
                continue;
            }

            $production = 'production' === $nature['environment'];

            return $this->add('natureza', !$production, $production
                ? 'A natureza escolhida usa série de produção. Escolha uma de homologação para testar.'
                : 'Natureza escolhida e habilitada para NFS-e.');
        }

        return $this->add('natureza', false, '' === $chosen
            ? 'Nenhuma natureza de operação escolhida.'
            : 'A natureza escolhida não existe mais ou não está habilitada para NFS-e.');
    }

    private function checkPayments(): bool
    {
        try {
            $payment = null;

            foreach ($this->payments->latest(1) as $payment) {
                break;
            }

            if (null === $payment) {
                return $this->add('pagamentos', true, 'Nenhum pagamento no sistema ainda: a leitura funciona, mas os dados não foram conferidos.');
            }

            $problem = match (true) {
                '' === $payment->reference           => 'O pagamento veio sem referência.',
                strlen($payment->reference) > 90     => 'A referência passa de 90 caracteres.',
                $payment->amount <= 0                => 'O pagamento veio com valor zero ou negativo.',
                default                              => null,
            };

            $found = $this->payments->find($payment->reference);

            if (null === $problem && (null === $found || $found->reference !== $payment->reference)) {
                $problem = 'find() não achou o pagamento que latest() devolveu.';
            }

            return $this->add('pagamentos', null === $problem, $problem ?? (null === $payment->taker
                ? 'Pagamento lido, sem CPF/CNPJ do cliente: a nota sairia sem tomador identificado.'
                : 'Pagamento lido, com os dados do cliente.'));
        } catch (Throwable $e) {
            return $this->add('pagamentos', false, 'O adaptador de pagamentos falhou: ' . $e->getMessage());
        }
    }

    private function checkEmission(): bool
    {
        $payload = [
            'nature_operation_id' => $this->integration->settings->natureOperationId(),
            'external_reference'  => 'diagnostico-' . bin2hex(random_bytes(6)),
            'service'             => ['valor_servicos' => 1.0, 'info_complementar' => 'NOTA DE TESTE. Diagnostico da integracao.'],
        ];

        try {
            $nfse   = $this->integration->client()->nfse();
            $first  = $nfse->emit($payload, 'homologation')->data;
            $status = $first['status']['value'] ?? null;

            if ('authorized' !== $status) {
                return $this->add('emissao', false, 'A nota ficou como "' . (is_scalar($status) ? $status : 'desconhecido') . '". Rode de novo em alguns minutos.');
            }

            $this->add('emissao', true, 'Nota de homologação autorizada, número ' . ($first['number'] ?? 'não informado') . '.');

            $second = $nfse->emit($payload, 'homologation')->data;
            $same   = ($first['id'] ?? null) === ($second['id'] ?? false);

            return $this->add('sem_duplicar', $same, $same
                ? 'Repetir a referência devolveu a mesma nota.'
                : 'Repetir a referência gerou OUTRA nota. Não ative a produção.');
        } catch (Throwable $e) {
            return $this->add('emissao', false, '' === $e->getMessage() ? 'Falha sem mensagem.' : $e->getMessage());
        }
    }

    private function add(string $check, bool $ok, string $detail): bool
    {
        $this->checks[] = compact('check', 'ok', 'detail');

        return $ok;
    }
}
