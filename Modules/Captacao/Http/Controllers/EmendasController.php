<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use App\Rules\BR\CpfCnpj;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Captacao\Entities\Emenda;
use Modules\Captacao\Entities\EmendaPendencia;
use Modules\Captacao\Entities\Fonte;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;

/**
 * Emendas parlamentares até o pagamento (US-CAPT-006 · ADR 0452, recorte do lote C2).
 *
 * Deputado, indicação (número, ano, data e objeto), beneficiária em texto (município ou entidade,
 * nome e CNPJ — mesma regra do proponente, D3), valor indicado e pago, situação da lista fechada
 * com a data da mudança, cadastro no SIGEF/SC Transferências e as pendências que o órgão aponta,
 * cada uma com prazo e data de resolução. Emenda de outra empresa responde 404; gravar exige
 * `captacao.editar`. O envio ao SIGEF continua no sistema do Estado. Valores saem como número.
 */
class EmendasController extends Controller
{
    private const CAMPOS = [
        'numero', 'ano', 'deputado_nome', 'deputado_partido', 'indicada_em', 'objeto', 'beneficiaria_tipo',
        'beneficiaria_nome', 'beneficiaria_cnpj', 'valor_indicado', 'valor_pago', 'sigef_numero',
        'sigef_cadastrada_em', 'prestacao_contas_ate', 'projeto_id', 'fonte_id',
    ];

    /** Situações em que uma pendência nova põe a emenda em "com pendência". */
    private const VAI_PARA_PENDENCIA = ['cadastrada_sigef', 'em_analise'];

