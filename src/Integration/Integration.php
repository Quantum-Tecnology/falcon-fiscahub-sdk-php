<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use QuantumTecnology\FalconFiscalHub\Exceptions\AuthException;
use QuantumTecnology\FalconFiscalHub\Exceptions\EnvironmentMismatchException;
use QuantumTecnology\FalconFiscalHub\Exceptions\FalconException;
use QuantumTecnology\FalconFiscalHub\Exceptions\FiscalRejectionException;
use QuantumTecnology\FalconFiscalHub\Exceptions\ForbiddenException;
use QuantumTecnology\FalconFiscalHub\Exceptions\QuotaExceededException;
use QuantumTecnology\FalconFiscalHub\Exceptions\RateLimitException;
use QuantumTecnology\FalconFiscalHub\FiscalHubClient;
use QuantumTecnology\FalconFiscalHub\FiscalHubConfig;
use QuantumTecnology\FalconFiscalHub\Http\CurlHttpClient;
use QuantumTecnology\FalconFiscalHub\Http\HttpClientInterface;
use QuantumTecnology\FalconFiscalHub\Integration\Contracts\NoteStore;
use QuantumTecnology\FalconFiscalHub\Integration\Contracts\PaymentSource;
use QuantumTecnology\FalconFiscalHub\Integration\Contracts\SettingsStore;
use Throwable;

/**
 * A emissão automática de NFS-e dos pagamentos do seu sistema.
 *
 * Não depende de framework: você entrega de onde vêm os pagamentos e onde
 * guardar a configuração e as notas, e chama `run()` uma vez por dia.
 *
 * ```php
 * $integration = new Integration('https://...', $settings, $notes, $payments, 'laravel');
 * $integration->run();
 * ```
 *
 * Nenhum método público lança por falha do Fiscal Hub: a nota que não saiu não
 * pode derrubar o pagamento. O motivo fica na nota, no log e em `lastError()`.
 */
final class Integration
{
    /** A versão da integração, comparada com a que a API anuncia. */
    public const VERSION = '1.0.0';

    /** Quantas referências conferir por vez contra as notas já fechadas. */
    private const CHUNK = 200;

    public readonly Settings $settings;

    private ?string $lastError = null;

    /** A última falha vale para qualquer nota (chave, cota, ambiente)? */
    private bool $blocked = false;

    private ?FiscalHubClient $client = null;

    private string $clientKey = '';

    /**
     * @param string $baseUrl O endereço da API (configuração do seu ambiente).
     * @param string $stack Linguagem ou framework (ex.: `laravel`), só para
     *                      identificar a integração.
     * @param (Closure(): DateTimeImmutable)|null $clock Para testes.
     */
    public function __construct(
        private string $baseUrl,
        private SettingsStore $settingsStore,
        private NoteStore $notes,
        private PaymentSource $payments,
        private string $stack = 'php',
        private ?HttpClientInterface $http = null,
        private ?Closure $clock = null,
        DateTimeZone $timezone = new DateTimeZone('America/Sao_Paulo'),
    ) {
        $this->settings = new Settings($settingsStore, $timezone);
    }

    /**
     * Uma rodada: emite as notas que faltam. Pode rodar quantas vezes quiser,
     * inclusive em paralelo, sem duplicar nota.
     */
    public function run(int $limit = 200): RoundResult
    {
        $isTest  = $this->settings->testMode();
        $skipped = $this->skipReason($isTest);
        $result  = new RoundResult($isTest, $skipped);

        if (null !== $skipped) {
            return $result;
        }

        foreach ($this->pending($isTest, $isTest ? 1 : $limit) as $payment) {
            $result->count($this->process($payment, $isTest));

            // Sem cota ou com a chave recusada, as próximas falhariam igual.
            if ($this->blocked) {
                $result->error = $this->lastError;

                break;
            }
        }

        return $result;
    }

