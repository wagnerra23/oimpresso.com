<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use App\Contact;
use App\Support\Telas\EnvioRepetido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Captacao\Entities\Aporte;
use Modules\Captacao\Entities\Fonte;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Events\AporteLancado;
use Modules\Captacao\Listeners\AporteViraTitulo;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Financeiro\Contracts\CancelaTituloDaOrigem;

/**
 * Aportes dos projetos (US-CAPT-003 · ADR 0452 D4/D8, onda 3).
 *
 * Cada recurso que entra num projeto: dinheiro, bens, serviços ou horas de voluntário (com as horas
 * e o valor estimado). Projeto e fonte são da empresa da sessão; o doador, quando houver, é contato
 * do núcleo da MESMA empresa (D8). Aporte não se apaga: sai da lista com `removido_em` + motivo.
 *
 * Total captado contra o aprovado (regra mestre de valor): o total sai de UMA soma no banco
 * (`SUM(valor)` dos aportes não removidos); o contrato prova a mesma conta pela soma das linhas
 * da lista e pelo antes→depois de lançar e de remover. Valores saem como número: a tela formata.
 */
class AportesController extends Controller
{
    public function index(Request $request): Response
    {
        $projetoId = (int) $request->query('projeto', 0);
        $natureza = (string) $request->query('natureza', '');
        $natureza = in_array($natureza, Aporte::NATUREZAS, true) ? $natureza : '';
        $projetos = Projeto::query()->where('business_id', $this->empresa($request))->orderBy('titulo')->get(['id', 'titulo', 'valor_aprovado']);
        $projetoId = $projetos->contains('id', $projetoId) ? $projetoId : 0;

        return Inertia::render('Captacao/Aportes', [
            'filtros' => ['projeto' => $projetoId ?: null, 'natureza' => $natureza],
            'pode_editar' => $this->podeEditar($request),
            'naturezas' => Aporte::NATUREZAS,
            'projetos' => $projetos->map(fn (Projeto $p) => ['id' => (int) $p->id, 'titulo' => $p->titulo])->values()->all(),
            'fontes' => Fonte::query()->where('business_id', $this->empresa($request))->where('ativa', true)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Fonte $f) => ['id' => (int) $f->id, 'nome' => $f->nome])->values()->all(),
            'resumo' => Inertia::defer(fn () => $this->resumo($request, $projetoId)),
            'aportes' => Inertia::defer(fn () => $this->listar($request, $projetoId, $natureza)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regras($request), $this->mensagens());
        $horas = $dados['natureza'] === 'horas_voluntarias';

        $volta = redirect()->to('/captacao/aportes?projeto='.(int) $dados['projeto_id']);
        $feito = EnvioRepetido::umaVez($request, fn () => $this->lancar($request, $dados, $horas), true);

        return $feito === null ? $volta->with('warning', EnvioRepetido::AVISO.' Se são dois aportes iguais, escreva algo diferente na descrição.') : $volta->with('success', 'Aporte lançado.');
    }

    /** @param  array<string, mixed>  $dados */
    private function lancar(Request $request, array $dados, bool $horas): Aporte
    {
        $aporte = Aporte::query()->create([
            'business_id' => $this->empresa($request),
            'projeto_id' => (int) $dados['projeto_id'],
            'fonte_id' => $dados['fonte_id'] ?? null,
            'natureza' => $dados['natureza'],
            'contact_id' => $dados['contact_id'] ?? null,
            'descricao' => $dados['descricao'] ?? null,
            'valor' => $dados['valor'] ?? 0,
            'horas' => $horas ? $dados['horas'] : null,
            'recebido_em' => $dados['recebido_em'],
        ]);
        // US-CAPT-005: quem escuta (título no Financeiro, atrás de flag) relê o aporte pela empresa.
        AporteLancado::dispatch((int) $aporte->business_id, (int) $aporte->id, (int) $request->user()->id);

        return $aporte;
    }

