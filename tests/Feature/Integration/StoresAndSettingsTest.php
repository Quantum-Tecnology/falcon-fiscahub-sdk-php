<?php

declare(strict_types = 1);

use QuantumTecnology\FalconFiscalHub\Integration\FiscalText;
use QuantumTecnology\FalconFiscalHub\Integration\Note;
use QuantumTecnology\FalconFiscalHub\Integration\Pdo\PdoNoteStore;
use QuantumTecnology\FalconFiscalHub\Integration\Pdo\PdoSettingsStore;
use QuantumTecnology\FalconFiscalHub\Integration\SettingsSchema;
use QuantumTecnology\FalconFiscalHub\Integration\Taker;
use QuantumTecnology\FalconFiscalHub\Tests\Support\IntegrationKit;

it('guarda a chave cifrada e mostra só o começo', function (): void {
    $kit = new IntegrationKit();
    $raw = $kit->pdo->query("SELECT value FROM fiscalhub_settings WHERE name = 'api_key'")->fetchColumn();

    expect($raw)->toStartWith('enc:v1:')->not->toContain('ffx_')
        ->and($kit->settings->get('api_key'))->toBe(IntegrationKit::LIVE_KEY)
        ->and($kit->integration->settings->maskedApiKey())->toBe('ffx_abcdefgh…')
        ->and((new PdoSettingsStore($kit->pdo, str_repeat('x', 32)))->get('api_key'))->toBeNull();
});

it('salvar vazio apaga o valor', function (): void {
    $kit = new IntegrationKit();
    $kit->settings->set('start_at', '');

    expect($kit->settings->get('start_at'))->toBeNull();
});

it('recusa segredo curto e prefixo que quebraria o SQL', function (): void {
    $pdo = (new IntegrationKit())->pdo;

    expect(fn () => new PdoSettingsStore($pdo, 'curto'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PdoNoteStore($pdo, 'x; DROP TABLE'))->toThrow(InvalidArgumentException::class);
});

it('grava a nota uma vez por referência e modo, diferenciando maiúsculas', function (): void {
    $kit = new IntegrationKit();

    foreach ([['A1', false], ['A1', false], ['a1', false], ['A1', true]] as [$reference, $isTest]) {
        $note         = new Note($reference, $isTest);
        $note->status = Note::STATUS_EMITTED;
        $kit->notes->save($note);
    }

    expect($kit->notes->notes())->toHaveCount(3)
        ->and($kit->notes->notes(2, 2))->toHaveCount(1)
        ->and($kit->notes->notes(status: Note::STATUS_FAILED))->toBe([])
        ->and($kit->notes->closed(['A1', 'b1'], false))->toBe(['A1']);
});

it('apaga só o log antigo', function (): void {
    $kit = new IntegrationKit();
    $kit->integration->run();

    expect($kit->notes->pruneLogs(new DateTimeImmutable('2026-12-19')))->toBe(0)
        ->and($kit->notes->pruneLogs(new DateTimeImmutable('2026-12-21')))->toBe(2);
});

it('valida os campos da tela', function (string $key, string $value, array $current, bool $accepted): void {
    $kit = new IntegrationKit($current);

    expect(null === SettingsSchema::validate($key, $value, $kit->integration->settings))->toBe($accepted);
})->with([
    'chave certa'                      => ['api_key', IntegrationKit::TEST_KEY, [], true],
    'chave de outro sistema'           => ['api_key', 'sk_live_1234567890123456789012', [], false],
    'data brasileira'                  => ['start_at', '01/12/2026', [], false],
    'data impossível'                  => ['start_at', '2026-02-30', [], false],
    'zero dias'                        => ['emit_after_days', '0', [], true],
    'dias demais'                      => ['emit_after_days', '31', [], false],
    'ativar completo'                  => ['enabled', '1', [], true],
    'ativar com chave de teste'        => ['enabled', '1', ['api_key' => IntegrationKit::TEST_KEY], false],
    'ativar sem data'                  => ['enabled', '1', ['start_at' => ''], false],
    'desativar sempre pode'            => ['enabled', '0', ['start_at' => ''], true],
    'modo de teste com chave real'     => ['test_mode', '1', [], false],
    'modo de teste com chave de teste' => ['test_mode', '1', ['api_key' => IntegrationKit::TEST_KEY], true],
    'campo interno'                    => ['latest_version', '9.9.9', [], false],
]);

it('limpa o texto para o leiaute e aceita CNPJ com letras', function (): void {
    expect(FiscalText::clean("Plano “Pro” — mês…\n🚀 ok"))->toBe('Plano "Pro" - mês... ok')
        ->and((new Taker('12.abc.345/01de-35', 'Empresa'))->toPerson())->toBe([
            'type' => 'pj', 'cnpj' => '12ABC34501DE35', 'razao_social' => 'Empresa',
        ]);
});
