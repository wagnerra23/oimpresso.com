<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Services\ConsignacaoDaVenda;
use App\Domain\Devolucao\Services\VendaDoAcerto;
use App\Services\Loja\Condicional;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vendas › Condicionais (UC-VLOJ-100 a 115): o cliente leva peças para provar em casa, com prazo; o que volta entra no
 * estoque e o que fica vira venda.
 *
 * É a tela da consignação para outro tipo de remessa: rotas em /vendas/condicionais, chave `condicional` da empresa
 * (desligada: 404) e textos de cliente. Só acrescenta prazo, vencidas, vendedora, lembrete e comprovante.
 * Tier 0: a empresa vem da sessão; condicional de outra empresa, de outro tipo ou de loja não permitida → 404.
 */
class CondicionalController extends ConsignacaoController
{
    private const VENCIDAS = 'vencidas';

    public function __construct(
        ConsignacaoDaVenda $consignacao,
        VendaDoAcerto $venda,
        private readonly Condicional $condicional,
    ) {
        parent::__construct($consignacao, $venda);
    }

    protected function tipo(): string
    {
        return ConsignacaoRemessa::TIPO_CONDICIONAL;
    }

    protected function ligada(int $businessId): bool
    {
        return $this->condicional->ligada($businessId);
    }

    protected function formas(): array
    {
        return array_merge(self::FORMAS, ['credito' => 'Crédito do cliente']);
    }

    /** Comprovante para o cliente assinar: ?papel=80 (bobina) ou a4 (padrão). */
    public function comprovante(Request $request, int $remessa): View
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.view');
        $this->remessaVisivel($businessId, $remessa);
        $detalhe = $this->detalhe($businessId, $remessa);
        if ($detalhe === null) {
            abort(404);
        }
        $r = $detalhe['remessa'];
        $cliente = DB::table('contacts')->where('business_id', $businessId)->where('id', $r['contact_id'])
            ->first(['name', 'mobile', 'cpf_cnpj']);

        return view('vendas.condicional_comprovante', [
            'papel' => $request->query('papel') === '80' ? '80' : 'a4',
            'empresa' => (string) DB::table('business')->where('id', $businessId)->value('name'),
            'loja' => DB::table('business_locations')->where('business_id', $businessId)->where('id', $r['location_id'])
                ->first(['name', 'landmark', 'city', 'state', 'mobile']),
            'cliente' => $cliente,
            'condicional' => $r,
            'itens' => $detalhe['itens'],
            'total' => round(array_sum(array_map(fn (array $i) => $i['saiu'] * $i['preco'], $detalhe['itens'])), 2),
        ]);
    }

    protected function estados(): array
    {
        return [...parent::estados(), self::VENCIDAS];
    }

    protected function extrasDaLista(int $businessId): array
    {
        return [
            'tipo' => ConsignacaoRemessa::TIPO_CONDICIONAL,
            'vencidas' => fn () => $this->vencidas($this->base($businessId))->count(),
            'vendedoras' => fn () => collect($this->condicional->vendedoras($businessId))
                ->map(fn (string $nome, int $id) => ['id' => $id, 'nome' => $nome])->values()->all(),
            'prazo_padrao' => Carbon::today()->addDays($this->condicional->prazoPadrao($businessId))->toDateString(),
            'hoje' => Carbon::today()->toDateString(),
        ];
    }

    protected function extrasDoAcerto(): array
    {
        return ['tipo' => ConsignacaoRemessa::TIPO_CONDICIONAL];
    }

    /** "Vencidas" logo depois de "Abertas": é a aba de quem vai ligar cobrando. */
    protected function abas(int $businessId): array
    {
        $abas = parent::abas($businessId);
        array_splice($abas, 1, 0, [['estado' => self::VENCIDAS, 'rotulo' => 'Vencidas', 'n' => $this->vencidas($this->base($businessId))->count()]]);

        return $abas;
    }

    protected function filtrarEstado(Builder $query, string $estado): void
    {
        $estado === self::VENCIDAS ? $this->vencidas($query) : parent::filtrarEstado($query, $estado);
    }

    protected function ordenar(Builder $query, string $estado): Builder
    {
        return $estado === self::VENCIDAS ? $query->orderBy('r.devolver_ate')->orderBy('r.id') : parent::ordenar($query, $estado);
    }

    protected function extrasDaLinha(object $r): array
    {
        return ['devolver_ate' => $r->devolver_ate, 'vencida' => $this->vencida($r->estado, $r->devolver_ate)];
    }

    /** Nome e tamanho/cor separados: o comprovante tem uma coluna para cada. */
    protected function extrasDoItem(object $i): array
    {
        return ['nome' => (string) $i->name, 'grade' => $i->type === 'variable' && $i->variacao !== 'DUMMY' ? (string) $i->variacao : null];
    }

    protected function regrasDaSaida(): array
    {
        return [
            'devolver_ate' => ['required', 'date_format:Y-m-d'],
            'vendedora_id' => ['nullable', 'integer'],
        ];
    }

    protected function precosDeHoje(int $businessId, int $localId, array $variacoes, int $contatoId): array
    {
        return $variacoes === [] ? [] : $this->condicional->precos($businessId, $localId, $variacoes, $contatoId);
    }

    protected function detalhe(int $businessId, int $remessaId): ?array
    {
        $detalhe = parent::detalhe($businessId, $remessaId);
        if ($detalhe === null) {
            return null;
        }
        $extra = DB::table('consignacao_remessas as r')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'r.contact_id')->where('c.business_id', '=', $businessId))
            ->where('r.business_id', $businessId)->where('r.id', $remessaId)
            ->leftJoin('business as b', 'b.id', '=', 'r.business_id')
            ->first(['r.devolver_ate', 'r.vendedora_id', 'c.mobile', 'c.name', 'b.name as empresa']);
        $r = $detalhe['remessa'];
        $detalhe['remessa'] += [
            'devolver_ate' => $extra->devolver_ate,
            'vencida' => $this->vencida($r['estado'], $extra->devolver_ate),
            'vendedora' => $extra->vendedora_id === null ? null : $this->nomeDaVendedora($businessId, (int) $extra->vendedora_id),
            'celular' => $extra->mobile,
            'lembrete' => $r['estado'] === ConsignacaoRemessa::ESTADO_ABERTA
                ? $this->condicional->lembrete((string) ($extra->name ?: $r['revendedor']), (string) $extra->empresa, $r['numero'], $extra->devolver_ate, $detalhe['itens'])
                : null,
        ];

        return $detalhe;
    }

    private function nomeDaVendedora(int $businessId, int $id): ?string
    {
        $u = DB::table('users')->where('business_id', $businessId)->where('id', $id)->first(['first_name', 'last_name']);

        return $u === null ? null : trim($u->first_name.' '.$u->last_name);
    }

    private function vencidas(Builder $query): Builder
    {
        return $query->where('r.estado', ConsignacaoRemessa::ESTADO_ABERTA)->where('r.devolver_ate', '<', Carbon::today()->toDateString());
    }

    private function vencida(string $estado, ?string $devolverAte): bool
    {
        return $estado === ConsignacaoRemessa::ESTADO_ABERTA && $devolverAte !== null && $devolverAte < Carbon::today()->toDateString();
    }
}
