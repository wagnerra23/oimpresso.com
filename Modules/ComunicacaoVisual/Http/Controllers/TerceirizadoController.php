<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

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
            'unidades' => DB::table('business_locations')->where('business_id', $biz)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])->all(), 'os' => DB::table('comvis_os')->where('business_id', $biz)->whereNull('deleted_at')->whereNotIn('status_etapa', ['concluida', 'cancelada'])
            ->orderByRaw('data_prazo is null')->orderBy('data_prazo')->limit(300)->get(['id', 'numero', 'data_prazo'])->map(fn ($o) => ['id' => (int) $o->id, 'numero' => $o->numero, 'prazo' => $o->data_prazo])->all()]);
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
