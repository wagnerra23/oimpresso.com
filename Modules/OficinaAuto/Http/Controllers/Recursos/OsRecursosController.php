<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Recursos;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\Recursos\AcompanhamentoDaOs;
use Modules\OficinaAuto\Services\Recursos\CicloDaOs;
use Modules\OficinaAuto\Services\Recursos\CobrancaDaOs;
use Modules\OficinaAuto\Services\Recursos\EntregaDaOs;
use Modules\OficinaAuto\Services\Recursos\EstoqueDaOs;
use Modules\OficinaAuto\Services\Recursos\FichaDaOs;
use Modules\OficinaAuto\Services\Recursos\FrotaDaOficina;
use Modules\OficinaAuto\Services\Recursos\GarantiaDaOs;
use Modules\OficinaAuto\Services\Recursos\OrcamentoDaOs;
use Modules\OficinaAuto\Services\Recursos\OpcoesDaOficina;
use Modules\OficinaAuto\Services\Recursos\PecasDaOs;
use Modules\OficinaAuto\Services\Recursos\PlanosDeManutencao;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;
use Modules\OficinaAuto\Services\Recursos\TemposDaOs;
use Modules\OficinaAuto\Services\Recursos\UnidadesDaOficina;
use Modules\OficinaAuto\Services\Recursos\ValoresDaOs;
use Modules\OficinaAuto\Services\UmaPorVez;

/** Ações das funções por empresa sobre uma OS. */
class OsRecursosController extends RecursoController
{
    /** campo da ficha => [função que o liga, regra] */
    private const FICHA = [
        'objetos_deixados' => ['entrega', ['nullable', 'string', 'max:500']],
        'deixado_por' => ['entrega', ['nullable', 'string', 'max:120']],
        'retirado_por' => ['entrega', ['nullable', 'string', 'max:120']],
        'retirada_autorizada_por' => ['entrega', ['nullable', 'string', 'max:120']],
        'taxa_cartao_pct' => ['pecas', ['nullable', 'numeric', 'min:0', 'max:30']],
        'consultor_id' => ['equipe', ['nullable', 'integer']],
        'seguradora_id' => ['cobranca', ['nullable', 'integer']],
        'franquia' => ['cobranca', ['nullable', 'numeric', 'min:0', 'max:9999999']],
        'pedido_cliente' => ['frota', ['nullable', 'string', 'max:60']],
        'horimetro' => ['frota', ['nullable', 'numeric', 'min:0', 'max:9999999']],
        'socorro_local' => ['frota', ['nullable', 'string', 'max:255']],
        'socorro_km' => ['frota', ['nullable', 'numeric', 'min:0', 'max:99999']],
        'socorro_saida' => ['frota', ['nullable', 'date']],
        'socorro_chegada' => ['frota', ['nullable', 'date', 'after_or_equal:socorro_saida']],
    ];

