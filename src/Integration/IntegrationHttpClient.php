<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

use Closure;
use QuantumTecnology\FalconFiscalHub\Http\HttpClientInterface;
use QuantumTecnology\FalconFiscalHub\Http\HttpResponse;

/**
 * Identifica a integração em cada chamada e lê da resposta se há versão nova.
 */
final class IntegrationHttpClient implements HttpClientInterface
{
    /**
     * @param Closure(string): void $onLatestVersion
     */
    public function __construct(
        private HttpClientInterface $inner,
        private string $integration,
        private Closure $onLatestVersion,
    ) {
    }

    public function get(string $url, array $query = [], array $headers = []): HttpResponse
    {
        return $this->read($this->inner->get($url, $query, $this->identify($headers)));
    }

    public function post(string $url, array $data = [], array $headers = []): HttpResponse
    {
        return $this->read($this->inner->post($url, $data, $this->identify($headers)));
    }

    public function put(string $url, array $data = [], array $headers = []): HttpResponse
    {
        return $this->read($this->inner->put($url, $data, $this->identify($headers)));
    }

    public function patch(string $url, array $data = [], array $headers = []): HttpResponse
    {
        return $this->read($this->inner->patch($url, $data, $this->identify($headers)));
    }

    public function delete(string $url, array $data = [], array $headers = []): HttpResponse
    {
        return $this->read($this->inner->delete($url, $data, $this->identify($headers)));
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    private function identify(array $headers): array
    {
        return $headers + ['X-Falcon-Integration' => $this->integration];
    }

    private function read(HttpResponse $response): HttpResponse
    {
        $latest = trim((string) $response->getHeader('X-Falcon-Integration-Latest'));

        if (1 === preg_match('/^\d+\.\d+\.\d+$/', $latest)) {
            ($this->onLatestVersion)($latest);
        }

        return $response;
    }
}
