<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Arquivos\Services\VaultEncryptionService;
use Modules\Captacao\Entities\Comprovante;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Services\RubricaDeTecnologia;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\DespesasDoProjeto;
use Modules\Captacao\Services\PrestacaoDeContas;
use Modules\Captacao\Services\RelatorioPrestacaoPdf;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Prestação de contas dos projetos (US-CAPT-004 · ADR 0452 onda 4, D4/D6 · MROSC).
 *
 * Plano de trabalho (itens com meta e valor previsto), despesas com nota, comprovante e item do
 * plano, resultado de cada meta, prazo com alerta (D6) e os dois relatórios em PDF (execução do
 * objeto e execução financeira). Tudo na empresa da sessão: projeto, item ou despesa de outra
 * empresa responde 404 antes de validar. Gravar exige `captacao.editar`. Nada se apaga.
 *
 * Relação com a US-ASSOC-011 (Associações, "do recurso à prestação de contas"): a execução e a
 * prestação de contas moram AQUI; a Associações liga presença à meta e mostra agregados, sem
 * duplicar despesa nem relatório.
 */
class PrestacaoController extends Controller
{
    public function __construct(private PrestacaoDeContas $prestacao, private DespesasDoProjeto $despesas) {}

    public function index(Request $request): Response
    {
        $biz = $this->empresa($request);
        $projetos = Projeto::query()->where('business_id', $biz)->orderBy('titulo')->get(['id', 'titulo']);
        $projetoId = (int) $request->query('projeto', 0);
        $projetoId = $projetos->contains('id', $projetoId) ? $projetoId : 0;

        return Inertia::render('Captacao/Prestacao', [
            'filtros' => ['projeto' => $projetoId ?: null],
            'pode_editar' => $this->podeEditar($request),
            'projetos' => $projetos->map(fn (Projeto $p) => ['id' => (int) $p->id, 'titulo' => $p->titulo])->values()->all(),
            'alertas' => Inertia::defer(fn () => $this->prestacao->alertas($biz)),
            'prestacao' => Inertia::defer(fn () => $projetoId > 0 ? $this->doProjeto($this->projeto($request, $projetoId)) : null),
        ]);
    }

    public function planoStore(Request $request, int $id): RedirectResponse
    {
        $projeto = $this->projeto($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'descricao' => ['required', 'string', 'min:3', 'max:255'],
            'meta' => ['nullable', 'string', 'max:2000'],
            'valor_previsto' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ], [
            'descricao.required' => 'Descreva o item do plano de trabalho.',
            'descricao.min' => 'Descreva o item do plano de trabalho.',
            'valor_previsto.required' => 'Informe o valor previsto (zero se o item não tem gasto).',
            'valor_previsto.min' => 'O valor previsto não pode ser negativo.',
        ]);
        // E1-08: a rubrica de tecnologia só entra pelo orçamento da tabela aprovada, nunca digitada aqui.
        if (RubricaDeTecnologia::pareceRubrica((string) $dados['descricao'])) {
            throw ValidationException::withMessages(['descricao' => RubricaDeTecnologia::MENSAGEM_RESERVADO]);
        }

        DB::transaction(function () use ($projeto, $dados) {
            // Trava o projeto para dois itens não ganharem o mesmo número.
            Projeto::query()->whereKey($projeto->id)->lockForUpdate()->first();
            $numero = (int) PlanoItem::query()->where('projeto_id', (int) $projeto->id)->max('numero') + 1;
            PlanoItem::query()->create([
                'business_id' => (int) $projeto->business_id,
                'projeto_id' => (int) $projeto->id,
                'numero' => $numero,
                'descricao' => trim($dados['descricao']),
                'meta' => isset($dados['meta']) && trim((string) $dados['meta']) !== '' ? trim((string) $dados['meta']) : null,
                'valor_previsto' => $dados['valor_previsto'],
            ]);
        });

