<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use App\Support\BR\CodigoDaCidade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeLocalEmissor;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Support\LojaEmissora;
use RuntimeException;

/**
 * Cadastra a loja que emite com CNPJ próprio: série, regime, ambiente e endereço (R-NFE-031, R-NFE-053). CNPJ, inscrição, razão social,
 * cidade e estado são os do cadastro da loja (Configurações, Locais). Padrão = só confere; `--gravar` grava. Só muda a loja informada.
 * Repetir muda só o que foi informado: loja nova nasce em homologação, e a que já existe fica no ambiente em que está.
 */
class LojaEmissoraCommand extends Command
{
    /** Nota que ainda pode ser enviada: a troca de ambiente no meio a mandaria para o outro lado. */
    private const PENDENTES = ['pendente', 'enviando', 'erro_envio', 'contingencia'];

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

    public function handle(NfeService $nfe): int
    {
        $biz = (int) $this->argument('business');
        $loja = (int) $this->argument('loja');
        $empresa = DB::table('business')->where('id', $biz)->first();
        $local = DB::table('business_locations')->where('business_id', $biz)->where('id', $loja)->first(['name', 'city', 'state']);
        if ($empresa === null || $local === null) {
            return $this->recusar("A loja {$loja} não existe na empresa {$biz}.");
        }
        $pedido = $this->option('ambiente');
        if ($pedido !== null && ! in_array((string) $pedido, ['1', '2'], true)) {
            return $this->recusar('Ambiente é 1 (produção) ou 2 (homologação).');
        }
        // SUPERADMIN: comando sem sessão; empresa e loja explícitas.
        $linha = NfeLocalEmissor::withoutGlobalScopes()->where('business_id', $biz)->where('location_id', $loja)->first()
            ?? new NfeLocalEmissor(['business_id' => $biz, 'location_id' => $loja, 'ambiente' => 2]);
        $doMomento = (int) ($linha->ambiente ?? $empresa->ambiente ?? 2);
        $ambiente = $pedido === null ? $doMomento : (int) $pedido;
        if ($linha->exists && $ambiente !== $doMomento) {
            // SUPERADMIN: comando sem sessão; empresa e loja explícitas.
            $pendentes = NfeEmissao::withoutGlobalScopes()->where('business_id', $biz)->where('location_id', $loja)->whereIn('status', self::PENDENTES)->count();
            if ($pendentes > 0) {
                return $this->recusar("A loja {$loja} tem {$pendentes} nota(s) sem resposta da SEFAZ. Resolva antes de trocar o ambiente. Nada foi gravado.");
            }
        }
        $so = fn (string $o): ?string => $this->option($o) === null ? null : (string) preg_replace('/\D/', '', (string) $this->option($o));
        $linha->fill(array_filter([
            'serie_nfe' => $so('serie-nfe'), 'serie_nfce' => $so('serie-nfce'), 'crt' => $so('crt'), 'logradouro' => $this->option('rua'),
            'numero' => $this->option('numero'), 'bairro' => $this->option('bairro'), 'cep' => $so('cep'),
            'cod_municipio' => $this->option('cidade') || (string) $linha->cod_municipio === '' ? CodigoDaCidade::achar((string) $local->state, (string) $local->city) : null,
        ], fn ($v) => $v !== null && $v !== '') + ($pedido === null ? [] : ['ambiente' => $ambiente]));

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
            . ($ambiente === 1 ? 'PRODUÇÃO' : 'homologação') . '. ' . ($this->option('gravar') ? 'Gravado.' : 'CONFERÊNCIA: nada gravado.'));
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