    /**
     * Tenta de novo a nota de um pagamento, depois de corrigir a causa. Mantém
     * o modo da nota: a de teste não vira real.
     */
    public function retry(string $reference, bool $isTest = false): ?Note
    {
        $payment = $this->payments->find($reference);

        if (null === $payment) {
            $this->lastError = 'Pagamento não encontrado.';

            return null;
        }

        if (!$this->canEmit($isTest)) {
            return $this->notes->find($reference, $isTest);
        }

        $note = $this->notes->find($reference, $isTest) ?? new Note($reference, $isTest);

        if (Note::STATUS_EMITTED === $note->status) {
            return $note;
        }

        $note->status   = Note::STATUS_PENDING;
        $note->attempts = 0;
        $this->notes->save($note);

        return $this->process($payment, $isTest);
    }

    /**
     * As naturezas prontas para NFS-e, para o campo da tela. Funciona com a
     * integração desligada: é ao configurar que a lista aparece.
     *
     * `environment` vem da série: use para separar as de teste das de produção.
     *
     * @return list<array{id: string, description: string, environment: string|null}>|null
     *                                                                                      null = não deu para consultar
     */
    public function natures(): ?array
    {
        if ('' === $this->settings->apiKey()) {
            $this->lastError = 'Salve a chave de API primeiro.';

            return null;
        }

        $data = $this->attempt('natures', null, fn (): array => $this->client()->natureOperations()->list([
            'filter'   => ['allow_nfse' => '1'],
            'includes' => 'serie',
            'per_page' => 100,
        ])->data);

        return null === $data ? null : array_values(array_map(static fn (array $nature): array => [
            'id'          => (string) ($nature['id'] ?? ''),
            'description' => (string) ($nature['description'] ?? ''),
            'environment' => self::text($nature['serie']['environment'] ?? null),
        ], array_filter($data, 'is_array')));
    }

    /** O PDF da nota emitida (bytes), ou null. */
    public function pdf(string $reference, bool $isTest = false): ?string
    {
        $note = $this->notes->find($reference, $isTest);

        if (null === $note || null === $note->invoiceId) {
            $this->lastError = 'Este pagamento ainda não tem nota.';

            return null;
        }

        return $this->attempt('pdf', $reference, fn (): string => $this->client()->nfse()->pdf((string) $note->invoiceId));
    }

    /** O diagnóstico da instalação. */
    public function doctor(): Doctor
    {
        return new Doctor($this, $this->payments);
    }

    /** O motivo da última falha, para a tela. */
    public function lastError(): ?string
    {
        return $this->lastError;
    }

    /** A versão nova da integração, se houver. */
    public function updateAvailable(): ?string
    {
        $latest = $this->settings->latestVersion();

        return null !== $latest && version_compare($latest, self::VERSION, '>') ? $latest : null;
    }

    /** O cliente da API com a chave configurada. */
    public function client(): FiscalHubClient
    {
        $key = $this->settings->apiKey();

        // Chave trocada na tela vale na hora, mesmo num worker de longa duração.
        if (null === $this->client || $this->clientKey !== $key) {
            $config = FiscalHubConfig::make($this->baseUrl, $key);

            $this->clientKey = $key;
            $this->client    = new FiscalHubClient($config, new IntegrationHttpClient(
                $this->http ?? new CurlHttpClient($config),
                'nfse/' . self::VERSION . '; stack=' . $this->stack,
                function (string $latest): void {
                    if ($latest !== $this->settings->latestVersion()) {
                        $this->settingsStore->set(SettingsSchema::LATEST_VERSION, $latest);
                    }
                },
            ));
        }

        return $this->client;
    }

    private function now(): DateTimeImmutable
    {
        return null === $this->clock ? new DateTimeImmutable() : ($this->clock)();
    }

    private function skipReason(bool $isTest): ?string
    {
        return match (true) {
            !$isTest && !$this->settings->enabled()            => 'disabled',
            !$this->canEmit($isTest)                           => 'not_configured',
            !$isTest && null === $this->settings->startAt()    => 'no_start_date',
            default                                            => null,
        };
    }

