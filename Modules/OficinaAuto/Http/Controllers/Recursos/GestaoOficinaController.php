<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Recursos;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\OficinaAuto\Entities\Agendamento;
use Modules\OficinaAuto\Services\Recursos\AcompanhamentoDaOs;
use Modules\OficinaAuto\Services\Recursos\AvisosDaAbertura;
use Modules\OficinaAuto\Services\Recursos\ComissaoDoMecanico;
use Modules\OficinaAuto\Services\Recursos\EntregaDaOs;
use Modules\OficinaAuto\Services\Recursos\EquipeDaOficina;
use Modules\OficinaAuto\Services\Recursos\FrotaDaOficina;
use Modules\OficinaAuto\Services\Recursos\LeiturasDaFrota;
use Modules\OficinaAuto\Services\Recursos\GarantiaDaOs;
use Modules\OficinaAuto\Services\Recursos\OpcoesDaOficina;
use Modules\OficinaAuto\Services\Recursos\OrcamentoDaOs;
use Modules\OficinaAuto\Services\Recursos\PecasDaOs;
use Modules\OficinaAuto\Services\Recursos\PlanosDeManutencao;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;
use Modules\OficinaAuto\Services\Recursos\TemposDaOs;
use Modules\OficinaAuto\Services\Recursos\UnidadesDaOficina;
use Modules\OficinaAuto\Services\Recursos\ValoresDaOs;

/** Listas, relatórios e cadastros das funções por empresa. Dinheiro só para quem pode ver valores. */
class GestaoOficinaController extends RecursoController
{
    /** Tela "Gestão": listas e cadastros das funções ligadas. Os dados de cada parte vêm quando ela é aberta. */
    public function pagina(RecursosDaOficina $recursos, ValoresDaOs $valores): Response
    {
        $this->exigir('service_order.view');
        $ligados = $recursos->ligados($this->empresa());
        abort_if($ligados === [], 404);

        return Inertia::render('OficinaAuto/Gestao', ['recursos' => $ligados, 'gerente' => $this->gerente(), 've_valores' => $valores->podeVer(),
            've_unidades' => app(UnidadesDaOficina::class)->permitidas(auth()->user()) === null, 'hoje' => now()->toDateString()]);
    }

    public function opcoes(Request $r, OpcoesDaOficina $opcoes, RecursosDaOficina $recursos): JsonResponse
    {
        $this->exigir('service_order.view');
        // A peça do cadastro é escolhida em qualquer OS; as outras buscas são das funções ligadas por empresa.
        abort_if($r->query('tipo') !== 'peca' && $recursos->ligados($this->empresa()) === [], 404);
        $d = $r->validate(['tipo' => ['required', 'in:'.implode(',', OpcoesDaOficina::TIPOS)], 'q' => ['nullable', 'string', 'max:80']]);

        return response()->json(['opcoes' => $opcoes->buscar($this->empresa(), $d['tipo'], $d['q'] ?? '')]);
    }

    public function escalas(EquipeDaOficina $equipe): JsonResponse
    {
        $this->exigirGerente();

        return response()->json(['escalas' => $equipe->escalas($this->empresa())]);
    }

    public function frotas(FrotaDaOficina $frota): JsonResponse
    {
        $this->verValores();

        return response()->json(['frotas' => $frota->contratos($this->empresa())]);
    }

    public function avisos(Request $r, AvisosDaAbertura $avisos): JsonResponse
    {
        $this->exigir('service_order.view');
        $d = $r->validate(['vehicle_id' => ['nullable', 'integer'], 'contact_id' => ['nullable', 'integer'], 'km' => ['nullable', 'integer', 'min:0']]);
        $lista = $avisos->listar($this->empresa(), isset($d['vehicle_id']) ? (int) $d['vehicle_id'] : null, isset($d['contact_id']) ? (int) $d['contact_id'] : null, isset($d['km']) ? (int) $d['km'] : null);

        return response()->json(['avisos' => app(ValoresDaOs::class)->podeVer() ? $lista
            : array_values(array_filter($lista, fn ($a) => ! in_array($a['tipo'], ['divida', 'limite', 'recusado'], true)))]);
    }

