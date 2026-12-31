<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use App\Scopes\ScopeByBusiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\RecurringBilling\Services\EmpresaDeCobranca;

/**
 * Configura a NFS-e da empresa de cobrança ([W] 2026-12-20), com os campos que a tela
 * /nfse/configuracao não grava: item da LC 116 e alíquota do ISS do serviço padrão.
 *
 * Só age em empresa que assina o pacote "Cobrança recorrente com NFS-e"; a empresa de origem,
 * que não emite NFS-e, nunca é tocada. Ambiente sempre HOMOLOGAÇÃO: passar para produção segue
 * pela tela, com a trava de permissão e confirmação. Sem --confirm só mostra o antes→depois.
 *
 * Regime tributário: a DPS exige `opSimpNac`, lido de `nfe_business_configs.regime`. Se a empresa
 * de cobrança ainda não tem essa linha, o comando copia da empresa de mesmo CNPJ o regime, a
 * tributação padrão e o modo da reforma (nada de envio de DANFE nem contingência). Se já tem,
 * não mexe.
 *
 *   php artisan rb:configurar-nfse-cobranca 247 --cnae=6203-1/00 --lc116=1.05 --ctrib=010501 --aliquota=0.02
 */
class ConfigurarNfseCobrancaCommand extends Command
{
    protected $signature = 'rb:configurar-nfse-cobranca
                            {business : business_id da empresa de cobrança}
                            {--ibge= : código IBGE do município do prestador (vazio = o já configurado; na primeira vez, 4218707)}
                            {--cnae= : CNAE do serviço (vazio = o já gravado, como na NBS e na inscrição)}
                            {--lc116= : item da LC 116 (ex.: 1.05)}
                            {--ctrib= : cTribNac (6 dígitos, começa pelo item da LC 116)}
                            {--nbs= : NBS (9 dígitos; vazio se não informado)}
                            {--im= : inscrição municipal (vazio se não informada)}
                            {--aliquota= : alíquota do ISS em fração (0.02 = 2%)}
                            {--confirm : grava; sem esta flag só mostra o antes→depois}';

    protected $description = 'Configura a NFS-e (homologação) da empresa de cobrança: município, CNAE, LC 116, cTribNac, NBS, IM e alíquota do ISS.';