    /** Tudo o que as funções ligadas sabem desta OS, numa leitura só. */
    public function resumo(ServiceOrder $order, RecursosDaOficina $recursos, FichaDaOs $ficha, ValoresDaOs $valores): JsonResponse
    {
        $this->authorize('view', $order);
        $on = array_flip($recursos->ligados((int) $order->business_id));
        abort_if($on === [], 404);
        $fichaDaOs = $ficha->os($order);
        $fichas = $ficha->itens($order)->pluck('ficha')->all();
        $andamento = isset($on['equipe']) ? app(TemposDaOs::class)->emAndamento((int) $order->business_id, (int) $order->id) : [];
        $eventos = $ficha->eventos((int) $order->business_id, ['service_order_id' => (int) $order->id])->where('tipo', '!=', 'estoque_baixado')->values();
        $dados = ['recursos' => array_keys($on), 'gerente' => $this->gerente(), 'fechada' => $order->itensFechados(), 'eu' => (int) auth()->id(), 've_valores' => $valores->podeVer(),
            'cliente_id' => $order->clienteDaCobranca(), 'andamento' => $andamento, 'padrao_garantia_dias' => (int) $recursos->ajuste((int) $order->business_id, 'garantia_dias'),
            'nomes' => app(OpcoesDaOficina::class)->nomesDaOs((int) $order->business_id, $fichaDaOs, $fichas, array_merge(array_column($andamento, 'user_id'), $eventos->pluck('user_id')->filter()->all())), 'versao' => app(CicloDaOs::class)->versao($order), 'ficha' => $fichaDaOs,
            'itens' => array_map(static fn (object $p): array => ['id' => (int) $p->item->id, 'ficha' => $p->ficha], $ficha->itens($order)->all()),
            'eventos' => $eventos->all()];
        isset($on['pecas']) && $dados += ['faltas' => $order->itensFechados() ? [] : app(EstoqueDaOs::class)->faltas($order), 'lucro' => $valores->podeVer() && $valores->veCusto() ? app(PecasDaOs::class)->lucro($order) : null];
        isset($on['garantia']) && $dados += ['garantias' => app(GarantiaDaOs::class)->daOs($order), 'retorno_de' => $order->garantia_de_id === null ? null : ['os' => (int) $order->garantia_de_id, 'tipo' => (string) $order->retrabalho_tipo]];
        isset($on['equipe']) && $dados['tempos'] = app(TemposDaOs::class)->previstoContraFeito((int) $order->business_id, (int) $order->id);
        isset($on['frota']) && $dados += ['planos' => app(PlanosDeManutencao::class)->doVeiculo((int) $order->business_id, (int) $order->vehicle_id), 'contestada' => in_array((int) $order->id, app(FrotaDaOficina::class)->contestadas((int) $order->business_id), true),
            'aprovacao' => app(FrotaDaOficina::class)->situacaoDaAprovacao($order), 'parada' => app(FrotaDaOficina::class)->parada($order)];
        isset($on['orcamento']) && $dados['recusados'] = app(OrcamentoDaOs::class)->recusados((int) $order->business_id, (int) $order->vehicle_id)->all();
        isset($on['entrega']) && $dados['falta_receber'] = $order->itensFechados() && $order->status !== 'cancelada' ? app(EntregaDaOs::class)->faltaReceber($order) : null;

        return response()->json($valores->filtrar(json_decode((string) json_encode($dados), true)));
    }

    public function ficha(Request $r, ServiceOrder $order, RecursosDaOficina $recursos, FichaDaOs $ficha): JsonResponse
    {
        $this->authorize('update', $order);
        $on = $recursos->ligados((int) $order->business_id);
        $campos = array_filter(self::FICHA, fn ($c) => in_array($c[0], $on, true));
        abort_if($campos === [], 404);
        $dados = $r->validate(array_map(fn ($c) => ['sometimes', ...$c[1]], $campos));
        foreach (['consultor_id' => 'users', 'seguradora_id' => 'contacts'] as $campo => $tabela) {
            if (! empty($dados[$campo]) && DB::table($tabela)->where('business_id', $order->business_id)->where('id', $dados[$campo])->doesntExist()) {
                throw new RegraDaOficina('Pessoa ou empresa não encontrada.');
            }
        }
        if ($order->itensFechados() && array_intersect_key($dados, array_flip(['seguradora_id', 'franquia', 'pedido_cliente'])) !== []) {
            throw new RegraDaOficina('Esta OS já foi cobrada: seguradora, franquia e pedido não mudam mais.');
        }
        $dados === [] ?: $ficha->salvarOs($order, $dados);
        $passa = (float) ($dados['franquia'] ?? 0) > (float) $order->total_items;

        return $this->ok($passa ? 'Dados salvos. A franquia está maior que o total desta OS: assim ela não conclui.' : 'Dados salvos.');
    }

    // ---- controle ----

    public function reabrir(Request $r, ServiceOrder $order, CicloDaOs $ciclo): JsonResponse
    {
        $this->authorize('update', $order);
        $this->exigirGerente();
        $ciclo->reabrir($order, $r->validate(['motivo' => ['required', 'string', 'max:255']])['motivo']);

        return $this->ok('OS reaberta. A cobrança foi cancelada e as peças voltaram ao estoque.');
    }

