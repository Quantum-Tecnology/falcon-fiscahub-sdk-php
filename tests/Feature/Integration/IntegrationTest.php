<?php

declare(strict_types = 1);

use QuantumTecnology\FalconFiscalHub\Integration\Integration;
use QuantumTecnology\FalconFiscalHub\Integration\Note;
use QuantumTecnology\FalconFiscalHub\Tests\Support\IntegrationKit;

it('emite só o que foi pago depois da data de início e já esperou os dias', function (): void {
    $kit = new IntegrationKit();

    expect($kit->integration->run()->toArray())->toBe([
        'emitted' => 2, 'pending' => 0, 'failed' => 0, 'test' => false, 'skipped' => null, 'error' => null,
    ])->and(array_keys($kit->api->invoices))->toBe(['p1', 'p2']);
});

it('não emite de novo na segunda rodada', function (): void {
    $kit = new IntegrationKit();
    $kit->integration->run();

    expect($kit->integration->run()->emitted)->toBe(0)
        ->and($kit->api->transmissions)->toBe(2);
});

it('recupera a nota emitida se o registro local se perdeu, sem transmitir outra', function (): void {
    $kit = new IntegrationKit();
    $kit->integration->run();
    $kit->pdo->exec('DELETE FROM fiscalhub_notes');

    expect($kit->integration->run()->emitted)->toBe(2)
        ->and($kit->api->transmissions)->toBe(2)
        ->and($kit->notes->find('p1', false)?->invoiceId)->toBe($kit->api->invoices['p1']['id']);
});

it('cadastra o tomador limpo e emite sem tomador quando não há documento', function (): void {
    $kit = new IntegrationKit();
    $kit->integration->run();

    expect($kit->api->people)->toBe([[
        'type' => 'pf', 'cpf' => '12345678901', 'razao_social' => 'Ana - Silva', 'email' => 'ana@example.com', 'cep' => '13465000',
    ]])
        ->and($kit->api->invoices['p1']['payload'])->toHaveKey('recipient_person_id')
        ->and($kit->api->invoices['p2']['payload'])->not->toHaveKey('recipient_person_id')
        ->and($kit->notes->find('p1', false)?->identified)->toBeTrue()
        ->and($kit->notes->find('p2', false)?->identified)->toBeFalse();
});

it('não faz nenhuma chamada quando falta configuração', function (array $settings, string $reason): void {
    $kit = new IntegrationKit($settings);

    expect($kit->integration->run()->skipped)->toBe($reason)
        ->and($kit->api->headers)->toBe([]);
})->with([
    'desligada'              => [['enabled' => '0'], 'disabled'],
    'sem data de início'     => [['start_at' => ''], 'no_start_date'],
    'data de início inválida' => [['start_at' => '31/12/2026'], 'no_start_date'],
    'sem natureza'           => [['nature_operation_id' => ''], 'not_configured'],
    'chave de teste em produção' => [['api_key' => IntegrationKit::TEST_KEY], 'not_configured'],
    'chave de produção no modo de teste' => [['test_mode' => '1'], 'not_configured'],
]);

it('no modo de teste emite uma por rodada, do mais recente e sem os dados do cliente', function (): void {
    $kit                     = IntegrationKit::testing();
    $kit->payments->payments = [IntegrationKit::payment('p1', '2026-12-02', new QuantumTecnology\FalconFiscalHub\Integration\Taker('12345678901', 'Ana'))];

    expect($kit->integration->run()->toArray())->toMatchArray(['emitted' => 1, 'test' => true])
        ->and(array_keys($kit->api->invoices))->toBe(['teste-p1'])
        ->and($kit->api->people)->toBe([])
        ->and($kit->notes->find('p1', true)?->status)->toBe(Note::STATUS_EMITTED)
        ->and($kit->notes->find('p1', false))->toBeNull();
});

it('não transmite nota real se a natureza for de homologação', function (): void {
    $kit                   = new IntegrationKit();
    $kit->api->environment = 'homologation';

    $result = $kit->integration->run();

    expect($result->error)->toContain('homologação')
        ->and($kit->api->transmissions)->toBe(0)
        ->and($kit->notes->find('p1', false)?->attempts)->toBe(0)
        ->and($kit->notes->find('p2', false))->toBeNull();
});

