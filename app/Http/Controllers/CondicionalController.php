<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Services\ConsignacaoDaVenda;
use App\Domain\Devolucao\Services\VendaDoAcerto;
use App\Services\Loja\Condicional;
use App\Services\Loja\NotaDaCondicional;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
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
        private readonly NotaDaCondicional $notas,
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
        // UC-VLOJ-721: a peça que ficou é paga no balcão, onde o cartão é a forma mais comum.
        return ['dinheiro' => 'Dinheiro', 'pix' => 'PIX', 'cartao_credito' => 'Cartão de crédito', 'cartao_debito' => 'Cartão de débito',
            'prazo' => 'A prazo', 'credito' => 'Crédito do cliente'];
    }

    // UC-VLOJ-650 a 657 (chave `nota_da_condicional`): a nota acompanha a peça, sempre em rascunho. Só depois de a operação gravar, e
    // sem poder derrubá-la: falta de cadastro fiscal vira aviso na gaveta.

    public function store(Request $request): JsonResponse
    {
        return $this->comNota($request, parent::store($request), fn (array $r) => (int) $r['remessa']['id']);
    }

    public function cancelarRemessa(Request $request, int $remessa): JsonResponse
    {
        $biz = $this->empresa($request);
        $this->exigir('sell.delete');
        $this->remessaVisivel($biz, $remessa);
        $trava = $this->notas->travaDaSaida($biz, $remessa);

        return $trava !== null ? response()->json(['mensagem' => $trava], 422) : $this->comNota($request, parent::cancelarRemessa($request, $remessa), fn () => $remessa);
    }

    public function fecharAcerto(Request $request, int $remessa): JsonResponse
    {
        return $this->comNota($request, parent::fecharAcerto($request, $remessa), fn () => $remessa);
    }

    public function cancelarAcerto(Request $request, int $ocorrencia): JsonResponse
    {
        $biz = $this->empresa($request);
        $this->exigir('sell.delete');
        $remessa = (int) DB::table('devolucao_ocorrencias')->where('business_id', $biz)->where('id', $ocorrencia)->value('consignacao_remessa_id');
        $trava = $remessa === 0 ? null : $this->notas->travaDoAcerto($biz, $ocorrencia);
        if ($trava !== null) {
            $this->remessaVisivel($biz, $remessa);

            return response()->json(['mensagem' => $trava], 422);
        }

        return $this->comNota($request, parent::cancelarAcerto($request, $ocorrencia), fn () => $remessa);
    }

    /** "Preparar nota": a condicional que saiu antes da chave, ou a que faltava cadastro. */
    public function nota(Request $request, int $remessa): JsonResponse
    {
        $biz = $this->empresa($request);
        $this->exigir('sell.create');
        abort_unless($this->notas->ligada($biz), 404);
        $this->remessaVisivel($biz, $remessa);
        $this->notas->acompanhar($biz, $remessa, (int) auth()->id());

        return response()->json($this->notas->daCondicional($biz, $remessa));
    }

    /** @param  callable(array<string, mixed>): int  $remessa */
    private function comNota(Request $request, JsonResponse $resposta, callable $remessa): JsonResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        if ($resposta->isSuccessful() && $this->notas->ligada($biz)) {
            $this->notas->acompanhar($biz, $remessa((array) $resposta->getData(true)), (int) auth()->id());
        }

        return $resposta;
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
        ] + ($this->notas->ligada($businessId) ? ['notasVencendo' => fn () => $this->notas->vencendo($businessId, $this->lojasPermitidas($businessId))] : []);
    }

    /** @return list<int>|null nulo = todas */
    private function lojasPermitidas(int $businessId): ?array
    {
        $permitidas = auth()->user()->permitted_locations($businessId);

        return $permitidas === 'all' ? null : array_map('intval', (array) $permitidas);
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

        if ($this->notas->ligada($businessId)) {
            $detalhe['fiscal'] = $this->notas->daCondicional($businessId, $remessaId) + ['abrir' => (bool) auth()->user()->can('fiscal.nfe.view')];
        }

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