    public function encerrar(Request $r, ServiceOrder $order, CicloDaOs $ciclo): JsonResponse
    {
        $this->authorize('update', $order);
        $d = $r->validate(['motivo' => ['required', 'string', 'max:255'], 'itens' => ['array'], 'itens.*' => ['integer'], 'diagnostico' => ['nullable', 'array'],
            'diagnostico.descricao' => ['required_with:diagnostico', 'string', 'max:255'], 'diagnostico.valor' => ['required_with:diagnostico', 'numeric', 'min:0.01', 'max:9999999']]);
        $ciclo->encerrar($order, $d['motivo'], array_map(static fn ($id): int => (int) $id, $d['itens'] ?? []),
            isset($d['diagnostico']) ? ['descricao' => $d['diagnostico']['descricao'], 'valor' => (float) $d['diagnostico']['valor']] : null);

        return $this->ok('OS encerrada e cobrada só pelo que foi feito.');
    }

    // ---- orcamento ----

    public function lancarServico(Request $r, ServiceOrder $order, OrcamentoDaOs $orcamento): JsonResponse
    {
        $this->abertaParaMexer($order);

        $id = (int) $r->validate(['servico_id' => ['required', 'integer']])['servico_id'];

        return $this->mudando($order, 'Serviço lançado.', fn () => ['itens' => $orcamento->lancarServico($order, $id)]);
    }

    public function aprovar(Request $r, ServiceOrder $order, OrcamentoDaOs $orcamento): JsonResponse
    {
        $this->authorize('update', $order);
        $orcamento->aprovar($order, $r->validate(['nome' => ['required', 'string', 'max:120'], 'meio' => ['required', 'in:balcao,telefone,mensagem,email'],
            'contact_id' => ['nullable', 'integer'], 'itens' => ['nullable', 'array'], 'itens.*' => ['integer'], 'ciencia' => ['nullable', 'string', 'max:120']]));

        return $this->ok('Aprovação registrada.');
    }

    public function relancar(ServiceOrder $order, int $recusado, OrcamentoDaOs $orcamento): JsonResponse
    {
        $this->abertaParaMexer($order);

        return $this->mudando($order, 'Serviço de volta ao orçamento.', fn () => ['item' => $orcamento->relancar($order, $recusado)]);
    }

    public function desconto(Request $r, ServiceOrder $order, OrcamentoDaOs $orcamento): JsonResponse
    {
        $this->abertaParaMexer($order);
        $d = $r->validate(['valor' => ['required', 'numeric', 'min:0', 'max:9999999'], 'motivo' => ['required', 'string', 'max:255']]);

        return $this->mudando($order, 'Desconto aplicado.', fn () => ['total' => $orcamento->desconto($order, (float) $d['valor'], $d['motivo'], $this->gerente())]);
    }

    public function consumo(ServiceOrder $order, OrcamentoDaOs $orcamento): JsonResponse
    {
        $this->abertaParaMexer($order);

        return $this->mudando($order, 'Material de consumo calculado.', fn () => ['valor' => $orcamento->consumo($order)]);
    }

    // ---- pecas ----

    public function separar(ServiceOrder $order, EstoqueDaOs $estoque): JsonResponse
    {
        $this->abertaParaMexer($order);

        $faltas = $estoque->separar($order);
        $semCadastro = $order->items()->where('tipo', ServiceOrderItem::TIPO_PECA)->whereNull('product_id')->orderBy('id')->pluck('descricao')->all();

        $avisos = [];
        if ($faltas !== []) {
            $avisos[] = 'Sem saldo no estoque: '.implode(', ', array_map(static fn (array $f): string => $f['descricao'].' (faltam '.rtrim(rtrim(number_format($f['faltou'], 3, ',', '.'), '0'), ',').')', $faltas)).'.';
        }
        if ($semCadastro !== []) {
            $avisos[] = 'Ficou de fora, por não estar ligada ao cadastro: '.implode(', ', $semCadastro).'. Edite o item e escolha a peça.';
        }
        $separou = $estoque->porCobrar($order)->contains(fn ($p) => (float) $p->ficha->reservado_qtd > 0);

        return $this->ok(! $separou ? 'Nenhuma peça separada.' : ($faltas === [] ? 'Peças separadas.' : 'Peças separadas em parte.'),
            ['faltas' => $faltas, 'aviso' => $avisos === [] ? null : implode(' ', $avisos)]);
    }

