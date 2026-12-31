<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Database\Seeders\NfeIcmsUfSeeder;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Support\ArquivoFiscal;

/**
 * Saída do Espírito Santo gravada a 7%, que é 12% (R-NFE-021). Sem opção, só conta: empresas do ES com a linha errada e notas
 * autorizadas que saíram com ela; à parte, as empresas de fora que compram de lá, porque a mesma linha entra na diferença de
 * ICMS da compra (`DifalDaCompra`) quando a nota do fornecedor não traz a alíquota. `--gravar` acerta só o que veio da nossa tabela e ninguém mexeu; `--desfazer` volta ao que estava.
 */
class IcmsDoEspiritoSantoCommand extends Command
{
    /** Marca de quem este comando mudou: é por ela que o desfazer acha as linhas. */
    public const MARCA = 'Lei 7.000/2001 do ES, art. 20, II, "a" (estava 7%, corrigida pelo sistema)';

    protected $signature = 'fiscal:icms-do-es {--gravar : passa para 12% as linhas de 7%} {--desfazer : volta para 7% só o que o --gravar mudou}';

    protected $description = 'Conta as empresas do ES com 7% na venda para outro estado e as notas que saíram assim';

    public function handle(): int
    {
        if ($this->option('desfazer')) {
            $n = DB::table('nfe_icms_uf')->where('uf_origem', 'ES')->where('fonte', self::MARCA)
                ->update(['aliquota_interestadual' => 0.07, 'fonte' => NfeIcmsUfSeeder::FONTE, 'updated_at' => now()]);
            $this->info("Desfeito: {$n} linha(s) voltaram para 7%.");

            return self::SUCCESS;
        }

        $empresas = $this->erradas()->selectRaw('business_id, COUNT(*) as linhas')->groupBy('business_id')->pluck('linhas', 'business_id');
        // Toda empresa recebe a tabela dos 27 estados: a linha só pesa em quem emite a partir do ES.
        $doEs = DB::table('business_locations')->whereIn('business_id', $empresas->keys())->whereNull('deleted_at')
            ->whereIn(DB::raw('UPPER(TRIM(state))'), ['ES', 'ESPIRITO SANTO', 'ESPÍRITO SANTO'])->distinct()->pluck('business_id')->all();
        $notas = $this->notas();

        $this->info($empresas->count() . ' empresa(s) com a linha de 7% gravada, ' . count($doEs) . ' com loja no Espírito Santo.');
        $this->info(array_sum($notas) . ' nota(s) autorizada(s) do Espírito Santo com 7%.');
        $this->table(['Empresa', 'Loja no ES', 'Linhas a 7%', 'Notas a 7%'], collect($doEs)->merge(array_keys($notas))->unique()->sort()
            ->map(fn ($b) => [(int) $b, in_array($b, $doEs) ? 'sim' : 'não', (int) ($empresas[$b] ?? 0), $notas[$b] ?? 0])->values()->all());

        $compras = $this->compras(array_diff($empresas->keys()->all(), $doEs));
        $this->info(count($compras) . ' empresa(s) de fora do Espírito Santo com nota de compra vinda de lá: na diferença de ICMS da compra, a linha passa de 7% para 12%.');
        if ($compras !== []) {
            $this->table(['Empresa', 'Compras do ES', 'Sem a alíquota na nota (muda a conta)', 'Diferença de ICMS na compra'], array_map(
                fn (int $b, array $c) => [$b, $c['notas'], $c['sem_aliquota'], FuncoesDoFiscal::ligada($b, 'difal_compra') ? 'ligada' : 'desligada'], array_keys($compras), $compras));
        }

        if (! $this->option('gravar') || $empresas->isEmpty()) {
            return self::SUCCESS;
        }
        if ($compras !== []) {
            $this->warn('Isto muda também as empresas de fora do Espírito Santo da segunda lista.');
        }
        if (! $this->confirm('Passar para 12% ' . $empresas->sum() . ' linha(s) de ' . $empresas->count() . ' empresa(s)? As notas já autorizadas não mudam.')) {
            return self::SUCCESS;
        }
        $n = $this->erradas()->update(['aliquota_interestadual' => 0.12, 'fonte' => self::MARCA, 'updated_at' => now()]);
        $this->info("Gravado em {$n} linha(s). Para desfazer: php artisan fiscal:icms-do-es --desfazer");

        return self::SUCCESS;
    }

    /** Só a linha que nasceu da nossa tabela: a que alguém escreveu, com outra fonte, fica como está. */
    private function erradas(): Builder
    {
        return DB::table('nfe_icms_uf')->where('uf_origem', 'ES')->where('aliquota_interestadual', 0.07)->where('fonte', NfeIcmsUfSeeder::FONTE);
    }

    /** @return array<int,int> empresa => notas autorizadas de saída do ES (chave 32) com item a 7% */
    private function notas(): array
    {
        $total = [];
        DB::table('nfe_emissoes')->whereNull('deleted_at')->where('status', 'autorizada')->where('modelo', '55')->where('chave_44', 'like', '32%')
            ->orderBy('id')->select(['id', 'business_id', 'xml_path'])->chunkById(200, function ($notas) use (&$total) {
                foreach ($notas as $n) {
                    $xml = (string) $n->xml_path === '' ? '' : (string) ArquivoFiscal::ler((string) $n->xml_path);
                    if (preg_match('#<CFOP>6#', $xml) === 1 && preg_match('#<(pICMS|pICMSInter)>7(\.0+)?</#', $xml) === 1) {
                        $total[(int) $n->business_id] = ($total[(int) $n->business_id] ?? 0) + 1;
                    }
                }
            });

        return $total;
    }

    /**
     * Compras vindas do ES (chave 32) por empresa de fora. Com a alíquota no item, a conta usa a da nota; sem ela
     * (fornecedor do Simples), usa a da tabela, que é a que este comando muda.
     *
     * @param array<int,int|string> $empresas
     * @return array<int,array{notas:int,sem_aliquota:int}>
     */
    private function compras(array $empresas): array
    {
        $total = [];
        DB::table('nfe_dfe_recebidos')->whereIn('business_id', $empresas)->where('chave_44', 'like', '32%')
            ->orderBy('id')->select(['id', 'business_id', 'xml_path'])->chunkById(200, function ($notas) use (&$total) {
                foreach ($notas as $n) {
                    $b = (int) $n->business_id;
                    $total[$b] ??= ['notas' => 0, 'sem_aliquota' => 0];
                    $total[$b]['notas']++;
                    $xml = (string) $n->xml_path === '' ? '' : (string) ArquivoFiscal::ler((string) $n->xml_path);
                    $itens = preg_match_all('#<det [^>]*>.*?</det>#s', $xml, $m) ? $m[0] : [];
                    $total[$b]['sem_aliquota'] += (int) (array_filter($itens, fn (string $i): bool => preg_match('#<pICMS>0*[1-9]#', $i) !== 1) !== []);
                }
            });

        return $total;
    }
}
