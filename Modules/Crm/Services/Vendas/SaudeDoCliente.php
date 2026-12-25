<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Officeimpresso\Services\SituacaoPagamento;

/**
 * Saúde do cliente num sinal só (US-CRM-111): uso, chamados e pagamento da empresa que ele tem no sistema.
 *
 * Cruza empresas de propósito e por isso só a operadora lê (EmpresaOperadora), e só a empresa ligada à
 * implantação. Devolve contagem e datas: nenhum valor, cliente, venda ou texto de chamado sai daqui.
 */
final class SaudeDoCliente
{
    public const NIVEIS = ['bem' => 'Vai bem', 'atencao' => 'Pede atenção', 'risco' => 'Em risco', 'sem_dados' => 'Sem dados'];

    /**
     * @return array{nivel: string, motivos: list<string>, primeiro_uso: string|null, ultimo_uso: string|null, vendas_30: int, vendas_30_antes: int, chamados_abertos: int, pagamento: string}
     */
    public function de(int $operadora, ?int $empresaId, ?Carbon $hoje = null): array
    {
        EmpresaOperadora::exigir($operadora);
        $hoje ??= now();
        if ($empresaId === null) {
            return ['nivel' => 'sem_dados', 'motivos' => ['A implantação não está ligada à empresa do cliente'], 'primeiro_uso' => null, 'ultimo_uso' => null, 'vendas_30' => 0, 'vendas_30_antes' => 0, 'chamados_abertos' => 0, 'pagamento' => 'sem_vinculo'];
        }
        $feitas = fn () => self::lancadasAqui($empresaId);
        $ultimo = $feitas()->max('created_at');
        $primeiro = $feitas()->min('created_at');
        $agora30 = $feitas()->where('created_at', '>=', $hoje->copy()->subDays(30))->count();
        $antes30 = $feitas()->whereBetween('created_at', [$hoje->copy()->subDays(60), $hoje->copy()->subDays(30)])->count();
        $chamados = DB::table('voz_sinais')->where('business_id', $empresaId)->where('status', '!=', 'closed')->where('created_at', '>=', $hoje->copy()->subDays(60))->count();
        $pagamento = class_exists(SituacaoPagamento::class) ? (app(SituacaoPagamento::class)->paraEmpresas([$empresaId])[$empresaId] ?? 'sem_vinculo') : 'sem_vinculo';

        $risco = [];
        $atencao = [];
        $parado = $ultimo === null ? null : (int) Carbon::parse($ultimo)->diffInDays($hoje, true);
        if ($parado === null) {
            $risco[] = 'Nunca usou';
        } elseif ($parado >= 14) {
            $risco[] = "Não usa há {$parado} dias";
        } elseif ($parado >= 5) {
            $atencao[] = "Não usa há {$parado} dias";
        }
        if ($antes30 >= 10 && $agora30 < $antes30 * 0.5) {
            $risco[] = 'O uso caiu mais da metade no último mês';
        }
        if ($chamados >= 5) {
            $risco[] = "{$chamados} chamados em aberto";
        } elseif ($chamados >= 2) {
            $atencao[] = "{$chamados} chamados em aberto";
        }
        if ($pagamento === 'em_atraso') {
            $atencao[] = 'Mensalidade em atraso';
        }
        if (count($atencao) >= 2 && $risco === []) {
            $risco = $atencao; // dois sinais fracos juntos são um forte
            $atencao = [];
        }

        return ['nivel' => $risco !== [] ? 'risco' : ($atencao !== [] ? 'atencao' : 'bem'), 'motivos' => [...$risco, ...$atencao], 'primeiro_uso' => $primeiro !== null ? Carbon::parse($primeiro)->toDateString() : null,
            'ultimo_uso' => $ultimo !== null ? Carbon::parse($ultimo)->toDateString() : null, 'vendas_30' => $agora30, 'vendas_30_antes' => $antes30, 'chamados_abertos' => $chamados, 'pagamento' => $pagamento];
    }

    /** O que a empresa lançou no sistema, sem o que veio da carga do programa instalado (a carga guarda o código antigo em `ref_no`). */
    public static function lancadasAqui(int $empresaId): \Illuminate\Database\Query\Builder
    {
        return DB::table('transactions')->where('business_id', $empresaId)->whereIn('type', ['sell', 'purchase', 'expense'])->where(fn ($q) => $q->whereNull('ref_no')->orWhere('ref_no', 'not regexp', '^[0-9]+$'));
    }

    /**
     * Todo dia: cliente em risco vira um contato para o responsável, uma vez por episódio.
     *
     * @return int quantos avisos novos
     */
    public function avisar(int $operadora, ImplantacaoService $implantacao): int
    {
        $novos = 0;
        foreach (DB::table('crm_implantacoes')->where('business_id', $operadora)->whereNotNull('entrou_em_uso')->whereNotNull('empresa_id')->where('situacao', '!=', 'cancelada')->get() as $i) {
            $s = $this->de($operadora, (int) $i->empresa_id);
            if ($s['nivel'] !== 'risco' || DB::table('crm_implantacao_registros')->where('implantacao_id', $i->id)->where('titulo', 'Cliente em risco')->where(fn ($q) => $q->whereNull('feito_em')->orWhere('feito_em', '>=', now()->subDays(14)))->exists()) {
                continue;
            }
            $implantacao->registrar($operadora, (int) $i->id, 'contato', 'Cliente em risco', ['texto' => implode('. ', $s['motivos']).'.', 'data' => DiasUteis::proximo(today()->addDay()), 'responsavel_id' => (int) $i->responsavel_id, 'dados' => ['risco' => true]], null);
            $novos++;
        }

        return $novos;
    }
}