    public function cotar(Request $r, ServiceOrder $order, PecasDaOs $pecas): JsonResponse
    {
        $this->authorize('update', $order);
        abort_unless(auth()->user()->can('superadmin') || auth()->user()->can('purchase.create'), 403);
        $d = $r->validate(['itens' => ['required', 'array'], 'itens.*' => ['integer'], 'fornecedores' => ['required', 'array'], 'fornecedores.*' => ['integer']]);
        try {
            $id = $pecas->cotar($order, array_map(static fn ($id): int => (int) $id, $d['itens']), $d['fornecedores'], (int) auth()->id());
        } catch (\InvalidArgumentException $e) {
            throw new RegraDaOficina($e->getMessage());
        }

        return $this->ok('Cotação aberta em Compras.', ['cotacao' => $id]);
    }

    // ---- entrega ----

    public function liberarEntrega(Request $r, ServiceOrder $order, EntregaDaOs $entrega): JsonResponse
    {
        $this->authorize('update', $order);
        $this->exigirGerente();
        $entrega->liberar($order, $r->validate(['motivo' => ['required', 'string', 'max:255']])['motivo']);

        return $this->ok('Entrega liberada.');
    }

    public function qualidade(Request $r, ServiceOrder $order, EntregaDaOs $entrega): JsonResponse
    {
        $this->authorize('update', $order);
        $d = $r->validate(['aprovada' => ['required', 'boolean'], 'obs' => ['nullable', 'string', 'max:500']]);
        $entrega->qualidade($order, (bool) $d['aprovada'], $d['obs'] ?? null);

        return $this->ok('Conferência registrada.');
    }

    public function testeDeRua(Request $r, ServiceOrder $order, EntregaDaOs $entrega): JsonResponse
    {
        $this->authorize('update', $order);
        $d = $r->validate(['km_saida' => ['required', 'integer', 'min:0'], 'km_volta' => ['required', 'integer', 'min:0'], 'obs' => ['nullable', 'string', 'max:500']]);
        $entrega->testeDeRua($order, (int) $d['km_saida'], (int) $d['km_volta'], $d['obs'] ?? null);

        return $this->ok('Teste de rua registrado.');
    }

    public function ocorrencia(Request $r, ServiceOrder $order, EntregaDaOs $entrega): JsonResponse
    {
        $this->authorize('update', $order);
        $d = $r->validate(['tipo' => ['required', 'in:dano,objeto'], 'descricao' => ['required', 'string', 'max:1000'],
            'fotos_entrada' => ['array'], 'fotos_entrada.*' => ['integer'], 'fotos_saida' => ['array'], 'fotos_saida.*' => ['integer']]);

        return $this->ok('Ocorrência registrada.', ['id' => $entrega->ocorrencia($order, $d['tipo'], $d['descricao'],
            array_map(static fn ($id): int => (int) $id, $d['fotos_entrada'] ?? []), array_map(static fn ($id): int => (int) $id, $d['fotos_saida'] ?? []))]);
    }

    public function avisarPronto(ServiceOrder $order, EntregaDaOs $entrega): JsonResponse
    {
        $this->authorize('update', $order);

        return $this->ok($entrega->avisarPronto($order));
    }

    // ---- garantia ----

    public function retorno(Request $r, ServiceOrder $order, GarantiaDaOs $garantia): JsonResponse
    {
        $this->authorize('update', $order);
        $this->exigir('service_order.create');
        $d = $r->validate(['itens' => ['required', 'array'], 'itens.*' => ['integer'], 'tipo' => ['required', 'in:garantia,cobravel'],
            'motivo' => ['required', 'string', 'max:255'], 'confirma_vencida' => ['boolean']]);

        $novo = $garantia->abrirRetorno($order, array_map(static fn ($id): int => (int) $id, $d['itens']), $d['tipo'], $d['motivo'], (bool) ($d['confirma_vencida'] ?? false));

        return $this->ok("Retorno aberto na OS #{$novo}.", ['os' => $novo]);
    }

    // ---- cobranca ----

    public function etapa(Request $r, ServiceOrder $order, CobrancaDaOs $cobranca): JsonResponse
    {
        $this->authorize('update', $order);
        $d = $r->validate(['itens' => ['required', 'array'], 'itens.*' => ['integer']]);
        $venda = $cobranca->etapa($order, array_map(static fn ($id): int => (int) $id, $d['itens']), (int) auth()->id());

        return $this->ok('Etapa cobrada.', ['venda' => (int) $venda->id, 'total' => (float) $venda->final_total]);
    }

