<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use App\Support\BR\CodigoDaCidade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;
use Modules\NfeBrasil\Models\NfeLocalEmissor;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Support\LojaEmissora;
use RuntimeException;

/**
 * Cadastra a loja que emite com CNPJ próprio: série, regime, ambiente e endereço (R-NFE-031, R-NFE-053). CNPJ, inscrição, razão social,
 * cidade e estado são os do cadastro da loja (Configurações, Locais). Padrão = só confere; `--gravar` grava. Só muda a loja informada.
 */
class LojaEmissoraCommand extends Command
{
    protected $signature = 'nfe:loja-emissora
        {business : business_id}
        {loja : business_locations.id}
        {--serie-nfe= : série da NF-e, diferente da série da empresa}
        {--serie-nfce= : série da NFC-e}
        {--crt= : regime da loja: 1 Simples, 2 Simples acima do sublimite, 3 normal, 4 MEI (vazio = o da empresa)}
        {--ambiente=2 : 1 produção, 2 homologação}
        {--rua=} {--numero=} {--bairro=} {--cep=}
        {--gravar : grava (sem isto é só a conferência)}';

    protected $description = 'Cadastra a loja que emite nota com CNPJ próprio (só confere por padrão)';

    public function handle(NfeService $nfe): int
    {
        $biz = (int) $this->argument('business');
        $loja = (int) $this->argument('loja');
        $empresa = DB::table('business')->where('id', $biz)->first();
        $local = DB::table('business_locations')->where('business_id', $biz)->where('id', $loja)->first(['name', 'city', 'state']);
        if ($empresa === null || $local === null) {
            return $this->recusar("A loja {$loja} não existe na empresa {$biz}.");
        }
        $ambiente = (string) $this->option('ambiente');
        if (! in_array($ambiente, ['1', '2'], true)) {
            return $this->recusar('Ambiente é 1 (produção) ou 2 (homologação).');
        }
        // SUPERADMIN: comando sem sessão; empresa e loja explícitas.
        $linha = NfeLocalEmissor::withoutGlobalScopes()->where('business_id', $biz)->where('location_id', $loja)->first()
            ?? new NfeLocalEmissor(['business_id' => $biz, 'location_id' => $loja]);
        $so = fn (string $o): ?string => $this->option($o) === null ? null : (string) preg_replace('/\D/', '', (string) $this->option($o));
        $linha->fill(array_filter([
            'serie_nfe' => $so('serie-nfe'), 'serie_nfce' => $so('serie-nfce'), 'crt' => $so('crt'), 'logradouro' => $this->option('rua'),
            'numero' => $this->option('numero'), 'bairro' => $this->option('bairro'), 'cep' => $so('cep'),
            'cod_municipio' => CodigoDaCidade::achar((string) $local->state, (string) $local->city),
        ], fn ($v) => $v !== null && $v !== '') + ['ambiente' => (int) $ambiente]);

        DB::beginTransaction();
        try {
            $linha->save();
            // Quem diz se está completo é a mesma conta da emissão.
            $e = $nfe->resolverEmitente($empresa, $loja, '55');
            if ($linha->serie_nfce !== null) {
                $nfe->resolverEmitente($empresa, $loja, '65');
            }
        } catch (RuntimeException $erro) {
            DB::rollBack();

            return $this->recusar($erro->getMessage() . ' Nada foi gravado.');
        }
        $this->option('gravar') ? DB::commit() : DB::rollBack();

        $cert = NfeCertificadoDaLoja::daLoja($biz, $loja);
        $this->info("Empresa {$biz}, loja {$loja} ({$local->name}): série {$e['serie']}, regime " . ($e['crt'] ?? 'da empresa') . ', '
            . ((int) $ambiente === 1 ? 'PRODUÇÃO' : 'homologação') . '. ' . ($this->option('gravar') ? 'Gravado.' : 'CONFERÊNCIA: nada gravado.'));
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
