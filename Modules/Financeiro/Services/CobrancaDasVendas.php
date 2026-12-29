<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contracts\Financeiro\CobrancaDasVendas as Contrato;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Financeiro\Models\Titulo;

/**
 * O que a folha de uma OS (oficina ou reparo) mostra sobre a cobrança que ela gerou: situação, valor e o
 * endereço do título na Visão unificada. Só leitura: quem cria venda e título são os observers da OS e
 * da venda. Quem não vê contas a receber recebe "restrita", sem número nem valor.
 */
final class CobrancaDasVendas implements Contrato
{
    /**
     * @param  iterable<int|string|null>  $vendas
     * @return array{situacao:string, titulo?:string, valor?:float, aberto?:float, vencimento?:string, href?:string}
     */
    public function das(?Authorizable $usuario, int $businessId, iterable $vendas): array
    {
        $ids = collect($vendas)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($ids === []) {
            return ['situacao' => 'sem_venda'];
        }

        // `business_id` explícito: o escopo do model não vale para superadmin (ADR 0093).
        // `legacy_id` nulo: no título importado do sistema antigo o `origem_id` é a linha do arquivo, não a
        // venda, e coincide com o id de uma venda de outro cliente (US-FIN-092).
        $titulos = Titulo::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->where('origem', 'venda')
            ->whereIn('origem_id', $ids)
            ->whereNull('legacy_id')
            ->where('status', '!=', 'cancelado')
            ->orderBy('id')
            ->get(['id', 'numero', 'status', 'valor_total', 'valor_aberto', 'vencimento']);

        if ($titulos->isEmpty()) {
            return ['situacao' => 'sem_titulo'];
        }
        if (! in_array('receber', Titulo::tiposVisiveisPara($usuario), true)) {
            return ['situacao' => 'restrita'];
        }

        $valor = round((float) $titulos->sum('valor_total'), 2);
        $aberto = round((float) $titulos->sum('valor_aberto'), 2);
        /** @var Titulo $alvo o primeiro ainda em aberto; sem nenhum, o primeiro */
        $alvo = $titulos->first(fn (Titulo $t) => $t->status !== 'quitado') ?? $titulos->first();

        return [
            'situacao' => $valor <= 0 ? 'sem_valor' : ($aberto <= 0 ? 'paga' : 'aberta'),
            'titulo' => (string) $alvo->numero,
            'valor' => $valor,
            'aberto' => $aberto,
            // do mesmo título do link: o primeiro em aberto, ou o primeiro quando todos foram quitados
            'vencimento' => $alvo->vencimento->format('d/m/Y'),
            'href' => $this->endereco($alvo),
        ];
    }

    /**
     * Mesmo endereço que a ficha da Jana usa. A lista abre no mês corrente, então título que vence em
     * outro mês leva o próprio vencimento como intervalo (senão o link abriria uma lista vazia).
     */
    private function endereco(Titulo $t): string
    {
        $filtros = ['lente' => 'receber', 'busca' => (string) $t->numero];
        if (! $t->vencimento->isSameMonth(now())) {
            $dia = $t->vencimento->toDateString();
            $filtros += ['data_inicio' => $dia, 'data_fim' => $dia];
        }

        return '/financeiro/unificado?' . http_build_query($filtros);
    }
}