    /** Não apaga: tira da lista com motivo, quem e quando (D4). Remover de novo não mexe em nada. */
    public function remover(Request $request, int $id): RedirectResponse
    {
        /** @var Aporte $aporte */
        $aporte = Aporte::query()->where('business_id', $this->empresa($request))->findOrFail($id);
        $this->exigirEdicao($request);
        $dados = $request->validate(
            ['motivo' => ['required', 'string', 'min:5', 'max:255']],
            ['motivo.required' => 'Diga por que o aporte sai da lista.', 'motivo.min' => 'Diga por que o aporte sai da lista.']
        );

        $titulo = null;
        if ($aporte->removido_em === null) {
            $titulo = DB::transaction(function () use ($aporte, $dados, $request) {
                $aporte->forceFill([
                    'removido_em' => now(),
                    'removido_motivo' => $dados['motivo'],
                    'removido_por' => (int) $request->user()->id,
                ])->save();

                // O título que este aporte lançou sai junto. Com recebimento, ele fica e a tela avisa.
                return app()->bound(CancelaTituloDaOrigem::class)
                    ? app(CancelaTituloDaOrigem::class)->cancelarDaOrigem((int) $aporte->business_id, AporteViraTitulo::ORIGEM, (int) $aporte->id,
                        'aporte retirado da Captação ('.$dados['motivo'].')', (int) $request->user()->id)
                    : null;
            });
        }
        $resposta = redirect()->to('/captacao/aportes?projeto='.(int) $aporte->projeto_id)->with('success', $titulo === CancelaTituloDaOrigem::CANCELADO
            ? 'Aporte retirado da lista e conta a receber cancelada no Financeiro.'
            : 'Aporte retirado da lista.');

        return $titulo === CancelaTituloDaOrigem::RECEBIDO
            ? $resposta->with('warning', 'O Financeiro já registrou o recebimento deste aporte. Se o dinheiro não entrou, estorne por lá.')
            : $resposta;
    }

