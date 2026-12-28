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
use Modules\ComunicacaoVisual\Http\Support\DepoisDe;
use Modules\ComunicacaoVisual\Services\HistoricoDaOs;
use Modules\ComunicacaoVisual\Services\LinksDoCliente;
use Modules\ComunicacaoVisual\Services\Terceirizados;

/**
 * Instalador terceirizado e quem mudou o quê na OS (US-COMVIS-076). Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class TerceirizadoController extends Controller
{
    use ExigeRecurso;

    private const MUDAR = ['comvis.os.update_status'];

    public function __construct(private readonly Terceirizados $terceirizados) {}

    public function index(): Response
    {
        $biz = $this->entrar('terceirizados', self::MUDAR);

        return Inertia::render('ComunicacaoVisual/Terceirizados', ['terceirizados' => $this->terceirizados->listar($biz), 'podeLancar' => $this->pode(['comvis.orcamento.create']) && $this->pode(['expense.add']),
            'unidades' => DB::table('business_locations')->where('business_id', $biz)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])->all(), 'os' => DB::table('comvis_os as o')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'o'))->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))->where('o.business_id', $biz)->whereNull('o.deleted_at')->whereNotIn('o.status_etapa', ['concluida', 'cancelada'])
            ->orderByRaw('o.data_prazo is null')->orderBy('o.data_prazo')->limit(300)->get(['o.id', 'o.numero', 'o.data_prazo', 'c.name'])->map(fn ($o) => ['id' => (int) $o->id, 'numero' => $o->numero, 'prazo' => $o->data_prazo, 'cliente' => $o->name])->all()]);
    }

    public function gravar(Request $request, ?int $id = null): JsonResponse
    {
        $biz = $this->entrar('terceirizados', self::MUDAR);
        $d = $request->validate(['nome' => ['required', 'string', 'max:120'], 'contato_id' => ['nullable', 'integer', 'min:1'], 'cidade' => ['nullable', 'string', 'max:80'], 'telefone' => ['nullable', 'string', 'max:30'], 'valor_servico' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'ativo' => ['sometimes', 'boolean'],
            'documentos' => ['nullable', 'array', 'max:20'], 'documentos.*.nome' => ['required', 'string', 'max:60'], 'documentos.*.validade' => ['required', 'date']], ['nome.required' => 'Diga o nome.', 'documentos.*.validade.required' => 'Informe até quando vale cada documento.']);
        $d['valor_servico'] ??= 0;

        return $this->tentar(fn () => ['id' => (int) $this->terceirizados->gravar($biz, $id, $d)->id], $id === null ? 201 : 200);
    }

    public function escalar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('terceirizados', self::MUDAR);
        $d = $request->validate(['os_id' => ['required', 'integer', 'min:1'], 'inicio' => ['required', 'date'], 'fim' => ['required', 'date', DepoisDe::regra($request, 'inicio', false)], 'valor' => ['nullable', 'numeric', 'min:0', 'max:9999999']], ['os_id.required' => 'Escolha a OS.']);

        return $this->tentar(fn () => $this->terceirizados->escalar($biz, (int) $d['os_id'], $id, Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['valor'] ?? null, (int) auth()->id()), 201);
    }

    public function link(int $id, LinksDoCliente $links): JsonResponse
    {
        $biz = $this->entrar('terceirizados', self::MUDAR);

        return $this->tentar(function () use ($biz, $id, $links) {
            in_array($this->terceirizados->instalacao($biz, $id)->status, ['agendada', 'em_execucao'], true) || throw new \DomainException('Este serviço já terminou.');

            return ['link' => $links->gerar($biz, 'parceiro', $id, 30, (int) auth()->id())];
        });
    }

    public function mudarDia(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('terceirizados', self::MUDAR);
        $d = $request->validate(['inicio' => ['required', 'date'], 'fim' => ['required', 'date', DepoisDe::regra($request, 'inicio', false)], 'motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Conte o motivo.']);

        return $this->tentar(fn () => ['inicio' => $this->terceirizados->mudarDia($biz, $id, Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['motivo'], (int) auth()->id())->data_agendada?->toIso8601String()]);
    }

    public function desmarcar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('terceirizados', self::MUDAR);
        $motivo = $request->validate(['motivo' => ['required', 'string', 'max:500']], ['motivo.required' => 'Conte o motivo.'])['motivo'];

        return $this->tentar(fn () => ['status' => $this->terceirizados->desmarcar($biz, $id, $motivo, (int) auth()->id())->status]);
    }

    public function pago(int $id): JsonResponse
    {
        $biz = $this->entrar('terceirizados', ['comvis.orcamento.create']);

        return $this->tentar(fn () => ['pago_em' => $this->terceirizados->pago($biz, $id)->parceiro_pago_em?->toIso8601String()]);
    }

    /** Cria a despesa no Financeiro: pede também a permissão de lançar despesa do núcleo. */
    public function financeiro(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('terceirizados', ['comvis.orcamento.create']);
        $this->exigirPermissao(['expense.add']);
        $local = $request->validate(['location_id' => ['nullable', 'integer', 'min:1']])['location_id'] ?? null;

        return $this->tentar(fn () => ['transacao_id' => (int) $this->terceirizados->mandarAoFinanceiro($biz, $id, $local === null ? null : (int) $local, (int) auth()->id())->id], 201);
    }

    /** Só lê a trilha que o sistema já grava: não depende de função ligada. */
    public function historico(int $os, HistoricoDaOs $historico): JsonResponse
    {
        $this->exigirPermissao(self::MUDAR);

        return $this->tentar(fn () => ['data' => $historico->daOs($this->biz(), $os)]);
    }
}