it('para a rodada sem gastar tentativa quando a falha vale para todas', function (int $status, array $body): void {
    $kit               = new IntegrationKit();
    $kit->api->failure = [$status, $body];

    $result = $kit->integration->run();

    expect($result->pending)->toBe(1)
        ->and($result->error)->not->toBeEmpty()
        ->and($kit->notes->find('p1', false)?->attempts)->toBe(0);
})->with([
    'chave recusada' => [401, ['message' => 'Unauthenticated.']],
    'sem cota'       => [402, ['message' => 'Limite do plano.']],
    'sem permissão'  => [403, ['message' => 'Sem permissão.']],
]);

it('desiste depois de cinco recusas, e retry reabre', function (): void {
    $kit                           = new IntegrationKit();
    $kit->api->statusAfterTransmit = 'denied';

    foreach (range(1, 5) as $_) {
        $last = $kit->integration->run();
    }

    expect($last->failed)->toBe(2)
        ->and($kit->integration->run()->failed)->toBe(0)
        ->and($kit->notes->find('p2', false)?->status)->toBe(Note::STATUS_FAILED);

    $kit->api->statusAfterTransmit = 'authorized';

    expect($kit->integration->retry('p2')?->status)->toBe(Note::STATUS_EMITTED);
});

it('trata nota cancelada como encerrada', function (): void {
    $kit = new IntegrationKit();
    $kit->integration->run();
    $kit->pdo->exec('DELETE FROM fiscalhub_notes');
    $kit->api->invoices['p1']['status'] = ['value' => 'canceled'];

    expect($kit->integration->run()->failed)->toBe(1)
        ->and($kit->notes->find('p1', false)?->lastError)->toContain('cancelada');
});

it('deixa pendente sem contar tentativa enquanto o fisco processa', function (): void {
    $kit                           = new IntegrationKit();
    $kit->api->statusAfterTransmit = 'processing';

    expect($kit->integration->run()->pending)->toBe(2)
        ->and($kit->notes->find('p1', false)?->attempts)->toBe(0);
});

it('respeita o limite da rodada e ignora valor zero', function (): void {
    $kit                     = new IntegrationKit();
    $kit->payments->payments = [IntegrationKit::payment('zero', '2026-12-02', null, 0.0)];

    foreach (range(1, 450) as $i) {
        $kit->payments->payments[] = IntegrationKit::payment("n{$i}", '2026-12-02');
    }

    expect($kit->integration->run(250)->emitted)->toBe(250)
        ->and($kit->integration->run(250)->emitted)->toBe(200)
        ->and($kit->api->invoices)->toHaveCount(450)->not->toHaveKey('zero');
});

it('se identifica nas chamadas e guarda a versão nova anunciada', function (): void {
    $kit                       = new IntegrationKit();
    $kit->api->responseHeaders = ['X-Falcon-Integration-Latest' => '9.0.0'];

    expect($kit->integration->updateAvailable())->toBeNull()
        ->and($kit->integration->natures())->toBe([['id' => 'nat-1', 'description' => 'Assinatura', 'environment' => 'production']])
        ->and($kit->api->headers[0]['X-Falcon-Integration'])->toBe('nfse/' . Integration::VERSION . '; stack=php')
        ->and($kit->integration->updateAvailable())->toBe('9.0.0');
});

it('registra as chamadas sem a chave', function (): void {
    $kit = new IntegrationKit();
    $kit->integration->run();

    $log = $kit->notes->logs();

    expect($log)->toHaveCount(2)
        ->and($log[0]->reference)->toBe('p2')
        ->and(serialize($log))->not->toContain(IntegrationKit::LIVE_KEY);
});

it('diagnóstico: aprova a instalação certa', function (): void {
    $result = IntegrationKit::testing()->integration->doctor()->run();

    expect($result['ok'])->toBeTrue()
        ->and(array_column($result['checks'], 'check'))->toBe(['chave', 'conexao', 'natureza', 'pagamentos', 'emissao', 'sem_duplicar'])
        ->and(json_encode($result))->not->toContain('ffx_test_abcdefgh');
});

it('diagnóstico: acusa duplicidade', function (): void {
    $kit                  = IntegrationKit::testing();
    $kit->api->duplicates = true;

    expect($kit->integration->doctor()->run()['ok'])->toBeFalse();
});

it('diagnóstico: nunca emite com chave de produção', function (): void {
    $kit = new IntegrationKit();

    expect($kit->integration->doctor()->run()['ok'])->toBeFalse()
        ->and($kit->api->headers)->toBe([]);
});
