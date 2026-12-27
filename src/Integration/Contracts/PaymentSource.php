<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration\Contracts;

use DateTimeImmutable;
use QuantumTecnology\FalconFiscalHub\Integration\Payment;

/**
 * De onde saem os pagamentos que viram nota. É a única peça que depende da
 * modelagem do seu sistema.
 *
 * Devolva só pagamento CONFIRMADO, com valor maior que zero e não estornado.
 */
interface PaymentSource
{
    /**
     * Pagamentos feitos entre as duas datas, do mais antigo para o mais novo.
     *
     * Não precisa excluir os que já têm nota: o ciclo faz isso. Devolva um
     * generator (cursor do banco), para não carregar o histórico na memória.
     *
     * @return iterable<Payment>
     */
    public function paidBetween(DateTimeImmutable $from, DateTimeImmutable $until): iterable;

    /**
     * Os pagamentos mais recentes, para o modo de teste.
     *
     * @return iterable<Payment>
     */
    public function latest(int $limit): iterable;

    /** Um pagamento pela referência, para tentar a nota de novo. */
    public function find(string $reference): ?Payment;
}
