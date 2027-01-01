<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use Illuminate\Console\Command;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;
use Modules\NfeBrasil\Services\CadastroDaLojaEmissora;
use Modules\NfeBrasil\Support\LojaEmissora;
use RuntimeException;

/**
 * Cadastra a loja que emite com CNPJ próprio: série, regime, ambiente e endereço (R-NFE-031, R-NFE-053). CNPJ, inscrição, razão social,
 * cidade e estado são os do cadastro da loja (Configurações, Locais). Padrão = só confere; `--gravar` grava. Só muda a loja informada.
 * Repetir muda só o que foi informado: loja nova nasce em homologação, e a que já existe fica no ambiente em que está.
 */
class LojaEmissoraCommand extends Command
{
    protected $signature = 'nfe:loja-emissora
        {business : business_id}
        {loja : business_locations.id}
        {--serie-nfe= : série da NF-e, diferente da série da empresa}
        {--serie-nfce= : série da NFC-e}
        {--crt= : regime da loja: 1 Simples, 2 Simples acima do sublimite, 3 normal, 4 MEI (vazio = o da empresa)}
        {--ambiente= : 1 produção, 2 homologação (vazio = não muda; loja nova nasce em homologação)}
        {--rua=} {--numero=} {--bairro=} {--cep=}
        {--cidade : refaz o código da cidade pelo cadastro da loja}
        {--gravar : grava (sem isto é só a conferência)}';

    protected $description = 'Cadastra a loja que emite nota com CNPJ próprio (só confere por padrão)';

    public function handle(CadastroDaLojaEmissora $cadastro): int
    {
        $biz = (int) $this->argument('business');
        $loja = (int) $this->argument('loja');
        $pedido = $this->option('ambiente');
        try {
            $e = $cadastro->gravar($biz, $loja, [
                'serie_nfe' => $this->option('serie-nfe'), 'serie_nfce' => $this->option('serie-nfce'), 'crt' => $this->option('crt'), 'logradouro' => $this->option('rua'),
                'numero' => $this->option('numero'), 'bairro' => $this->option('bairro'), 'cep' => $this->option('cep'),
            ], $pedido === null ? null : (int) $pedido, (bool) $this->option('cidade'), (bool) $this->option('gravar'));
        } catch (RuntimeException $erro) {
            return $this->recusar($erro->getMessage() . ' Nada foi gravado.');
        }

        $cert = NfeCertificadoDaLoja::daLoja($biz, $loja);
        $this->info("Empresa {$biz}, loja {$loja} ({$e['nome']}): série {$e['serie']}, regime " . ($e['crt'] ?? 'da empresa') . ', '
            . ($e['ambiente'] === 1 ? 'PRODUÇÃO' : 'homologação') . '. ' . ($this->option('gravar') ? 'Gravado.' : 'CONFERÊNCIA: nada gravado.'));
        $this->line(match (true) {
            $cert !== null => "Certificado próprio válido até {$cert->valido_ate->format('d/m/Y')}.",
            LojaEmissora::outroTitular($biz, $loja) => 'Falta o certificado: o CNPJ é de outra raiz, e a nota é recusada até ele chegar.',
            default => 'Assina com o certificado da empresa: o CNPJ é da mesma raiz.',
        });

        return self::SUCCESS;
    }

    private function recusar(string $motivo): int
    {
        $this->error($motivo);

        return self::FAILURE;
    }
}