    public function complemento(Request $r, ServiceOrder $order, CobrancaDaOs $cobranca): JsonResponse
    {
        $this->authorize('update', $order);
        $d = $r->validate(['descricao' => ['required', 'string', 'max:190'], 'valor' => ['required', 'numeric', 'min:0.01', 'max:9999999']]);

        return $this->ok('Complemento cobrado da seguradora.', ['venda' => (int) $cobranca->complemento($order, $d['descricao'], (float) $d['valor'], (int) auth()->id())->id]);
    }

    public function glosa(Request $r, ServiceOrder $order, CobrancaDaOs $cobranca): JsonResponse
    {
        $this->authorize('update', $order);
        $this->exigirGerente();
        $d = $r->validate(['valor' => ['required', 'numeric', 'min:0.01'], 'quem_paga' => ['required', 'in:cliente,oficina'], 'motivo' => ['required', 'string', 'max:255']]);
        $cobranca->glosa($order, (float) $d['valor'], $d['quem_paga'], $d['motivo'], (int) auth()->id());

        return $this->ok('Glosa registrada.');
    }

    // ---- frota ----

    public function contestar(Request $r, ServiceOrder $order, FrotaDaOficina $frota): JsonResponse
    {
        $this->authorize('update', $order);
        $d = $r->validate(['motivo' => ['required', 'string', 'max:500'], 'quem' => ['required', 'string', 'max:120']]);
        $frota->contestar($order, $d['motivo'], $d['quem']);

        return $this->ok('Contestação registrada. A OS fica fora da fatura até ser resolvida.');
    }

    public function resolverContestacao(Request $r, ServiceOrder $order, FrotaDaOficina $frota): JsonResponse
    {
        $this->authorize('update', $order);
        $frota->resolverContestacao($order, $r->validate(['resposta' => ['required', 'string', 'max:500']])['resposta']);

        return $this->ok('Contestação resolvida.');
    }

    public function planoFeito(ServiceOrder $order, int $plano, PlanosDeManutencao $planos): JsonResponse
    {
        $this->authorize('update', $order);
        $planos->feito($order, $plano);

        return $this->ok('Manutenção registrada no plano.');
    }

    // ---- unidades e acompanhamento ----

    public function unidade(Request $r, ServiceOrder $order, UnidadesDaOficina $unidades): JsonResponse
    {
        $this->authorize('update', $order);
        $unidades->mudar($order, (int) $r->validate(['location_id' => ['required', 'integer']])['location_id']);

        return $this->ok('Unidade alterada.');
    }

    public function link(ServiceOrder $order, AcompanhamentoDaOs $acompanhamento): JsonResponse
    {
        $this->authorize('view', $order);

        return response()->json(['url' => $acompanhamento->link($order), 'conversas' => $acompanhamento->conversas($order)]);
    }

    public function conversa(Request $r, ServiceOrder $order, AcompanhamentoDaOs $acompanhamento): JsonResponse
    {
        $this->authorize('update', $order);
        $acompanhamento->prenderConversa($order, (int) $r->validate(['conversa_id' => ['required', 'integer']])['conversa_id']);

        return $this->ok('Conversa ligada à OS.');
    }

    /**
     * Mudança no orçamento: o que entrar a mais depois do sim do cliente pede novo sim (UC-OBD-17), igual à tela de itens.
     *
     * @param callable(): array<string,mixed> $mudanca
     */
    private function mudando(ServiceOrder $order, string $msg, callable $mudanca): JsonResponse
    {
        $aprovacao = app(\Modules\OficinaAuto\Services\AprovacaoDosItens::class);

        return $this->ok($msg, UmaPorVez::comAbertaTravada($order, function () use ($aprovacao, $order, $mudanca): array {
            $aprovacao->antesDeMudar($order);

            return $mudanca() + ['precisa_nova_aprovacao' => $aprovacao->depoisDeMudar($order)];
        }));
    }

    private function abertaParaMexer(ServiceOrder $order): void
    {
        $this->authorize('update', $order);
        abort_if($order->itensFechados(), 422, 'Esta OS já foi concluída ou cancelada.');
    }
}