        return redirect()->to('/captacao/prestacao?projeto='.$projeto->id)->with('success', 'Item incluído no plano de trabalho.');
    }

    /** Resultado alcançado da meta, para o relatório de execução do objeto. Pode ser reescrito. */
    public function planoResultado(Request $request, int $item): RedirectResponse
    {
        $i = $this->item($request, $item);
        $this->exigirEdicao($request);
        $dados = $request->validate(['resultado' => ['required', 'string', 'min:5', 'max:4000']], [
            'resultado.required' => 'Conte o que foi alcançado nesta meta.',
            'resultado.min' => 'Conte o que foi alcançado nesta meta.',
        ]);
        $i->forceFill(['resultado' => trim($dados['resultado']), 'resultado_em' => now()->toDateString()])->save();

        return redirect()->to('/captacao/prestacao?projeto='.$i->projeto_id)->with('success', 'Resultado da meta registrado.');
    }

    /** Tira o item do plano com motivo. Item com despesa na lista não sai: a despesa ficaria sem item. */
    public function planoRemover(Request $request, int $item): RedirectResponse
    {
        $i = $this->item($request, $item);
        $this->exigirEdicao($request);
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']], [
            'motivo.required' => 'Diga por que o item sai do plano.',
            'motivo.min' => 'Diga por que o item sai do plano.',
        ]);
        if (Comprovante::query()->where('business_id', (int) $i->business_id)->where('plano_item_id', (int) $i->id)->whereNull('removido_em')->exists()) {
            throw ValidationException::withMessages(['motivo' => 'Este item tem despesas lançadas. Retire as despesas antes de tirar o item do plano.']);
        }
        if ($i->removido_em === null) {
            $i->forceFill(['removido_em' => now(), 'removido_motivo' => trim($dados['motivo']), 'removido_por' => (int) $request->user()->id])->save();
        }

        return redirect()->to('/captacao/prestacao?projeto='.$i->projeto_id)->with('success', 'Item retirado do plano de trabalho.');
    }
    public function despesaStore(Request $request, int $id): RedirectResponse
    {
        $projeto = $this->projeto($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate(DespesasDoProjeto::regras($projeto), DespesasDoProjeto::mensagens());

        $this->despesas->lancar($projeto, $dados, $request->file('arquivo'));

        return redirect()->to('/captacao/prestacao?projeto='.$projeto->id)->with('success', 'Despesa lançada com o comprovante.')
            ->with('warning', app(\Modules\Captacao\Services\ExecucaoDoProjeto::class)->avisoDeEstouro($projeto, (int) $dados['plano_item_id']));
    }

    public function despesaRemover(Request $request, int $despesa): RedirectResponse
    {
        $d = $this->despesa($request, $despesa);
        $this->exigirEdicao($request);
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']], [
            'motivo.required' => 'Diga por que a despesa sai da lista.',
            'motivo.min' => 'Diga por que a despesa sai da lista.',
        ]);
        $this->despesas->retirar($d, $request->user(), trim($dados['motivo']));

        return redirect()->to('/captacao/prestacao?projeto='.$d->projeto_id)->with('success', 'Despesa retirada da lista. Ela e o comprovante continuam guardados.');
    }

    public function despesaComprovante(Request $request, int $despesa, VaultEncryptionService $vault): HttpResponse
    {
        $d = $this->despesa($request, $despesa);
        $arquivo = $this->despesas->arquivo($d);
        abort_if($arquivo === null, 404);

        $discoNome = (string) ($arquivo->disk ?: config('arquivos.disk_default', 'local'));
        $disco = Storage::disk($discoNome);
        abort_unless($disco->exists((string) $arquivo->storage_path), 404);
        $conteudo = $arquivo->encrypted
            ? $vault->getDecrypted($discoNome, (string) $arquivo->storage_path)
            : $disco->get((string) $arquivo->storage_path);
        abort_if($conteudo === null, 404);
        $ext = DespesasDoProjeto::MIMES[(string) $arquivo->mime_type] === 'pdf' ? 'pdf' : (pathinfo((string) $arquivo->storage_path, PATHINFO_EXTENSION) ?: 'bin');

        return response($conteudo, 200, [
            'Content-Type' => (string) $arquivo->mime_type,
            'Content-Disposition' => 'inline; filename="comprovante-'.$d->id.'.'.$ext.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Contas entregues ao órgão: o alerta de prazo (D6) para. */
    public function entregue(Request $request, int $id): RedirectResponse
    {
        $projeto = $this->projeto($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate(['entregue_em' => ['required', 'date', 'before_or_equal:today']], [
            'entregue_em.required' => 'Informe quando as contas foram entregues.',
            'entregue_em.before_or_equal' => 'A entrega não pode estar no futuro.',
        ]);
        $projeto->forceFill(['prestacao_entregue_em' => $dados['entregue_em']])->save();

        return redirect()->to('/captacao/prestacao?projeto='.$projeto->id)->with('success', 'Entrega da prestação de contas registrada.');
    }

    /** Reabre a prestação entregue, com motivo, para corrigir o que o órgão devolveu. Fica no registro. */
    public function reabrir(Request $request, int $id): RedirectResponse
    {
        $projeto = $this->projeto($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']], [
            'motivo.required' => 'Diga por que a prestação volta a abrir.', 'motivo.min' => 'Diga por que a prestação volta a abrir.',
        ]);
        if ($projeto->prestacao_entregue_em !== null) {
            activity('captacao')->performedOn($projeto)->causedBy($request->user())->withProperties([
                'business_id' => (int) $projeto->business_id, 'entregue_em' => $projeto->prestacao_entregue_em->toDateString(), 'motivo' => $dados['motivo'],
            ])->log('prestacao_reaberta');
            $projeto->forceFill(['prestacao_entregue_em' => null])->save();
        }

        return redirect()->to('/captacao/prestacao?projeto='.$projeto->id)->with('success', 'Prestação de contas reaberta. Registre a entrega de novo quando terminar.');
    }

    public function relatorioObjeto(Request $request, int $id, RelatorioPrestacaoPdf $pdf): HttpResponse
    {
        return $pdf->objeto($this->projeto($request, $id));
    }

    public function relatorioFinanceiro(Request $request, int $id, RelatorioPrestacaoPdf $pdf): HttpResponse
    {
        return $pdf->financeiro($this->projeto($request, $id));
    }

    /** @return array<string, mixed> */
    private function doProjeto(Projeto $p): array
    {
        $fin = $this->prestacao->financeiro($p);
        $itens = collect($fin['itens'])->keyBy('id');
        $despesas = Comprovante::query()->where('business_id', (int) $p->business_id)->where('projeto_id', (int) $p->id)->whereNull('removido_em')
            ->orderByDesc('pago_em')->orderByDesc('id')->limit(500)->get()
            ->map(fn (Comprovante $c) => [
                'id' => (int) $c->id,
                'plano_item_id' => $c->plano_item_id !== null ? (int) $c->plano_item_id : null,
                'item' => $c->plano_item_id !== null ? ($itens[$c->plano_item_id]['numero'] ?? null) : null,
                'descricao' => $c->descricao,
                'rubrica' => $c->rubrica,
                'numero_nota' => $c->numero_nota,
                'fornecedor' => $c->fornecedor,
                'fornecedor_cnpj' => $c->fornecedor_cnpj,
                'valor' => (float) $c->valor,
                'pago_em' => $c->pago_em->toDateString(),
                'comprovante_url' => $c->arquivo_id !== null ? "/captacao/prestacao/despesas/{$c->id}/comprovante" : null,
                'completa' => $c->plano_item_id !== null && $c->arquivo_id !== null && trim((string) $c->numero_nota) !== '',
            ])->values()->all();

        return [
            'projeto' => [
                'id' => (int) $p->id,
                'titulo' => $p->titulo,
                'situacao' => $p->situacao,
                'execucao_inicio' => $p->execucao_inicio?->toDateString(),
                'execucao_fim' => $p->execucao_fim?->toDateString(),
            ],
            'prazo' => $this->prestacao->prazo($p),
            'financeiro' => $fin,
            'despesas' => $despesas,
        ];
    }

    private function projeto(Request $request, int $id): Projeto
    {
        /** @var Projeto $p */
        $p = Projeto::query()->where('business_id', $this->empresa($request))->findOrFail($id);

        return $p;
    }

    private function item(Request $request, int $id): PlanoItem
    {
        /** @var PlanoItem $i */
        $i = PlanoItem::query()->where('business_id', $this->empresa($request))->whereNull('removido_em')->findOrFail($id);

        return $i;
    }

    private function despesa(Request $request, int $id): Comprovante
    {
        /** @var Comprovante $d */
        $d = Comprovante::query()->where('business_id', $this->empresa($request))->findOrFail($id);

        return $d;
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return (bool) ($u?->can(CaptacaoAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin'));
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}