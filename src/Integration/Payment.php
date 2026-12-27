<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration;

use DateTimeImmutable;

/**
 * Um pagamento do seu sistema, no formato que o ciclo entende.
 */
final class Payment
{
    /**
     * @param string $reference O id do pagamento no seu sistema. Vai como
     *                          `external_reference`: tem de ser sempre o MESMO
     *                          para o mesmo pagamento, porque é o que impede
     *                          duas notas. Até 90 caracteres.
     * @param float $amount Valor pago, em reais.
     * @param string|null $description Complemento da descrição (ex.: "Plano
     *                                 mensal, 12/2026"). A descrição do serviço
     *                                 vem da natureza de operação.
     * @param Taker|null $taker Quem recebe a nota. `null` emite sem tomador
     *                          identificado.
     */
    public function __construct(
        public readonly string $reference,
        public readonly float $amount,
        public readonly DateTimeImmutable $paidAt,
        public readonly ?string $description = null,
        public readonly ?Taker $taker = null,
    ) {
    }
}
