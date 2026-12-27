<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Exceptions;

use QuantumTecnology\FalconFiscalHub\Response\ApiResponse;

/**
 * A nota sairia num ambiente diferente do pedido, e não foi transmitida.
 *
 * Quem decide o ambiente é a série da natureza de operação. Uma nota de
 * homologação volta `authorized` igual à de verdade, mas não tem valor fiscal.
 */
class EnvironmentMismatchException extends FalconException
{
    public function __construct(
        public readonly string $expected,
        public readonly string $actual,
        ?ApiResponse $response = null,
    ) {
        parent::__construct(
            'homologation' === $actual
                ? 'A natureza de operação usa uma série de homologação: a nota não teria valor fiscal. Escolha uma natureza de produção.'
                : 'A natureza de operação usa uma série de produção. Para testar, escolha uma de homologação.',
            0,
            null,
            $response,
        );
    }
}
