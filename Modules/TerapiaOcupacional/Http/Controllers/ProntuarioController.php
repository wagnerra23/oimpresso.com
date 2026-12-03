<?php

namespace Modules\TerapiaOcupacional\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Modules\TerapiaOcupacional\Entities\Aplicacao;
use Modules\TerapiaOcupacional\Entities\Registro;
use Modules\TerapiaOcupacional\Services\Instrumentos\CatalogoFuncional;
use Modules\TerapiaOcupacional\Services\Instrumentos\PontuacaoFuncional;
use Modules\TerapiaOcupacional\Services\Instrumentos\RespostaInvalidaException;
use Modules\TerapiaOcupacional\Services\Pacing\PainelDePacing;
use Modules\TerapiaOcupacional\Services\SecaoFuncionalDoLaudo;
use Modules\TerapiaOcupacional\Services\Telessaude\TermosDeTelessaude;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso;

/**
 * Prontuário de TO (US-TO-001/002/003 · ADR 0461 D4 · Res. COFFITO 415/2012).
 *
 *  - index:     pacientes cujo plano de cuidado tem o usuário como terapeuta ocupacional (PT-01);
 *  - show:      prontuário, instrumentos com gráfico e a prévia da seção funcional do laudo (PT-03);
 *  - registrar: novo registro assinado (perfil ocupacional, diagnóstico, prognóstico, evolução) ou retificação;
 *  - aplicar:   nova aplicação do WHODAS 2.0 (12 ou 36), Barthel ou Lawton, pontuada no servidor.
 *
 * Plano, equipe e paciente vêm do LinhaCuidado, lidos só pelos Models e serviços dele. Quem não é TO ativo
 * do plano → 404; TO sem perfil CREFITO completo lê, mas não escreve (403).
 */
class ProntuarioController extends Controller
{
    public function __construct(
        private readonly TerapiaOcupacionalAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
        private readonly PontuacaoFuncional $pontuacao,
        private readonly SecaoFuncionalDoLaudo $secao,
        private readonly TermosDeTelessaude $termos,
        private readonly PainelDePacing $pacing,
    ) {}

    public function index(Request $request): Response
    {
        $planos = $this->acesso->planos($request->user())->with('linha')->orderByDesc('id')->get();
        $ids = $planos->pluck('id')->all();
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map('intval')->all());
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $biz = (int) $request->session()->get('user.business_id');
        /** @var array<int, array{total: int, ultimo: string|null}> $registros */
        $registros = Registro::query()->where('business_id', $biz)->whereIn('plano_id', $ids)
            ->selectRaw('plano_id, count(*) as total, max(created_at) as ultimo')->groupBy('plano_id')->toBase()->get()
            ->mapWithKeys(static fn (\stdClass $r) => [(int) $r->plano_id => ['total' => (int) $r->total, 'ultimo' => $r->ultimo !== null ? substr((string) $r->ultimo, 0, 10) : null]])
            ->all();
        $aplicacoes = Aplicacao::query()->where('business_id', $biz)->whereIn('plano_id', $ids)
            ->orderBy('aplicado_em')->orderBy('id')->get()->groupBy('plano_id');