    public function index(Request $request): Response
    {
        $biz = $this->empresa($request);
        $q = trim((string) $request->query('q', ''));
        $situacao = (string) $request->query('situacao', '');
        $situacao = in_array($situacao, Emenda::SITUACOES, true) ? $situacao : '';
        // Vindo do projeto ou da fonte (US-CAPT-008): só ids da empresa da sessão valem como filtro.
        $projetoId = (int) $request->query('projeto', 0);
        $projetoId = $projetoId > 0 && Projeto::query()->where('business_id', $biz)->whereKey($projetoId)->exists() ? $projetoId : 0;
        $fonteId = (int) $request->query('fonte', 0);
        $fonteId = $fonteId > 0 && Fonte::query()->where('business_id', $biz)->whereKey($fonteId)->exists() ? $fonteId : 0;

        return Inertia::render('Captacao/Emendas', [
            'filtros' => ['q' => $q, 'situacao' => $situacao, 'projeto' => $projetoId ?: null, 'fonte' => $fonteId ?: null],
            'pode_editar' => $this->podeEditar($request),
            'situacoes' => Emenda::SITUACOES,
            'beneficiarias' => Emenda::BENEFICIARIAS,
            'projetos' => Projeto::query()->where('business_id', $biz)->orderBy('titulo')->get(['id', 'titulo'])
                ->map(fn (Projeto $p) => ['id' => (int) $p->id, 'nome' => $p->titulo])->values()->all(),
            'fontes' => Fonte::query()->where('business_id', $biz)->where('tipo', 'emenda_parlamentar')->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Fonte $f) => ['id' => (int) $f->id, 'nome' => $f->nome])->values()->all(),
            'emendas' => Inertia::defer(fn () => $this->listar($biz, $q, $situacao, $projetoId, $fonteId)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regras($request), $this->mensagens());

        Emenda::query()->create($this->campos($dados) + [
            'business_id' => $this->empresa($request),
            'situacao' => 'indicada',
            'situacao_desde' => now()->toDateString(),
            'created_by' => (int) $request->user()->id,
        ]);

        return redirect()->to('/captacao/emendas')->with('success', 'Emenda cadastrada.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $emenda = $this->daEmpresa($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regras($request, $emenda), $this->mensagens());

        $emenda->fill($this->campos($dados))->save();

        return redirect()->to('/captacao/emendas')->with('success', 'Emenda atualizada.');
    }

    /**
     * Troca a situação e grava a data da mudança; repetir a mesma não mexe na data. "Cadastrada no
     * SIGEF" pede o número do cadastro e "paga" pede o valor pago — que podem vir junto.
     */
    public function situacao(Request $request, int $id): RedirectResponse
    {
        $emenda = $this->daEmpresa($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'situacao' => ['required', Rule::in(Emenda::SITUACOES)],
            'sigef_numero' => ['nullable', 'string', 'max:60'],
            'sigef_cadastrada_em' => ['nullable', 'date'],
            'valor_pago' => ['nullable', 'numeric', 'gt:0', 'max:999999999999'],
        ], [
            'situacao.required' => 'Escolha a situação.',
            'situacao.in' => 'Escolha a situação.',
            'valor_pago.gt' => 'O valor pago precisa ser maior que zero.',
        ]);

        $extra = array_filter([
            'sigef_numero' => $dados['sigef_numero'] ?? null,
            'sigef_cadastrada_em' => $dados['sigef_cadastrada_em'] ?? null,
            'valor_pago' => $dados['valor_pago'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        if ($dados['situacao'] === 'cadastrada_sigef' && ($extra['sigef_numero'] ?? $emenda->sigef_numero) === null) {
            throw ValidationException::withMessages(['sigef_numero' => 'Informe o número do cadastro no SIGEF/SC Transferências.']);
        }
        if ($dados['situacao'] === 'paga' && ($extra['valor_pago'] ?? $emenda->valor_pago) === null) {
            throw ValidationException::withMessages(['valor_pago' => 'Informe o valor que foi pago.']);
        }

        if ($emenda->situacao !== $dados['situacao']) {
            $extra += ['situacao' => $dados['situacao'], 'situacao_desde' => now()->toDateString()];
        }
        if ($extra !== []) {
            $emenda->forceFill($extra)->save();
        }

        return redirect()->to('/captacao/emendas')->with('success', 'Situação da emenda atualizada.');
    }
    /** Pendência apontada pelo órgão. Na fase de cadastro ou análise, a emenda passa a "com pendência". */
    public function pendencia(Request $request, int $id): RedirectResponse
    {
        $emenda = $this->daEmpresa($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate(
            ['descricao' => ['required', 'string', 'max:255'], 'prazo' => ['nullable', 'date']],
            ['descricao.required' => 'Descreva o que o órgão pediu.']
        );

        DB::transaction(function () use ($request, $emenda, $dados) {
            EmendaPendencia::query()->create([
                'business_id' => $this->empresa($request),
                'emenda_id' => (int) $emenda->id,
                'descricao' => $dados['descricao'],
                'prazo' => $dados['prazo'] ?? null,
                'created_by' => (int) $request->user()->id,
            ]);
            if (in_array($emenda->situacao, self::VAI_PARA_PENDENCIA, true)) {
                $emenda->forceFill(['situacao' => 'com_pendencia', 'situacao_desde' => now()->toDateString()])->save();
            }
        });

        return redirect()->to('/captacao/emendas')->with('success', 'Pendência registrada.');
    }

    /** Marca a pendência como resolvida (não apaga). Resolver de novo não mexe na data. */
    public function resolver(Request $request, int $id, int $pendenciaId): RedirectResponse
    {
        $emenda = $this->daEmpresa($request, $id);
        $this->exigirEdicao($request);
        /** @var EmendaPendencia $pendencia */
        $pendencia = EmendaPendencia::query()->where('business_id', $this->empresa($request))
            ->where('emenda_id', $emenda->id)->findOrFail($pendenciaId);

        if ($pendencia->resolvida_em === null) {
            $pendencia->forceFill(['resolvida_em' => now()->toDateString()])->save();
        }

        return redirect()->to('/captacao/emendas')->with('success', 'Pendência resolvida.');
    }

    /** @return list<array<string, mixed>> */
    private function listar(int $biz, string $q, string $situacao, int $projetoId = 0, int $fonteId = 0): array
    {
        $query = Emenda::query()->where('business_id', $biz)->with(['pendencias' => fn ($p) => $p->orderBy('id')])
            ->orderByDesc('ano')->orderByDesc('updated_at');
        if ($projetoId > 0) {
            $query->where('projeto_id', $projetoId);
        }
        if ($fonteId > 0) {
            $query->where('fonte_id', $fonteId);
        }
        if ($situacao !== '') {
            $query->where('situacao', $situacao);
        }
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('numero', 'like', "%{$q}%")->orWhere('deputado_nome', 'like', "%{$q}%")
                ->orWhere('beneficiaria_nome', 'like', "%{$q}%")->orWhere('sigef_numero', 'like', "%{$q}%"));
        }
        $emendas = $query->limit(500)->get();
        $projetos = Projeto::query()->where('business_id', $biz)->whereIn('id', $emendas->pluck('projeto_id')->filter()->unique()->all())->pluck('titulo', 'id');

        return $emendas->map(fn (Emenda $e) => [
            'id' => (int) $e->id,
            'numero' => $e->numero,
            'ano' => (int) $e->ano,
            'deputado_nome' => $e->deputado_nome,
            'deputado_partido' => $e->deputado_partido,
            'indicada_em' => $e->indicada_em?->toDateString(),
            'objeto' => $e->objeto,
            'beneficiaria_tipo' => $e->beneficiaria_tipo,
            'beneficiaria_nome' => $e->beneficiaria_nome,
            'beneficiaria_cnpj' => $e->beneficiaria_cnpj,
            'valor_indicado' => (float) $e->valor_indicado,
            'valor_pago' => $e->valor_pago !== null ? (float) $e->valor_pago : null,
            'situacao' => $e->situacao,
            'situacao_desde' => $e->situacao_desde?->toDateString(),
            'sigef_numero' => $e->sigef_numero,
            'sigef_cadastrada_em' => $e->sigef_cadastrada_em?->toDateString(),
            'prestacao_contas_ate' => $e->prestacao_contas_ate?->toDateString(),
            'projeto_id' => $e->projeto_id !== null ? (int) $e->projeto_id : null,
            'projeto' => $e->projeto_id !== null ? ($projetos[$e->projeto_id] ?? null) : null,
            'fonte_id' => $e->fonte_id !== null ? (int) $e->fonte_id : null,
            'pendencias' => $e->pendencias->map(fn (EmendaPendencia $p) => [
                'id' => (int) $p->id,
                'descricao' => $p->descricao,
                'prazo' => $p->prazo?->toDateString(),
                'resolvida_em' => $p->resolvida_em?->toDateString(),
            ])->values()->all(),
        ])->values()->all();
    }

    /** Emenda da empresa da sessão; de outra empresa → 404. */
    private function daEmpresa(Request $request, int $id): Emenda
    {
        /** @var Emenda $e */
        $e = Emenda::query()->where('business_id', $this->empresa($request))->findOrFail($id);

        return $e;
    }

    /** @return array<string, mixed> */
    private function regras(Request $request, ?Emenda $emenda = null): array
    {
        $biz = $this->empresa($request);

        return [
            'numero' => ['required', 'string', 'max:30',
                Rule::unique('captacao_emendas', 'numero')->where('business_id', $biz)->where('ano', (int) $request->input('ano'))->ignore($emenda?->id)],
            'ano' => ['required', 'integer', 'min:2000', 'max:2100'],
            'deputado_nome' => ['required', 'string', 'max:191'],
            'deputado_partido' => ['nullable', 'string', 'max:20'],
            'indicada_em' => ['nullable', 'date'],
            'objeto' => ['nullable', 'string', 'max:5000'],
            'beneficiaria_tipo' => ['required', Rule::in(Emenda::BENEFICIARIAS)],
            'beneficiaria_nome' => ['required', 'string', 'max:191'],
            'beneficiaria_cnpj' => ['nullable', 'string', 'max:18',
                'regex:/^[0-9A-Z]{2}\.?[0-9A-Z]{3}\.?[0-9A-Z]{3}\/?[0-9A-Z]{4}-?[0-9]{2}$/', new CpfCnpj()],
            'valor_indicado' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'valor_pago' => ['nullable', 'numeric', 'gt:0', 'max:999999999999'],
            'sigef_numero' => ['nullable', 'string', 'max:60'],
            'sigef_cadastrada_em' => ['nullable', 'date'],
            'prestacao_contas_ate' => ['nullable', 'date'],
            'projeto_id' => ['nullable', 'integer', Rule::exists('captacao_projetos', 'id')->where('business_id', $biz)],
            'fonte_id' => ['nullable', 'integer', Rule::exists('captacao_fontes', 'id')->where('business_id', $biz)],
        ];
    }

    /** @return array<string, string> */
    private function mensagens(): array
    {
        return [
            'numero.required' => 'Informe o número da emenda.',
            'numero.unique' => 'Já existe uma emenda com este número neste ano.',
            'ano.required' => 'Informe o ano da emenda.',
            'deputado_nome.required' => 'Informe o deputado autor da emenda.',
            'beneficiaria_tipo.required' => 'Diga se a beneficiária é município ou entidade.',
            'beneficiaria_tipo.in' => 'Diga se a beneficiária é município ou entidade.',
            'beneficiaria_nome.required' => 'Informe o município ou a entidade beneficiária.',
            'beneficiaria_cnpj.regex' => 'CNPJ inválido.',
            'valor_indicado.required' => 'Informe o valor indicado.',
            'valor_indicado.gt' => 'O valor indicado precisa ser maior que zero.',
            'valor_pago.gt' => 'O valor pago precisa ser maior que zero.',
            'projeto_id.exists' => 'Escolha um projeto desta empresa.',
            'fonte_id.exists' => 'Escolha uma fonte desta empresa.',
        ];
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    private function campos(array $dados): array
    {
        return array_intersect_key($dados, array_flip(self::CAMPOS));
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