    /**
     * Chave de teste só emite nota de teste, e chave de produção nunca emite
     * nota de teste: uma nota "de teste" com a chave real teria valor fiscal.
     */
    private function canEmit(bool $isTest): bool
    {
        if (!$this->settings->isConfigured()) {
            $this->lastError = 'Informe a chave de API e a natureza de operação.';

            return false;
        }

        if ($this->settings->hasTestKey() !== $isTest) {
            $this->lastError = $isTest
                ? 'O modo de teste exige uma chave de teste (ffx_test_).'
                : 'A chave atual é de teste. Para emitir de verdade, use uma chave de produção.';

            return false;
        }

        return true;
    }

    /**
     * @return iterable<Payment>
     */
    private function pending(bool $isTest, int $limit): iterable
    {
        $source = $isTest
            ? $this->payments->latest(50)
            : $this->payments->paidBetween(
                $this->settings->startAt() ?? $this->now(),
                $this->now()->modify('-' . $this->settings->emitAfterDays() . ' days'),
            );

        $chunk = [];
        $found = 0;

        foreach ($source as $payment) {
            $chunk[] = $payment;

            if (count($chunk) < self::CHUNK) {
                continue;
            }

            foreach ($this->open($chunk, $isTest) as $open) {
                yield $open;

                if (++$found >= $limit) {
                    return;
                }
            }

            $chunk = [];
        }

        foreach ($this->open($chunk, $isTest) as $open) {
            yield $open;

            if (++$found >= $limit) {
                return;
            }
        }
    }

    /**
     * @param list<Payment> $payments
     *
     * @return list<Payment>
     */
    private function open(array $payments, bool $isTest): array
    {
        $payments = array_filter($payments, static fn (Payment $payment): bool => $payment->amount > 0);

        if ([] === $payments) {
            return [];
        }

        $references = array_values(array_map(static fn (Payment $payment): string => $payment->reference, $payments));
        $closed     = array_flip($this->notes->closed($references, $isTest));

        return array_values(array_filter($payments, static fn (Payment $payment): bool => !isset($closed[$payment->reference])));
    }

    private function process(Payment $payment, bool $isTest): Note
    {
        $note = $this->notes->find($payment->reference, $isTest) ?? new Note($payment->reference, $isTest);

        if ($note->isClosed()) {
            return $note;
        }

        $response = $this->attempt('emit', $payment->reference, fn (): array => $this->client()->nfse()->emit(
            $this->payload($payment, $isTest),
            $isTest ? 'homologation' : 'production',
        )->data);

        if (null === $response) {
            // Outra rodada, em paralelo, pode ter emitido enquanto esta falhava.
            $current = $this->notes->find($payment->reference, $isTest);

            if (null !== $current && $current->isClosed()) {
                return $current;
            }

            // Cota ou chave não é culpa do pagamento: não gasta tentativa.
            $note->attempts += $this->blocked ? 0 : 1;
            $note->status    = $note->attempts >= Note::MAX_ATTEMPTS ? Note::STATUS_FAILED : Note::STATUS_PENDING;
            $note->lastError = $this->lastError;
            $this->notes->save($note);

            return $note;
        }

        $status = $response['status']['value'] ?? null;

        $note->invoiceId = self::text($response['id'] ?? null) ?? $note->invoiceId;
        $note->number    = self::text($response['number'] ?? null);
        $note->accessKey = self::text($response['access_key'] ?? null);
        $note->lastError = null;

        if ('authorized' === $status) {
            $note->status     = Note::STATUS_EMITTED;
            $note->identified = !$isTest && null !== $payment->taker;
            $note->emittedAt  = $this->now();
        } elseif ('canceled' === $status) {
            // Tentar de novo devolveria a mesma nota cancelada para sempre.
            $note->status    = Note::STATUS_FAILED;
            $note->lastError = 'A nota deste pagamento foi cancelada no Fiscal Hub.';
        }

        // Outro status: o fisco ainda não respondeu. Fica pendente sem contar
        // tentativa, e a próxima rodada consulta pela mesma referência.
        $this->notes->save($note);

        return $note;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Payment $payment, bool $isTest): array
    {
        $description = FiscalText::clean(($isTest ? 'NOTA DE TESTE. ' : '') . (string) $payment->description);

        $payload = [
            'nature_operation_id' => $this->settings->natureOperationId(),
            // Referência própria no teste: com a da real, o Fiscal Hub devolveria
            // a nota de teste quando a de verdade fosse pedida.
            'external_reference' => ($isTest ? 'teste-' : '') . $payment->reference,
            'service'            => ['valor_servicos' => round($payment->amount, 2)],
        ];

        if ('' !== $description) {
            $payload['service']['info_complementar'] = $description;
        }

        // Teste sai sem tomador: o cliente não é cadastrado nem aparece numa
        // nota que não pediu.
        if (!$isTest && null !== $payment->taker) {
            $payload['recipient_person_id'] = (string) $this->client()->persons()->findOrCreate($payment->taker->toPerson())['id'];
        }

        return $payload;
    }

