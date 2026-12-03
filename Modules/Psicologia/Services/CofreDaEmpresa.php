<?php

namespace Modules\Psicologia\Services;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Criptografia por empresa do registro privado (US-PSI-001).
 *
 * A chave de cada empresa é derivada da APP_KEY por HMAC-SHA256 com o id da empresa: o texto
 * cifrado de uma empresa não abre com a chave de outra, e quem lê a tabela direto (backup,
 * consulta SQL, painel do banco) só vê texto cifrado. Trocar a APP_KEY exige recifrar.
 */
class CofreDaEmpresa
{
    /** @var array<int, Encrypter> */
    private array $cache = [];

    public function cifrar(int $businessId, string $texto): string
    {
        return $this->encrypter($businessId)->encryptString($texto);
    }

    public function decifrar(int $businessId, string $cifrado): string
    {
        return $this->encrypter($businessId)->decryptString($cifrado);
    }

    private function encrypter(int $businessId): Encrypter
    {
        if ($businessId <= 0) {
            throw new RuntimeException('Empresa inválida para a chave do registro psicológico.');
        }

        return $this->cache[$businessId] ??= new Encrypter(
            hash_hmac('sha256', 'psicologia.registro|'.$businessId, $this->chaveMestra(), true),
            'AES-256-CBC'
        );
    }

    private function chaveMestra(): string
    {
        $chave = (string) config('app.key');
        if ($chave === '') {
            throw new RuntimeException('APP_KEY ausente: o registro psicológico não pode ser cifrado.');
        }

        return str_starts_with($chave, 'base64:') ? (string) base64_decode(substr($chave, 7), true) : $chave;
    }
}