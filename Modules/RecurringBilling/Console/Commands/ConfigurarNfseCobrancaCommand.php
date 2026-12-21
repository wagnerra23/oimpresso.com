<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\RecurringBilling\Services\EmpresaDeCobranca;

/**
 * Configura a NFS-e da empresa de cobrança ([W] 2026-12-20), com os campos que a tela
 * /nfse/configuracao não grava: item da LC 116 e alíquota do ISS do serviço padrão.
 *
 * Só age em empresa que assina o pacote "Cobrança recorrente com NFS-e"; a empresa de origem,
 * que não emite NFS-e, nunca é tocada. Ambiente sempre HOMOLOGAÇÃO: passar para produção segue
 * pela tela, com a trava de permissão e confirmação. Sem --confirm só mostra o antes→depois.
 *
 *   php artisan rb:configurar-nfse-cobranca 247 --cnae=6203-1/00 --lc116=1.05 --ctrib=010501 --aliquota=0.02
 */
class ConfigurarNfseCobrancaCommand extends Command
{
    protected $signature = 'rb:configurar-nfse-cobranca
                            {business : business_id da empresa de cobrança}
                            {--ibge=4218707 : código IBGE do município do prestador}
                            {--cnae= : CNAE do serviço}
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
        $ibge = preg_replace('/\D/', '', (string) $this->option('ibge'));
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

        $this->table(['campo', 'antes', 'depois'], array_map(
            fn (string $c) => [$c, $config === null ? '—' : (string) ($config->{$c} ?? ''), (string) ($novo[$c] ?? '')],
            array_keys($novo),
        ));

        if (! $this->option('confirm')) {
            $this->info('Antes→depois apenas. Nada foi gravado. Use --confirm para gravar.');

            return self::SUCCESS;
        }

        $config ??= new NfseProviderConfig;
        $config->forceFill(['business_id' => $biz] + $novo)->save();
        $this->info(sprintf('NFS-e da empresa %d configurada em homologação (config %d).', $biz, $config->id));

        return self::SUCCESS;
    }
}