    /**
     * Total captado contra o aprovado, por projeto. Uma conta só, no banco, sobre os aportes que
     * não foram removidos; `captado` soma o valor de todas as naturezas (bens, serviços e horas
     * entram pelo valor estimado) e `dinheiro` só o financeiro.
     *
     * @return list<array<string, mixed>>
     */
    private function resumo(Request $request, int $projetoId): array
    {
        $biz = $this->empresa($request);
        $somas = Aporte::query()->where('business_id', $biz)->whereNull('removido_em')
            ->when($projetoId > 0, fn ($q) => $q->where('projeto_id', $projetoId))
            ->groupBy('projeto_id')
            ->get([
                'projeto_id',
                DB::raw('SUM(valor) as captado'),
                DB::raw("SUM(CASE WHEN natureza = 'financeiro' THEN valor ELSE 0 END) as dinheiro"),
                DB::raw('SUM(COALESCE(horas, 0)) as horas'),
                DB::raw('COUNT(*) as quantos'),
            ])->keyBy('projeto_id');

        $projetos = Projeto::query()->where('business_id', $biz)
            ->when($projetoId > 0, fn ($q) => $q->whereKey($projetoId), fn ($q) => $q->whereIn('id', $somas->keys()->all()))
            ->orderBy('titulo')->get(['id', 'titulo', 'valor_aprovado']);

        return $projetos->map(function (Projeto $p) use ($somas) {
            $s = $somas->get($p->id);

            return [
                'projeto_id' => (int) $p->id,
                'titulo' => $p->titulo,
                'aprovado' => $p->valor_aprovado !== null ? (float) $p->valor_aprovado : null,
                'captado' => $s ? (float) $s->getAttribute('captado') : 0.0,
                'dinheiro' => $s ? (float) $s->getAttribute('dinheiro') : 0.0,
                'horas' => $s ? (float) $s->getAttribute('horas') : 0.0,
                'quantos' => $s ? (int) $s->getAttribute('quantos') : 0,
            ];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function listar(Request $request, int $projetoId, string $natureza): array
    {
        $biz = $this->empresa($request);
        $aportes = Aporte::query()->where('business_id', $biz)->whereNull('removido_em')
            ->when($projetoId > 0, fn ($q) => $q->where('projeto_id', $projetoId))
            ->when($natureza !== '', fn ($q) => $q->where('natureza', $natureza))
            ->orderByDesc('recebido_em')->orderByDesc('id')->limit(500)->get();

        $titulos = Projeto::query()->where('business_id', $biz)->whereIn('id', $aportes->pluck('projeto_id')->unique()->all())->pluck('titulo', 'id');
        $fontes = Fonte::query()->where('business_id', $biz)->whereIn('id', $aportes->pluck('fonte_id')->filter()->unique()->all())->pluck('nome', 'id');
        $ids = $aportes->pluck('contact_id')->filter()->map('intval')->unique()->values()->all();
        $doadores = $ids === [] ? collect() : Contact::query()->where('business_id', $biz)->whereIn('id', $ids)->pluck('name', 'id');

        return $aportes->map(fn (Aporte $a) => [
            'id' => (int) $a->id,
            'projeto_id' => (int) $a->projeto_id,
            'projeto' => (string) ($titulos[$a->projeto_id] ?? ''),
            'fonte' => $a->fonte_id !== null ? ($fontes[$a->fonte_id] ?? null) : null,
            'natureza' => $a->natureza,
            'doador' => $a->contact_id !== null ? ($doadores[$a->contact_id] ?? null) : null,
            'descricao' => $a->descricao,
            'valor' => (float) $a->valor,
            'horas' => $a->horas !== null ? (float) $a->horas : null,
            'recebido_em' => $a->recebido_em->toDateString(),
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function regras(Request $request): array
    {
        $biz = $this->empresa($request);
        $horas = $request->input('natureza') === 'horas_voluntarias';

        return [
            'projeto_id' => ['required', 'integer', Rule::exists('captacao_projetos', 'id')->where('business_id', $biz)],
            'fonte_id' => ['nullable', 'integer', Rule::exists('captacao_fontes', 'id')->where('business_id', $biz)],
            'natureza' => ['required', Rule::in(Aporte::NATUREZAS)],
            // D8: o doador é contato da empresa da sessão — a FK sozinha aceitaria o de outra empresa.
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)->whereNull('deleted_at')],
            'descricao' => [$horas ? 'required' : 'nullable', 'string', 'max:255'],
            // Horas de voluntário podem não ter valor estimado; dinheiro, bens e serviços têm valor.
            'valor' => $horas ? ['nullable', 'numeric', 'min:0', 'max:999999999999'] : ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'horas' => $horas ? ['required', 'numeric', 'gt:0', 'max:99999999'] : ['nullable'],
            'recebido_em' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    /** @return array<string, string> */
    private function mensagens(): array
    {
        return [
            'projeto_id.required' => 'Escolha o projeto que recebeu o aporte.',
            'projeto_id.exists' => 'Escolha um projeto desta empresa.',
            'fonte_id.exists' => 'Escolha uma fonte desta empresa.',
            'natureza.required' => 'Escolha o que entrou: dinheiro, bens, serviços ou horas.',
            'natureza.in' => 'Escolha o que entrou: dinheiro, bens, serviços ou horas.',
            'contact_id.exists' => 'O doador precisa ser um contato desta empresa.',
            'descricao.required' => 'Descreva o trabalho voluntário.',
            'valor.required' => 'Informe o valor.',
            'valor.gt' => 'O valor precisa ser maior que zero.',
            'valor.min' => 'O valor não pode ser negativo.',
            'horas.required' => 'Informe as horas de trabalho voluntário.',
            'horas.gt' => 'As horas precisam ser maiores que zero.',
            'recebido_em.required' => 'Informe quando o aporte entrou.',
            'recebido_em.before_or_equal' => 'O aporte não pode ter entrado no futuro.',
        ];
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