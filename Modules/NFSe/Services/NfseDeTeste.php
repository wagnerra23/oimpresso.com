<?php

declare(strict_types=1);

namespace Modules\NFSe\Services;

use Modules\NFSe\Contracts\NfseCancelaComCertificado;
use Modules\NFSe\Contracts\NfseProviderInterface;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\DTO\NfseResultado;
use Modules\NFSe\Models\NfseProviderConfig;
use RuntimeException;

/**
 * NFS-e na produção restrita do padrão nacional, sem valor fiscal, com o certificado e o serviço padrão da
 * empresa. Fala direto com o provedor e não grava em `nfse_emissoes`: não gasta número da empresa, não aparece
 * em lista, não vai ao Financeiro e não dispara e-mail. O ambiente é fixo aqui; o da empresa não é lido.
 */
final class NfseDeTeste
{
    public const AMBIENTE = 'homologacao';

    /** Série só de teste (TSSerieDPS vai até 5 dígitos). */
    public const SERIE = '889';

    /** CPF de ninguém, com o dígito certo. */
    private const CPF = '11144477735'; // pii-allowlist (documento fictício)

    public function __construct(
        private readonly NfseEmissaoService $notas,
        private readonly NfseProviderInterface $provider,
    ) {}

    public function emitir(int $businessId): NfseResultado
    {
        $nota = $this->payload($businessId);
        self::conferir($nota->ambiente);

        return $this->provider->emitir($nota);
    }

    public function cancelar(int $businessId, string $chave): bool
    {
        if (! $this->provider instanceof NfseCancelaComCertificado) {
            throw new RuntimeException('Este provedor não cancela pelo sistema.');
        }
        $nota = $this->payload($businessId);
        self::conferir($nota->ambiente);

        return $this->provider->cancelarNoAmbiente($chave, 'Cancelamento do roteiro de notas de teste', $nota->ambiente,
            (string) $nota->certPfxBase64, (string) $nota->certSenha, (string) $nota->prestadorCnpj);
    }

    /** Última trava: o ambiente é o de teste e o endereço dele não é o de produção. */
    public static function conferir(string $ambiente): void
    {
        $host = fn (string $qual) => strtolower((string) parse_url((string) config("nfse.endpoints.{$qual}"), PHP_URL_HOST));
        if ($ambiente !== self::AMBIENTE || $host(self::AMBIENTE) === '' || $host(self::AMBIENTE) === $host('producao')
            || ! str_contains($host(self::AMBIENTE), 'producaorestrita')) {
            throw new RuntimeException('NFS-e de teste a caminho da produção: nada foi enviado.');
        }
    }

    private function payload(int $businessId): NfseEmissaoPayload
    {
        $config = NfseProviderConfig::withoutGlobalScopes() // SUPERADMIN: comando sem sessão; empresa explícita no where.
            ->where('business_id', $businessId)->whereNull('deleted_at')->first()
            ?? throw new RuntimeException('Esta empresa não tem a NFS-e configurada.');
        if ((string) $config->lc116_codigo_default === '') {
            throw new RuntimeException('Informe o serviço padrão da NFS-e na configuração.');
        }
        $nota = $this->notas->montarPayload([
            'competencia' => now()->format('Y-m'),
            'tomador_nome' => 'TOMADOR DE TESTE',
            'tomador_cpf' => self::CPF,
            'descricao' => 'Nota de teste, sem valor fiscal',
            'lc116_codigo' => (string) $config->lc116_codigo_default,
            'valor_servicos' => 10.0,
            'aliquota_iss' => (float) $config->aliquota_iss,
        ], $businessId);

        // O número da DPS é o instante: não repete e não sai da sequência da empresa.
        return new NfseEmissaoPayload(...array_merge(get_object_vars($nota), [
            'ambiente' => self::AMBIENTE, 'serieDps' => self::SERIE, 'rpsNumero' => now()->format('ymdHis'),
        ]));
    }
}
