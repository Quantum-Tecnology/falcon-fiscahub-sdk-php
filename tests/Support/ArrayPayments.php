<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Tests\Support;

use DateTimeImmutable;
use QuantumTecnology\FalconFiscalHub\Integration\Contracts\PaymentSource;
use QuantumTecnology\FalconFiscalHub\Integration\Payment;

final class ArrayPayments implements PaymentSource
{
    /** @param list<Payment> $payments */
    public function __construct(public array $payments)
    {
    }

    public function paidBetween(DateTimeImmutable $from, DateTimeImmutable $until): iterable
    {
        foreach ($this->payments as $payment) {
            if ($payment->paidAt >= $from && $payment->paidAt <= $until) {
                yield $payment;
            }
        }
    }

    public function latest(int $limit): iterable
    {
        return array_slice(array_reverse($this->payments), 0, $limit);
    }

    public function find(string $reference): ?Payment
    {
        foreach ($this->payments as $payment) {
            if ($payment->reference === $reference) {
                return $payment;
            }
        }

        return null;
    }
}
