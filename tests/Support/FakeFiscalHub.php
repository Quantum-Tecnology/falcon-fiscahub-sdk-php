<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Tests\Support;

use QuantumTecnology\FalconFiscalHub\Http\HttpClientInterface;
use QuantumTecnology\FalconFiscalHub\Http\HttpResponse;

/**
 * O Fiscal Hub com memória: a mesma referência devolve a mesma nota, como a API.
 */
final class FakeFiscalHub implements HttpClientInterface
{
    /** @var array<string, array<string, mixed>> nota por referência */
    public array $invoices = [];

    /** @var list<array<string, mixed>> */
    public array $people = [];

    /** @var list<array<string, string>> */
    public array $headers = [];

    public int $transmissions = 0;

    public string $environment = 'production';

    public string $statusAfterTransmit = 'authorized';

    public bool $duplicates = false;

    /** @var array<string, string> */
    public array $responseHeaders = [];

    /** @var array{0: int, 1: array<string, mixed>}|null devolvido em toda chamada */
    public ?array $failure = null;

    public function get(string $url, array $query = [], array $headers = []): HttpResponse
    {
        return $this->answer($headers, fn (): array => match (true) {
            str_contains($url, 'nature-operations') => ['data' => [[
                'id'          => 'nat-1',
                'description' => 'Assinatura',
                'serie'       => ['environment' => $this->environment],
            ]]],
            default => ['data' => []],
        });
    }

    public function post(string $url, array $data = [], array $headers = []): HttpResponse
    {
        return $this->answer($headers, function () use ($url, $data): array {
            if (str_contains($url, 'persons')) {
                $this->people[] = $data;

                return ['data' => ['id' => 'person-' . count($this->people)]];
            }

            $reference = $data['external_reference'];

            if ($this->duplicates || !isset($this->invoices[$reference])) {
                $this->invoices[$reference] = [
                    'id'               => 'inv-' . bin2hex(random_bytes(4)),
                    'status'           => ['value' => 'draft'],
                    'type_environment' => $this->environment,
                    'payload'          => $data,
                ];
            }

            return ['data' => $this->invoices[$reference]];
        });
    }

    public function put(string $url, array $data = [], array $headers = []): HttpResponse
    {
        return new HttpResponse(404, '{}');
    }

    public function patch(string $url, array $data = [], array $headers = []): HttpResponse
    {
        return $this->answer($headers, function () use ($url): array {
            ++$this->transmissions;

            foreach ($this->invoices as $reference => $invoice) {
                if (str_contains($url, $invoice['id'])) {
                    $this->invoices[$reference]['status'] = ['value' => $this->statusAfterTransmit];
                    $this->invoices[$reference]['number'] = (string) $this->transmissions;

                    return ['data' => $this->invoices[$reference]];
                }
            }

            return ['data' => []];
        });
    }

    public function delete(string $url, array $data = [], array $headers = []): HttpResponse
    {
        return new HttpResponse(404, '{}');
    }

    /**
     * @param array<string, string> $headers
     * @param callable(): array<string, mixed> $body
     */
    private function answer(array $headers, callable $body): HttpResponse
    {
        $this->headers[] = $headers;

        return null !== $this->failure
            ? new HttpResponse($this->failure[0], (string) json_encode($this->failure[1]), $this->responseHeaders)
            : new HttpResponse(200, (string) json_encode($body()), $this->responseHeaders);
    }
}
