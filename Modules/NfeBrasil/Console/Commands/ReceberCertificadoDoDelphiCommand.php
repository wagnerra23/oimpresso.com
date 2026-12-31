<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Support\LojaEmissora;

/**
 * Recebe o certificado A1 que o Delphi guarda em EMPRESA e grava no cofre (`nfe_certificados`).
 *
 * Decisão [W] 2026-12-28: o certificado vem do banco do Delphi, copiado direto para produção, sem
 * ninguém ler. Quem envia é `scripts/legacy-migration/enviar-certificado.py`, pela entrada padrão do
 * SSH: o .pfx e a senha não passam por arquivo, argumento de linha de comando, log nem tela. A saída
 * daqui tem só a empresa, a validade e o resultado.
 *
 * Entrada (JSON): {"pfx_base64": "...", "senha": "..."}. Padrão = só confere; `--gravar` grava.
 */
class ReceberCertificadoDoDelphiCommand extends Command
{
    protected $signature = 'nfe:receber-certificado
        {business : business_id que recebe o certificado}
        {--loja= : business_locations.id da loja emissora dona do certificado (sem isto é o da empresa)}
        {--gravar : grava no cofre (sem isto é só a conferência)}';

    protected $description = 'Recebe pela entrada padrão o certificado A1 vindo do Delphi (só confere por padrão)';

    public function handle(CertificadoService $service): int
    {
        $businessId = (int) $this->argument('business');
        $empresa = DB::table('business')->where('id', $businessId)->first(['cnpj', 'tax_number_1']);
        if ($empresa === null) {
            return $this->recusar("Empresa {$businessId} não existe.");
        }
        $loja = $this->option('loja') !== null ? (int) $this->option('loja') : null;
        $daLoja = $loja === null ? null : (LojaEmissora::todas($businessId)[$loja] ?? null);
        if ($loja !== null && $daLoja === null) {
            return $this->recusar("A loja {$loja} não está cadastrada como emissora na empresa {$businessId}. Cadastre antes.");
        }
        $quem = "Empresa {$businessId}" . ($loja === null ? '' : ", loja {$loja}");

        $dados = json_decode($this->lerEntrada(), true);
        $pfx = is_array($dados) ? ($dados['pfx_base64'] ?? null) : null;
        $senha = is_array($dados) ? ($dados['senha'] ?? null) : null;
        if (! is_string($pfx) || $pfx === '' || ! is_string($senha) || $senha === '') {
            return $this->recusar('Entrada sem certificado ou sem senha.');
        }

        try {
            [$meta, $senha] = $this->validar($service, $pfx, $senha);
        } catch (InvalidArgumentException $e) {
            // As mensagens do serviço não levam senha nem conteúdo do .pfx.
            return $this->recusar($e->getMessage());
        }

        // O A1 vale para a matriz e as filiais: o que identifica o dono é a raiz (8 primeiros).
        $raiz = $daLoja !== null ? $this->raiz($daLoja->cnpj) : ($this->raiz((string) $empresa->cnpj) ?? $this->raiz((string) $empresa->tax_number_1));
        if ($raiz === null) {
            return $this->recusar(($loja === null ? 'A empresa' : 'A loja') . ' está sem CNPJ no oimpresso. Preencha antes de receber o certificado.');
        }
        if ($this->raiz($meta['cnpj_titular']) !== $raiz) {
            return $this->recusar('O certificado é de outro CNPJ. Nada foi gravado.');
        }

        $validade = $meta['valido_ate']->format('Y-m-d');
        $atual = $loja !== null ? NfeCertificadoDaLoja::daLoja($businessId, $loja)
            : NfeCertificado::withoutGlobalScopes() // SUPERADMIN: console; o escopo é o where explícito
                ->where('business_id', $businessId)->where('ativo', true)->whereNull('deleted_at')->latest('id')->first();
        if ($atual !== null && $atual->valido_ate->format('Y-m-d') >= $validade) {
            $this->info("{$quem}: já tem certificado válido até {$atual->valido_ate->format('d/m/Y')}. Nada a fazer.");

            return self::SUCCESS;
        }

        $ate = $meta['valido_ate']->format('d/m/Y');
        if (! $this->option('gravar')) {
            $this->info("{$quem}: certificado confere, válido até {$ate}. CONFERÊNCIA: nada gravado.");

            return self::SUCCESS;
        }

        $cert = DB::transaction(fn () => $service->salvar($businessId, $pfx, $senha, locationId: $loja));
        activity('nfe.certificado')
            ->withProperties(['business_id' => $businessId, 'valido_ate' => $validade, 'origem' => 'delphi'] + ($loja === null ? [] : ['location_id' => $loja]))
            ->log('certificado.recebido_do_delphi');
        $this->info("{$quem}: certificado gravado (id {$cert->id}), válido até {$ate}.");

        return self::SUCCESS;
    }

    /** Entrada padrão do processo. Método à parte para o teste entregar o JSON. */
    protected function lerEntrada(): string
    {
        return (string) stream_get_contents(STDIN);
    }

    /**
     * Tenta a senha exata; se não abrir e houver espaço nas pontas, tenta sem elas (igual à tela).
     *
     * @return array{0: array{cnpj_titular: string, valido_ate: \DateTimeInterface, subject_cn: string}, 1: string}
     */
    private function validar(CertificadoService $service, string $pfx, string $senha): array
    {
        try {
            return [$service->validar($pfx, $senha), $senha];
        } catch (InvalidArgumentException $e) {
            $semPontas = trim($senha);
            if ($e->getMessage() !== CertificadoService::MSG_SENHA_ERRADA || $semPontas === $senha || $semPontas === '') {
                throw $e;
            }

            return [$service->validar($pfx, $semPontas), $semPontas];
        }
    }

    private function raiz(string $cnpj): ?string
    {
        $limpo = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $cnpj));

        return strlen($limpo) === 14 && trim($limpo, '0') !== '' ? substr($limpo, 0, 8) : null;
    }

    private function recusar(string $motivo): int
    {
        $this->error($motivo);

        return self::FAILURE;
    }
}
