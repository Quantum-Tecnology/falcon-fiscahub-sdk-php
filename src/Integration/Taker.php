<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

/**
 * O tomador: quem comprou o serviço.
 */
final class Taker
{
    /**
     * @param string $document CPF ou CNPJ, com ou sem pontuação.
     * @param array<string, string|null> $address Opcional: `logradouro`,
     *                                            `numero`, `complemento`,
     *                                            `bairro`, `municipio`,
     *                                            `municipio_ibge`, `uf`, `cep`.
     */
    public function __construct(
        public readonly string $document,
        public readonly string $name,
        public readonly ?string $email = null,
        public readonly array $address = [],
    ) {
    }

    /**
     * No formato do cadastro de pessoas do Fiscal Hub.
     *
     * @return array<string, string>
     */
    public function toPerson(): array
    {
        // CNPJ pode ter letras: tirar só a pontuação.
        $document = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $this->document));
        $isCnpj   = 14 === strlen($document);

        $person = [
            'type'                   => $isCnpj ? 'pj' : 'pf',
            $isCnpj ? 'cnpj' : 'cpf' => $document,
            'razao_social'           => FiscalText::clean($this->name),
            'email'                  => $this->email,
        ];

        foreach (['logradouro', 'numero', 'complemento', 'bairro', 'municipio', 'municipio_ibge', 'uf', 'cep'] as $field) {
            $person[$field] = isset($this->address[$field]) ? FiscalText::clean((string) $this->address[$field]) : null;
        }

        if (isset($person['cep'])) {
            $person['cep'] = (string) preg_replace('/\D/', '', $person['cep']);
        }

        return array_filter($person, static fn (?string $value): bool => null !== $value && '' !== $value);
    }
}
