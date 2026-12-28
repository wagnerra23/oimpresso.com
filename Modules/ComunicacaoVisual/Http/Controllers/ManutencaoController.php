<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Scopes\NotasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ListasDaTela;
use Modules\ComunicacaoVisual\Http\Support\DepoisDe;
use Modules\ComunicacaoVisual\Services\ContratosDeManutencao;
use Modules\ComunicacaoVisual\Services\GarantiaPorParte;
use Modules\ComunicacaoVisual\Services\LinksDoCliente;
use Modules\ComunicacaoVisual\Services\Manutencao;
use Modules\ComunicacaoVisual\Services\Portfolio;

/**
 * Depois da entrega (US-COMVIS-069 a 071): chamados, contratos, garantia por parte e portfólio. Cada rota responde 404 com
 * a função dela desligada. Valor só para quem vê orçamento. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class ManutencaoController extends Controller
{
    use ExigeRecurso;
    use ListasDaTela;

    private const VER = ['comvis.os.view', 'comvis.os.update_status'];

    private const MUDAR = ['comvis.os.update_status'];

    private const VALOR = ['comvis.orcamento.create'];

    public function __construct(private readonly Manutencao $manutencao, private readonly ContratosDeManutencao $contratos) {}

    public function index(): Response
    {
        $biz = $this->entrar('manutencao', self::VER);
        $this->contratos->gerarVisitas($biz);

        return Inertia::render('ComunicacaoVisual/Manutencao', [
            'abertos' => $this->manutencao->listar($biz), 'fechados' => Inertia::defer(fn () => $this->manutencao->listar($biz, true)),
            'contratos' => $this->pode(self::VALOR) ? $this->contratos->listar($biz) : [],
            'partes' => DB::table('comvis_regras_preco')->where('business_id', $biz)->where('tipo', 'garantia_parte')->where('ativo', true)->orderBy('id')->pluck('nome')->all(),
            'equipe' => $this->pode(self::MUDAR) ? $this->pessoas($biz) : [], 'clientes' => $this->pode(self::MUDAR) ? $this->clientes($biz) : [],
            'ordens' => $this->pode(self::MUDAR) ? $this->entregues($biz) : [], 'servicos' => (object) ($this->pode(self::MUDAR) ? $this->contratos->servicosPorCliente($biz) : []),
            'podeMudar' => $this->pode(self::MUDAR), 'veValor' => $this->pode(self::VALOR),
        ]);
    }

    public function abrir(Request $request): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::MUDAR);
        $d = $request->validate(['os_id' => ['nullable', 'integer', 'min:1'], 'ponto_id' => ['nullable', 'integer', 'min:1'], 'contato_id' => ['nullable', 'integer', 'min:1'], 'descricao' => ['required', 'string', 'max:500'],
            'servico' => ['nullable', 'string', 'max:120'], 'parte' => ['nullable', 'string', 'max:30'], 'quem' => ['nullable', 'string', 'max:120'], 'telefone' => ['nullable', 'string', 'max:30']], ['descricao.required' => 'Conte o que aconteceu.']);

        return $this->tentar(fn () => $this->manutencao->abrir($biz, $d, 'equipe', (int) auth()->id())->only(['id', 'em_garantia', 'prazo_em', 'contrato_id']), 201);
    }

    public function agendar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::MUDAR);
        $d = $request->validate(['inicio' => ['required', 'date'], 'fim' => ['required', 'date', DepoisDe::regra($request, 'inicio', false)], 'equipe' => ['required', 'array', 'min:1'], 'equipe.*' => ['integer', 'min:1'], 'veiculo' => ['nullable', 'string', 'max:60']]);

        return $this->tentar(fn () => $this->manutencao->agendar($biz, $id, Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['equipe'], $d['veiculo'] ?? null, (int) auth()->id())->only(['instalacao_id', 'visita_id']));
    }

    public function orcar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::VALOR);
        $valor = $request->validate(['valor' => ['nullable', 'numeric', 'gt:0', 'max:9999999']])['valor'] ?? null;

        return $this->tentar(fn () => ['orcamento_id' => (int) $this->manutencao->virarOrcamento($biz, $id, $valor)->id]);
    }

    public function fechar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::MUDAR);
        $d = $request->validate(['solucao' => ['required', 'string', 'max:500'], 'cancelar' => ['sometimes', 'boolean']], ['solucao.required' => 'Conte o que foi feito.']);

        return $this->tentar(fn () => ['situacao' => ($d['cancelar'] ?? false) ? $this->manutencao->cancelar($biz, $id, $d['solucao'], (int) auth()->id())->situacao : $this->manutencao->resolver($biz, $id, $d['solucao'])->situacao]);
    }

    public function garantias(int $os, GarantiaPorParte $garantia): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::VER);
        DB::table('comvis_os')->where('business_id', $biz)->where('id', $os)->exists() || abort(404, 'OS não encontrada.');

        return response()->json(['data' => $garantia->daOs($biz, $os)]);
    }

    public function contratoStore(Request $request): JsonResponse
    {
        return $this->contrato($request, null);
    }

    public function contratoUpdate(Request $request, int $id): JsonResponse
    {
        return $this->contrato($request, $id);
    }

    public function medir(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::VALOR);
        $mes = $request->validate(['mes' => ['required', 'date_format:Y-m']])['mes'];

        return $this->tentar(fn () => $this->contratos->medir($biz, $id, $mes, (int) auth()->id())->only(['id', 'total', 'mes']), 201);
    }

    public function linkDaMedicao(int $id, LinksDoCliente $links): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::VALOR);

        return $this->tentar(function () use ($biz, $id, $links) {
            $this->contratos->medicao($biz, $id)->situacao === 'aberta' || throw new \DomainException('Esta lista já foi respondida.');

            return ['link' => $links->gerar($biz, 'medicao', $id, 15, (int) auth()->id())];
        });
    }

    public function faturar(int $id): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::VALOR);

        return $this->tentar(fn () => ['orcamento_id' => (int) $this->contratos->faturar($biz, $id)->id]);
    }

    public function portfolio(Portfolio $portfolio): JsonResponse
    {
        $biz = $this->entrar('portfolio', self::VER);

        return response()->json(['data' => $portfolio->autorizados($biz)]);
    }

    public function pedirPortfolio(Request $request, int $os, Portfolio $portfolio): JsonResponse
    {
        $biz = $this->entrar('portfolio', self::MUDAR);
        $titulo = $request->validate(['titulo' => ['required', 'string', 'max:120']], ['titulo.required' => 'Dê um nome ao trabalho.'])['titulo'];

        return $this->tentar(fn () => $portfolio->pedir($biz, $os, $titulo, (int) auth()->id()), 201);
    }

    /** OS entregues, com o cliente no nome: o número sozinho não diz de quem é. @return list<array{id: int, nome: string, contato_id: int|null}> */
    private function entregues(int $biz): array
    {
        return DB::table('comvis_os as o')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'o'))->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('o.business_id', $biz)->whereNull('o.deleted_at')->where('o.status_etapa', 'concluida')->orderByDesc('o.id')->limit(300)->get(['o.id', 'o.numero', 'q.contato_id', 'c.name'])
            ->map(fn ($o) => ['id' => (int) $o->id, 'nome' => implode(' · ', array_filter([(string) $o->numero, $o->name])), 'contato_id' => $o->contato_id === null ? null : (int) $o->contato_id])->all();
    }

    private function contrato(Request $request, ?int $id): JsonResponse
    {
        $biz = $this->entrar('manutencao', self::VALOR);
        $d = $request->validate(['contato_id' => ['required', 'integer', 'min:1'], 'nome' => ['required', 'string', 'max:120'], 'inicio' => ['required', 'date'], 'fim' => ['nullable', 'date', DepoisDe::regra($request, 'inicio')], 'a_cada_meses' => ['nullable', 'integer', 'min:1', 'max:24'],
            'prazo_horas' => ['nullable', 'integer', 'min:1', 'max:8760'], 'ativo' => ['sometimes', 'boolean'], 'precos' => ['nullable', 'array', 'max:100'], 'precos.*.servico' => ['required', 'string', 'max:120'], 'precos.*.valor' => ['required', 'numeric', 'min:0', 'max:9999999'], 'precos.*.mensal' => ['sometimes', 'boolean'],
            'precos.*.vale_de' => ['nullable', 'date_format:Y-m-d'], 'precos.*.vale_ate' => ['nullable', 'date_format:Y-m-d']], ['contato_id.required' => 'Escolha o cliente.', 'nome.required' => 'Dê um nome ao contrato.']);

        return $this->tentar(fn () => ['id' => (int) $this->contratos->gravar($biz, $id, $d, (int) auth()->id())->id], $id === null ? 201 : 200);
    }
}