        return Inertia::render('TerapiaOcupacional/Index', [
            'pacientes' => $planos->map(function (Plano $p) use ($nomes, $registros, $aplicacoes) {
                $doPlano = $aplicacoes->get($p->id);
                $whodas = $doPlano?->filter(fn (Aplicacao $a) => str_starts_with($a->instrumento, 'whodas'))->last();

                return [
                    'plano_id' => $p->id,
                    'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
                    'linha' => $p->linha->nome ?? '',
                    'situacao' => $p->situacao,
                    'registros' => $registros[$p->id]['total'] ?? 0,
                    'ultimo_registro' => $registros[$p->id]['ultimo'] ?? null,
                    'aplicacoes' => $doPlano?->count() ?? 0,
                    'whodas_percentual' => $whodas !== null ? (float) $whodas->percentual : null,
                    'whodas_em' => $whodas?->aplicado_em->toDateString(),
                ];
            })->values()->all(),
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $plano->load('linha');
        $eu = $this->acesso->membro($plano, $user);

        $registros = Registro::query()->with('autor:id,first_name,last_name')
            ->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get();
        $aplicacoes = Aplicacao::query()->with('autor:id,first_name,last_name')
            ->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->orderBy('aplicado_em')->orderBy('id')->get();
        $liberados = CatalogoFuncional::liberados();

        return Inertia::render('TerapiaOcupacional/ProntuarioTo', [
            'plano' => [
                'id' => $plano->id,
                'titulo' => $plano->titulo,
                'linha' => $plano->linha->nome ?? '',
                'paciente' => $this->pacientes->nome($plano->paciente_id) ?? 'Paciente #'.$plano->paciente_id,
                'situacao' => $plano->situacao,
                'inicio' => $plano->inicio->toDateString(),
            ],
            'perfil' => [
                'conselho' => $eu?->conselho,
                'registro' => $eu?->registro,
                'uf' => $eu?->uf,
                'pode_escrever' => $this->acesso->podeEscrever($plano, $user),
            ],
            'tipos' => collect((array) config('terapiaocupacional.tipos_registro'))->map(fn ($r, $k) => ['tipo' => $k, 'rotulo' => $r])->values()->all(),
            'registros' => $registros->map(fn (Registro $r) => [
                'id' => $r->id,
                'tipo' => $r->tipo,
                'texto' => $r->texto,
                'modalidade' => $r->modalidade,
                'retifica_id' => $r->retifica_id,
                'autor' => $r->autor !== null ? trim($r->autor->first_name.' '.$r->autor->last_name) : 'Usuário #'.$r->autor_id,
                'crefito' => "CREFITO {$r->crefito_registro}/{$r->crefito_uf}",
                'assinatura' => substr($r->assinatura_hash, 0, 12),
                'assinatura_confere' => $r->assinaturaConfere(),
                'guardar_ate' => $r->guardar_ate->toDateString(),
                'em' => $r->created_at->toIso8601String(),
            ])->values()->all(),
            'instrumentos' => array_map(static fn (string $i) => [
                'codigo' => $i,
                'rotulo' => CatalogoFuncional::rotulo($i),
                'maior_e_pior' => CatalogoFuncional::maiorEPior($i),
                'itens' => CatalogoFuncional::itens($i),
            ], $liberados),
            'aplicacoes' => $aplicacoes->map(fn (Aplicacao $a) => [
                'id' => $a->id,
                'instrumento' => $a->instrumento,
                'aplicado_em' => $a->aplicado_em->toDateString(),
                'momento' => $a->momento,
                'trabalha' => $a->trabalha,
                'escore' => (float) $a->escore,
                'minimo' => (float) $a->escore_minimo,
                'maximo' => (float) $a->escore_maximo,
                'percentual' => (float) $a->percentual,
                'detalhe' => (object) $a->detalhe,
                'autor' => $a->autor !== null ? trim($a->autor->first_name.' '.$a->autor->last_name) : 'Usuário #'.$a->autor_id,
            ])->values()->all(),
            'secao' => $this->secao->resumo((int) $plano->business_id, (int) $plano->paciente_id),
            // US-TO-005: modalidades do registro e o termo de telessaúde do plano.
            'modalidades' => collect((array) config('terapiaocupacional.modalidades'))->map(fn ($r, $k) => ['modalidade' => $k, 'rotulo' => $r])->values()->all(),
            'termo' => $this->pacing->termo($plano),
            // US-TO-004: cota, últimos 28 dias do diário e alertas de pico seguido de queda.
            'pacing' => $this->pacing->painel($plano),
        ]);
    }

    public function registrar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeEscrever($plano, $user), 403, 'Só terapeuta ocupacional com CREFITO cadastrado na equipe escreve no prontuário.');
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(Registro::tipos())],
            'texto' => ['required', 'string', 'min:3', 'max:10000'],
            'retifica_id' => ['nullable', 'integer'],
            'modalidade' => ['nullable', Rule::in(array_keys((array) config('terapiaocupacional.modalidades')))],
        ]);
        $modalidade = (string) ($dados['modalidade'] ?? 'presencial');
        $termo = null;
        if ($modalidade !== 'presencial') {
            $termo = $this->termos->vigentePara((int) $plano->business_id, (int) $plano->id, $modalidade);
            if ($termo === null) {
                throw ValidationException::withMessages(['modalidade' => 'Sem termo de telessaúde aceito pelo paciente para esta modalidade ('.TermosDeTelessaude::REFERENCIA_NORMA.').']);
            }
        }
        if (! empty($dados['retifica_id'])) {
            $original = Registro::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
                ->whereKey((int) $dados['retifica_id'])->first();
            if ($original === null) {
                throw ValidationException::withMessages(['retifica_id' => 'O registro a retificar não é deste prontuário.']);
            }
            $dados['tipo'] = $original->tipo;
        }
        $eu = $this->acesso->membro($plano, $user);

        Registro::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'tipo' => $dados['tipo'],
            'texto' => $dados['texto'],
            'modalidade' => $modalidade,
            'termo_id' => $termo?->id,
            'retifica_id' => $dados['retifica_id'] ?? null,
            'autor_id' => (int) $user->getAuthIdentifier(),
            'crefito_registro' => (string) $eu?->registro,
            'crefito_uf' => strtoupper((string) $eu?->uf),
        ]);

        return back()->with('success', empty($dados['retifica_id']) ? 'Registro assinado e incluído no prontuário.' : 'Retificação assinada; o registro original continua no prontuário.');
    }

    public function aplicar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeEscrever($plano, $user), 403, 'Só terapeuta ocupacional com CREFITO cadastrado na equipe aplica instrumento.');
        $dados = $request->validate([
            'instrumento' => ['required', Rule::in(CatalogoFuncional::liberados())],
            'aplicado_em' => ['required', 'date', 'before_or_equal:today'],
            'momento' => ['nullable', 'string', 'max:40'],
            'trabalha' => ['nullable', 'boolean'],
            'respostas' => ['required', 'array'],
        ], [
            'instrumento.in' => 'Instrumento indisponível nesta instalação.',
            'aplicado_em.before_or_equal' => 'A data da aplicação não pode ser no futuro.',
        ]);
        $trabalha = array_key_exists('trabalha', $dados) && $dados['trabalha'] !== null ? (bool) $dados['trabalha'] : null;
        try {
            // Lido cru do request: o validator troca o ponto dos códigos (D1.1) por marcador nas chaves.
            $r = $this->pontuacao->pontuar($dados['instrumento'], (array) $request->input('respostas', []), $trabalha);
        } catch (RespostaInvalidaException $e) {
            throw ValidationException::withMessages([$e->campo => $e->getMessage()]);
        }
        $eu = $this->acesso->membro($plano, $user);

        Aplicacao::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'instrumento' => $dados['instrumento'],
            'aplicado_em' => $dados['aplicado_em'],
            'momento' => $dados['momento'] ?? null,
            'trabalha' => $dados['instrumento'] === 'whodas36' ? $trabalha : null,
            'respostas' => $r['respostas'],
            'escore' => $r['escore'],
            'escore_minimo' => $r['minimo'],
            'escore_maximo' => $r['maximo'],
            'percentual' => $r['percentual'],
            'detalhe' => $r['detalhe'],
            'autor_id' => (int) $user->getAuthIdentifier(),
            'crefito_registro' => (string) $eu?->registro,
            'crefito_uf' => strtoupper((string) $eu?->uf),
        ]);

        return back()->with('success', CatalogoFuncional::rotulo($dados['instrumento']).' registrado.');
    }
}