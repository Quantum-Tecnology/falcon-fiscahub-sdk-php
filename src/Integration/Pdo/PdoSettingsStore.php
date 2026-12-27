<?php

declare(strict_types = 1);

namespace QuantumTecnology\FalconFiscalHub\Integration\Pdo;

use InvalidArgumentException;
use PDO;
use QuantumTecnology\FalconFiscalHub\Integration\Contracts\SettingsStore;
use QuantumTecnology\FalconFiscalHub\Integration\SettingsSchema;
use RuntimeException;

/**
 * Configuração em PDO, com a chave de API cifrada (AES-256-GCM).
 *
 * ⚠️ O segredo vem do ambiente do projeto, nunca do código nem do banco. Gere
 * um com `php -r "echo bin2hex(random_bytes(32));"`. Trocar o segredo obriga a
 * informar a chave de API de novo.
 */
final class PdoSettingsStore extends PdoTable implements SettingsStore
{
    private const CIPHER = 'aes-256-gcm';
    private const MARK   = 'enc:v1:';

    private string $key;

    public function __construct(PDO $pdo, string $secret, string $prefix = 'fiscalhub_')
    {
        parent::__construct($pdo, $prefix);

        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('A extensão openssl do PHP é necessária para cifrar a chave de API.');
        }

        if (strlen($secret) < 32) {
            throw new InvalidArgumentException('O segredo precisa ter pelo menos 32 caracteres.');
        }

        $this->key = hash('sha256', $secret, true);
    }

    public function get(string $key): ?string
    {
        $value = $this->execute("SELECT value FROM {$this->prefix}settings WHERE name = ?", [$key])->fetchColumn();

        if (!is_string($value)) {
            return null;
        }

        return SettingsSchema::API_KEY === $key ? $this->decrypt($value) : $value;
    }

    public function set(string $key, ?string $value): void
    {
        if (null === $value || '' === $value) {
            $this->execute("DELETE FROM {$this->prefix}settings WHERE name = ?", [$key]);

            return;
        }

        $this->upsert('settings', [
            'name'  => $key,
            'value' => SettingsSchema::API_KEY === $key ? $this->encrypt($value) : $value,
        ], ['name']);
    }

    private function encrypt(string $value): string
    {
        $iv     = random_bytes(12);
        $tag    = '';
        $cipher = openssl_encrypt($value, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);

        if (false === $cipher) {
            throw new RuntimeException('Não foi possível cifrar a chave de API.');
        }

        return self::MARK . base64_encode($iv . $tag . $cipher);
    }

    /** Segredo trocado ou valor adulterado vale como "sem chave". */
    private function decrypt(string $value): ?string
    {
        if (!str_starts_with($value, self::MARK)) {
            return null;
        }

        $raw = base64_decode(substr($value, strlen(self::MARK)), true);

        if (false === $raw || strlen($raw) <= 28) {
            return null;
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        return false === $plain ? null : $plain;
    }
}