    public function handle(): int
    {
        $biz = (int) $this->argument('business');
        $assina = $biz > 0 && DB::table('subscriptions as s')
            ->join('packages as p', 'p.id', '=', 's.package_id')
            ->where('s.business_id', $biz)->where('s.status', 'approved')->whereNull('s.deleted_at')
            ->where('p.name', EmpresaDeCobranca::PACOTE_NOME)->exists();
        if (! $assina) {
            $this->error('A empresa não assina o pacote "'.EmpresaDeCobranca::PACOTE_NOME.'". Nada foi feito.');

            return self::FAILURE;
        }

        $cnpj = preg_replace('/\D/', '', (string) DB::table('business')->where('id', $biz)->value('cnpj'));
        $lc116 = trim((string) $this->option('lc116'));
        $ctrib = preg_replace('/\D/', '', (string) $this->option('ctrib'));
        $nbs = preg_replace('/\D/', '', (string) $this->option('nbs'));
        // Repetir o comando muda só o que foi informado: sem --ibge, vale o município já configurado.
        // SUPERADMIN: comando de console; a empresa é a do argumento, já validada pelo pacote.
        $ibge = preg_replace('/\D/', '', (string) ($this->option('ibge')
            ?? NfseProviderConfig::withoutGlobalScopes()->where('business_id', $biz)->orderBy('id')->value('municipio_codigo_ibge') ?? '4218707'));
        $aliquota = $this->option('aliquota');

        $erros = [];
        if (strlen($cnpj) !== 14) {
            $erros[] = 'a empresa não tem CNPJ de 14 dígitos';
        }
        if (strlen($ibge) !== 7) {
            $erros[] = 'o código IBGE tem 7 dígitos';
        }
        if (! preg_match('/^(\d{1,2})\.(\d{1,2})$/', $lc116, $m)) {
            $erros[] = 'o item da LC 116 é no formato 1.05';
        } elseif (strlen($ctrib) !== 6 || ! str_starts_with($ctrib, sprintf('%02d%02d', (int) $m[1], (int) $m[2]))) {
            $erros[] = 'o cTribNac tem 6 dígitos e começa pelo item da LC 116';
        }
        if ($nbs !== '' && strlen($nbs) !== 9) {
            $erros[] = 'a NBS tem 9 dígitos';
        }
        if (! is_numeric($aliquota) || (float) $aliquota < 0 || (float) $aliquota > 1) {
            $erros[] = 'a alíquota do ISS é uma fração entre 0 e 1';
        }
        if ($erros !== []) {
            $this->error('Não configurado: '.implode('; ', $erros).'.');

            return self::FAILURE;
        }

        $novo = [
            'provider' => 'sn_nfse_federal',
            'ambiente' => 'homologacao',
            'municipio_codigo_ibge' => $ibge,
            'prestador_cnpj' => $cnpj,
            'prestador_im' => trim((string) $this->option('im')) ?: null,
            'cnae' => trim((string) $this->option('cnae')) ?: null,
            'lc116_codigo_default' => $lc116,
            'ctrib_nac_default' => $ctrib,
            'nbs_default' => $nbs ?: null,
            'aliquota_iss' => number_format((float) $aliquota, 4, '.', ''),
        ];

        // SUPERADMIN: comando de console; a empresa é a do argumento, já validada pelo pacote.
        $config = NfseProviderConfig::withoutGlobalScopes()->where('business_id', $biz)
            ->where('municipio_codigo_ibge', $ibge)->first();
        if ($config !== null && $config->ambiente !== 'homologacao') {
            $this->error('A NFS-e desta empresa já está em produção; mude pela tela. Nada foi feito.');

            return self::FAILURE;
        }

        foreach (['prestador_im' => 'im', 'cnae' => 'cnae', 'nbs_default' => 'nbs'] as $campo => $opcao) {
            if ($this->option($opcao) === null && $config !== null) {
                $novo[$campo] = $config->{$campo};
            }
        }

        // SUPERADMIN: leitura da empresa de origem (mesmo CNPJ) para copiar o regime fiscal.
        $fiscal = NfeBusinessConfig::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $biz)->first();
        $origemFiscal = null;
        if ($fiscal === null) {
            $origemId = DB::table('business')->where('id', '<>', $biz)
                ->whereRaw("REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = ?", [$cnpj])
                ->orderBy('id')->value('id');
            $origemFiscal = $origemId === null ? null
                : NfeBusinessConfig::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $origemId)->first();
        }
        if ($fiscal === null && $origemFiscal === null) {
            $this->error('A empresa não tem regime tributário e a empresa de mesmo CNPJ também não. Nada foi feito.');

            return self::FAILURE;
        }

        $this->table(['campo', 'antes', 'depois'], array_map(
            fn (string $c) => [$c, $config === null ? '—' : (string) ($config->{$c} ?? ''), (string) ($novo[$c] ?? '')],
            array_keys($novo),
        ));
        $this->line($fiscal !== null
            ? 'Regime tributário: '.$fiscal->regime.' (já configurado, não muda).'
            : 'Regime tributário: '.$origemFiscal->regime.' (copiado da empresa '.$origemFiscal->business_id.', com a tributação padrão).');

        if (! $this->option('confirm')) {
            $this->info('Antes→depois apenas. Nada foi gravado. Use --confirm para gravar.');

            return self::SUCCESS;
        }

        DB::transaction(function () use (&$config, $biz, $novo, $fiscal, $origemFiscal) {
            $config ??= new NfseProviderConfig;
            $config->forceFill(['business_id' => $biz] + $novo)->save();
            if ($fiscal === null) {
                (new NfeBusinessConfig)->forceFill([
                    'business_id' => $biz,
                    'regime' => $origemFiscal->regime,
                    'tributacao_default' => $origemFiscal->tributacao_default,
                    'reforma_tributaria_modo' => $origemFiscal->reforma_tributaria_modo,
                ])->save();
            }
        });
        $this->info(sprintf('NFS-e da empresa %d configurada em homologação (config %d).', $biz, $config->id));

        return self::SUCCESS;
    }
}