    /**
     * Faz a chamada, registra no log e transforma falha em null.
     *
     * @template T
     *
     * @param Closure(): T $call
     *
     * @return T|null
     */
    private function attempt(string $operation, ?string $reference, Closure $call): mixed
    {
        $this->lastError = null;
        $this->blocked   = false;
        $started         = microtime(true);
        $result          = null;
        $status          = 200;
        $code            = null;

        try {
            $result = $call();
        } catch (Throwable $e) {
            [$status, $code, $message] = $this->describe($e);
            $this->lastError           = self::limit($message, 500);
            $this->blocked             = $e instanceof AuthException
                || $e instanceof EnvironmentMismatchException
                || $e instanceof ForbiddenException
                || $e instanceof QuotaExceededException
                || $e instanceof RateLimitException;
        }

        $this->notes->log(new LogEntry(
            operation: $operation,
            successful: null === $this->lastError,
            durationMs: (int) round((microtime(true) - $started) * 1000),
            createdAt: $this->now(),
            reference: $reference,
            statusCode: $status,
            errorCode: $code,
            errorMessage: $this->lastError,
        ));

        return $result;
    }

    /**
     * @return array{0: int|null, 1: string, 2: string} status, código e motivo
     */
    private function describe(Throwable $e): array
    {
        // Sem resposta HTTP (timeout, DNS) o código da exceção é 0.
        $status  = $e->getCode() > 0 ? (int) $e->getCode() : null;
        $message = '' === $e->getMessage() ? 'Falha sem mensagem.' : $e->getMessage();

        return match (true) {
            $e instanceof FiscalRejectionException => [200, 'FISCAL_REJECTED', $message],
            $e instanceof EnvironmentMismatchException => [null, 'WRONG_ENVIRONMENT', $message],
            $e instanceof AuthException            => [$status, 'INVALID_KEY', 'A chave de API foi recusada. Gere outra no painel do Fiscal Hub.'],
            $e instanceof QuotaExceededException   => [$status, $e->getReason() ?? 'QUOTA_EXCEEDED', $message],
            $e instanceof ForbiddenException       => [$status, $e->getResponse()?->code ?? 'MISSING_ABILITY', $message],
            $e instanceof FalconException          => [$status, $e->getResponse()?->code ?? 'REQUEST_FAILED', $message],
            default                                => [null, 'UNEXPECTED', $message],
        };
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && '' !== (string) $value ? (string) $value : null;
    }

    /** Corta por caractere, sem exigir a extensão mbstring. */
    private static function limit(string $text, int $max): string
    {
        return 1 === preg_match('/^.{0,' . $max . '}/us', $text, $match) ? $match[0] : substr($text, 0, $max);
    }
}