    public function servicos(OrcamentoDaOs $orcamento, ValoresDaOs $valores): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json($valores->filtrar(['servicos' => json_decode((string) $orcamento->servicos($this->empresa())->toJson(), true)]));
    }

    public function salvarServico(Request $r, OrcamentoDaOs $orcamento, ?int $servico = null): JsonResponse
    {
        $this->exigir('service_order.update');
        $dados = $r->validate(['nome' => ['required', 'string', 'max:150'], 'minutos' => ['nullable', 'integer', 'min:1', 'max:60000'],
            'garantia_dias' => ['nullable', 'integer', 'min:0', 'max:3650'], 'garantia_km' => ['nullable', 'integer', 'min:0'], 'ativo' => ['boolean'],
            'itens' => ['required', 'array', 'min:1'], 'itens.*.tipo' => ['required', 'in:peca,mao_obra,servico_terceiro'], 'itens.*.descricao' => ['required', 'string', 'max:255'],
            'itens.*.quantidade' => ['nullable', 'numeric', 'min:0.001', 'max:9999999'], 'itens.*.valor_unitario' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'itens.*.product_id' => ['nullable', 'integer']]);

        return $this->ok('Serviço salvo.', ['id' => $orcamento->salvarServico($this->empresa(), $dados, $servico)]);
    }

    public function indicadores(Request $r, OrcamentoDaOs $orcamento): JsonResponse
    {
        $this->verValores();

        return response()->json($orcamento->indicadores($this->empresa(), ...$this->periodo($r)));
    }

    public function encomendas(Request $r, PecasDaOs $pecas): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['encomendas' => $pecas->encomendas($this->empresa(), $r->boolean('atrasadas'))]);
    }

    public function cascos(PecasDaOs $pecas): JsonResponse
    {
        $this->verValores();

        return response()->json(['cascos' => $pecas->cascos($this->empresa())]);
    }

    public function preco(Request $r, PecasDaOs $pecas): JsonResponse
    {
        $this->verValores();

        return response()->json(['preco' => $pecas->precoPelaFaixa($this->empresa(), (float) $r->validate(['custo' => ['required', 'numeric', 'min:0', 'max:9999999']])['custo'])]);
    }

    public function parados(EntregaDaOs $entrega): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['parados' => $entrega->parados($this->empresa())]);
    }

    public function residuo(Request $r, EntregaDaOs $entrega): JsonResponse
    {
        $this->exigir('service_order.update');

        return $this->ok('Descarte registrado.', ['id' => $entrega->residuo($this->empresa(), $r->validate(['residuo' => ['required', 'in:oleo,filtro,estopa,bateria,pneu,outro'],
            'quantidade' => ['required', 'numeric', 'min:0.01', 'max:9999999'], 'unidade' => ['required', 'in:litro,quilo,unidade'], 'coletor' => ['required', 'string', 'max:120'], 'comprovante' => ['nullable', 'string', 'max:60']]))]);
    }

    public function residuos(): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['residuos' => app(\Modules\OficinaAuto\Services\Recursos\FichaDaOs::class)->eventos($this->empresa(), ['tipo' => 'residuo'])]);
    }

    public function retornos(Request $r, GarantiaDaOs $garantia): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['retornos' => $garantia->indiceDeRetorno($this->empresa(), ...$this->periodo($r))]);
    }

    // ---- equipe ----

    public function lotacao(Request $r, EquipeDaOficina $equipe): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json($equipe->lotacao($this->empresa(), $r->validate(['dia' => ['nullable', 'date_format:Y-m-d']])['dia'] ?? now()->toDateString()));
    }

    public function fila(EquipeDaOficina $equipe): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['fila' => $equipe->fila($this->empresa())]);
    }

    public function tempos(TemposDaOs $tempos): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['tempos' => $tempos->previstoContraFeito($this->empresa(), null, true)]);
    }

    public function produtividade(Request $r, TemposDaOs $tempos, ComissaoDoMecanico $comissao): JsonResponse
    {
        $this->verValores();
        [$de, $ate] = $this->periodo($r);

        return response()->json(['mecanicos' => $tempos->produtividade($this->empresa(), $de, $ate), 'comissoes' => $comissao->resumo($this->empresa(), $de, $ate)]);
    }

    public function escala(Request $r, int $usuario, EquipeDaOficina $equipe): JsonResponse
    {
        $this->exigirGerente();
        $equipe->definirEscala($this->empresa(), $usuario, $r->validate(['dias' => ['present', 'array', 'max:7'], 'dias.*.dia_semana' => ['required', 'integer', 'between:0,6', 'distinct'],
            'dias.*.inicio' => ['required', 'date_format:H:i'], 'dias.*.fim' => ['required', 'date_format:H:i']])['dias']);

        return $this->ok('Escala salva.');
    }

    public function reservar(Request $r, int $agendamento, EquipeDaOficina $equipe): JsonResponse
    {
        $equipe->reservar($this->agendamento($agendamento), $r->validate(['box_label' => ['nullable', 'string', 'max:50'], 'mecanico_id' => ['nullable', 'integer'], 'duracao_min' => ['nullable', 'integer', 'min:5', 'max:1440']]));

        return $this->ok('Horário reservado.');
    }

    public function remarcar(Request $r, int $agendamento, EquipeDaOficina $equipe): JsonResponse
    {
        $equipe->remarcar($this->agendamento($agendamento), Carbon::createFromFormat('Y-m-d\TH:i', $r->validate(['inicio' => ['required', 'date_format:Y-m-d\TH:i']])['inicio'])->startOfMinute());

        return $this->ok('Agendamento remarcado.');
    }

    public function falta(int $agendamento, EquipeDaOficina $equipe): JsonResponse
    {
        $equipe->falta($this->agendamento($agendamento));

        return $this->ok('Falta registrada.');
    }

    // ---- frota e unidades ----

    public function contrato(Request $r, int $contato, FrotaDaOficina $frota): JsonResponse
    {
        $this->exigirGerente();
        $frota->salvarContrato($this->empresa(), $contato, $r->validate(['gestor_id' => ['nullable', 'integer'], 'limite_aprovacao' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'desconto_peca_pct' => ['sometimes', 'numeric', 'between:0,100'], 'desconto_mao_obra_pct' => ['sometimes', 'numeric', 'between:0,100'], 'prazo_dias' => ['nullable', 'integer', 'min:0', 'max:365'],
            'prazo_parado_horas' => ['nullable', 'integer', 'min:0', 'max:8760'], 'exige_pedido' => ['sometimes', 'boolean'], 'ativo' => ['sometimes', 'boolean']]));

        return $this->ok('Contrato salvo.');
    }

    public function linkDaFrota(int $contato, AcompanhamentoDaOs $acompanhamento): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['url' => $acompanhamento->linkDaFrota($this->empresa(), $contato)]);
    }

    public function linkDeLeituras(int $contato, AcompanhamentoDaOs $acompanhamento): JsonResponse
    {
        $this->exigirGerente();

        return $this->ok('Endereço copiado. Vale por um ano e só recebe km e horas dos carros deste cliente.', ['url' => $acompanhamento->linkDeLeituras($this->empresa(), $contato)]);
    }

    public function leituras(Request $r, int $contato, LeiturasDaFrota $leituras): JsonResponse
    {
        $this->exigir('vehicle.update');
        $x = $leituras->receber($this->empresa(), $contato, $leituras->daPlanilha($r->validate(['planilha' => ['required', 'string', 'max:40000']])['planilha']));
        $fora = count($x['recusadas']);

        return $this->ok($x['lidas'] === 1 ? '1 leitura registrada.' : "{$x['lidas']} leituras registradas.", $x + ['aviso' => $fora === 0 ? null
            : implode('. ', array_slice($x['recusadas'], 0, 5)).($fora > 5 ? '. E mais '.($fora - 5).'.' : '.')]);
    }

    public function custoPorCarro(Request $r, int $contato, FrotaDaOficina $frota): JsonResponse
    {
        $this->verValores();

        return response()->json(['carros' => $frota->custoPorCarro($this->empresa(), $contato, ...$this->periodo($r))]);
    }

    public function faturar(Request $r, int $contato, FrotaDaOficina $frota): JsonResponse
    {
        abort_unless(auth()->user()->can('superadmin') || auth()->user()->can('financeiro.contas_receber.create') || $this->gerente(), 403);
        $d = $r->validate(['mes' => ['required', 'date_format:Y-m'], 'vencimento' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']]);

        return $this->ok('Fatura do mês criada.', $frota->faturarMes($this->empresa(), $contato, $d['mes'], (int) auth()->id(), $d['vencimento']));
    }

    public function salvarPlano(Request $r, int $veiculo, PlanosDeManutencao $planos): JsonResponse
    {
        $this->exigir('vehicle.update');

        return $this->ok('Plano salvo.', ['id' => $planos->salvar($this->empresa(), $veiculo, $r->validate(['descricao' => ['required', 'string', 'max:150'], 'a_cada_km' => ['nullable', 'integer', 'min:1'],
            'a_cada_dias' => ['nullable', 'integer', 'min:1', 'max:3650'], 'a_cada_horas' => ['nullable', 'integer', 'min:1'], 'ultimo_km' => ['nullable', 'integer', 'min:0'],
            'ultima_data' => ['nullable', 'date_format:Y-m-d'], 'ultimas_horas' => ['nullable', 'numeric', 'min:0', 'max:9999999']]))]);
    }

    public function vencidos(PlanosDeManutencao $planos): JsonResponse
    {
        $this->exigir('vehicle.view');

        return response()->json(['vencidos' => $planos->vencidos($this->empresa())]);
    }

    public function planos(PlanosDeManutencao $planos): JsonResponse
    {
        $this->exigir('vehicle.view');

        return response()->json(['planos' => $planos->todos($this->empresa())]);
    }

    public function pararPlano(int $plano, PlanosDeManutencao $planos): JsonResponse
    {
        $this->exigir('vehicle.update');
        $planos->parar($this->empresa(), $plano);

        return $this->ok('Plano tirado da lista.');
    }

    public function relatos(): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json(['relatos' => app(\Modules\OficinaAuto\Services\Recursos\FichaDaOs::class)->eventos($this->empresa(), ['tipo' => 'relato', 'service_order_id' => null])]);
    }

    public function abrirDoRelato(int $relato, FrotaDaOficina $frota): JsonResponse
    {
        $this->exigir('service_order.create');

        return $this->ok('OS aberta.', ['os' => $frota->abrirDoRelato($this->empresa(), $relato)]);
    }

    public function historico(int $veiculo, UnidadesDaOficina $unidades): JsonResponse
    {
        $this->exigir('vehicle.view');
        abort_if(DB::table('vehicles')->where('business_id', $this->empresa())->where('id', $veiculo)->doesntExist(), 404);

        return response()->json(['historico' => $unidades->historico($this->empresa(), $veiculo)]);
    }

    public function comparar(Request $r, UnidadesDaOficina $unidades): JsonResponse
    {
        $this->verValores();
        abort_if($unidades->permitidas(auth()->user()) !== null, 403);

        return response()->json(['unidades' => $unidades->comparar($this->empresa(), ...$this->periodo($r))]);
    }

    // ---- ajustes ----

    public function ajustes(RecursosDaOficina $recursos): JsonResponse
    {
        $this->exigirGerente();

        return response()->json(['recursos' => RecursosDaOficina::RECURSOS, 'ligados' => $recursos->ligados($this->empresa()), 'ajustes' => $recursos->ajustes($this->empresa())]);
    }

    /** Muda só os ajustes. Ligar função é pela linha de comando (`oficinaauto:recursos`), com a prévia já aprovada. */
    public function salvarAjustes(Request $r, RecursosDaOficina $recursos): JsonResponse
    {
        $this->exigirGerente();
        $pct = ['sometimes', 'numeric', 'between:0,100'];
        $recursos->ajustar($this->empresa(), $r->validate(['desconto_max_pct' => $pct, 'consumo_pct' => $pct, 'comissao_pct' => $pct, 'taxa_cartao_pct' => $pct, 'tolerancia_tempo_pct' => $pct,
            'consumo_teto' => ['sometimes', 'numeric', 'min:0', 'max:9999999'], 'custo_hora' => ['sometimes', 'numeric', 'min:0', 'max:9999999'], 'garantia_dias' => ['sometimes', 'integer', 'min:0', 'max:3650'], 'dias_parado' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'exige_pagamento' => ['sometimes', 'boolean'], 'exige_qualidade' => ['sometimes', 'boolean'], 'pesquisa' => ['sometimes', 'boolean'], 'boxes' => ['sometimes', 'array', 'max:60'], 'boxes.*' => ['string', 'max:50', 'distinct'],
            'margens' => ['sometimes', 'array', 'min:1'], 'margens.*.ate' => ['present', 'nullable', 'numeric', 'min:0', 'max:9999999'], 'margens.*.pct' => ['required', 'numeric', 'min:0', 'max:1000']]));

        return $this->ok('Ajustes salvos.');
    }

    private function verValores(): void
    {
        $this->exigir('service_order.view');
        abort_unless(app(ValoresDaOs::class)->podeVer(), 403);
    }

    private function agendamento(int $id): Agendamento
    {
        $this->exigir('service_order.create');
        $a = Agendamento::query()->where('business_id', $this->empresa())->findOrFail($id);
        abort_if($a->status !== Agendamento::AGENDADO, 422, 'Este agendamento não está mais aberto.');

        return $a;
    }
}
