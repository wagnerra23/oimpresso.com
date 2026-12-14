<?php

namespace Modules\Nutricao\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\Assinatura\AssinaturaDeDocumento;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Modules\Nutricao\Entities\Antropometria;
use Modules\Nutricao\Entities\PlanoAlimentar;
use Modules\Nutricao\Entities\Recordatorio;
use Modules\Nutricao\Entities\PrescricaoSuplemento;
use Modules\Nutricao\Entities\TermoTelenutricao;
use Modules\Nutricao\Services\PrescricaoAssinavel;
use Modules\Nutricao\Entities\Registro;
use Modules\Nutricao\Services\NutricaoAcesso;
use Modules\Nutricao\Services\RegistroAssinavel;

/**
 * Prontuário nutricional (US-NUT-001/002/005 · ADR 0461 D4 · Res. CFN 594/2017).
 *
 *  - index:     pacientes cujo plano de cuidado tem o usuário como nutricionista (PT-01);
 *  - show:      prontuário (anamnese, diagnóstico nutricional, conduta, evolução) e antropometria (PT-03);
 *  - registrar: novo registro no prontuário (ou retificação de um anterior);
 *  - medir:     nova medida antropométrica.
 *
 * Plano, equipe e paciente vêm do LinhaCuidado, lidos só pelos Models e serviços dele. Quem não é
 * nutricionista ativo do plano → 404; nutricionista sem perfil CRN completo lê, mas não escreve (403).
 */
class ProntuarioController extends Controller
{
    public function __construct(
        private readonly NutricaoAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
    ) {}

    public function index(Request $request): Response
    {
        $planos = $this->acesso->planos($request->user())->with('linha')->orderByDesc('id')->get();
        $ids = $planos->pluck('id')->all();
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map('intval')->all());
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $biz = $this->empresa($request);
        /** @var array<int, array{total: int, ultimo: string|null}> $registros */
        $registros = Registro::query()->where('business_id', $biz)->whereIn('plano_id', $ids)
            ->selectRaw('plano_id, count(*) as total, max(created_at) as ultimo')->groupBy('plano_id')->toBase()->get()
            ->mapWithKeys(static fn (\stdClass $r) => [(int) $r->plano_id => ['total' => (int) $r->total, 'ultimo' => $r->ultimo !== null ? substr((string) $r->ultimo, 0, 10) : null]])
            ->all();
        $medidas = Antropometria::query()->where('business_id', $biz)->whereIn('plano_id', $ids)
            ->orderBy('medido_em')->orderBy('id')->get()->groupBy('plano_id');

        return Inertia::render('Nutricao/Index', [
            'pacientes' => $planos->map(function (Plano $p) use ($nomes, $registros, $medidas) {
                $ultima = $medidas->get($p->id)?->last();

                return [
                    'plano_id' => $p->id,
                    'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
                    'linha' => $p->linha->nome ?? '',
                    'situacao' => $p->situacao,
                    'registros' => $registros[$p->id]['total'] ?? 0,
                    'ultimo_registro' => $registros[$p->id]['ultimo'] ?? null,
                    'peso' => $ultima ? (float) $ultima->peso_kg : null,
                    'imc' => $ultima?->imc(),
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
        $medidas = Antropometria::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->orderBy('medido_em')->orderBy('id')->get();
        // Assinatura ICP-Brasil de cada registro (ADR 0472 · US-LC-018), pelo serviço único da linha.
        $assinavel = app(RegistroAssinavel::class);
        $hashes = $registros->mapWithKeys(fn (Registro $r) => [(int) $r->id => $assinavel->documentoDe($r, $plano)->hash()])->all();
        $assinaturas = app(AssinaturaDeDocumento::class)->ultimas('nutricao-registro', array_keys($hashes), (int) $plano->business_id, $hashes);
        $uid = (int) $user->getAuthIdentifier();

        return Inertia::render('Nutricao/Prontuario', [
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
            'tipos' => collect((array) config('nutricao.tipos_registro'))->map(fn ($r, $k) => ['tipo' => $k, 'rotulo' => $r])->values()->all(),
            'registros' => $registros->map(fn (Registro $r) => [
                'id' => $r->id,
                'tipo' => $r->tipo,
                'texto' => $r->texto,
                'retifica_id' => $r->retifica_id,
                'autor' => $r->autor !== null ? trim($r->autor->first_name.' '.$r->autor->last_name) : 'Usuário #'.$r->autor_id,
                'crn' => "CRN {$r->crn_registro}/{$r->crn_uf}",
                'em' => $r->created_at->toIso8601String(),
                'meu' => (int) $r->autor_id === $uid,
                'assinatura' => $assinaturas[$r->id] ?? ['situacao' => 'sem_assinatura', 'versao' => null],
            ])->values()->all(),
            'medidas' => $medidas->map(fn (Antropometria $m) => [
                'id' => $m->id,
                'medido_em' => $m->medido_em->toDateString(),
                'peso_kg' => (float) $m->peso_kg,
                'altura_cm' => (float) $m->altura_cm,
                'cintura_cm' => $m->cintura_cm !== null ? (float) $m->cintura_cm : null,
                'imc' => $m->imc(),
                'faixa_imc' => Antropometria::faixaImc($m->imc()),
                'observacao' => $m->observacao,
            ])->values()->all(),
            // US-NUT-003: últimos recordatórios e o plano alimentar vigente (por porções, sem TACO).
            'recordatorios' => Recordatorio::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
                ->orderByDesc('dia')->orderByDesc('id')->limit(10)->get()
                ->map(fn (Recordatorio $r) => ['id' => $r->id, 'dia' => $r->dia->toDateString(), 'itens' => $r->itens])->values()->all(),
            'plano_alimentar' => ($pa = PlanoAlimentar::vigenteDoPlano((int) $plano->id)) === null ? null : [
                'id' => $pa->id, 'vigente_desde' => $pa->vigente_desde->toDateString(), 'refeicoes' => $pa->refeicoes,
                'orientacao' => $pa->orientacao, 'crn' => "CRN {$pa->crn_registro}/{$pa->crn_uf}",
            ],
            'taco_liberada' => (bool) config('nutricao.taco_liberada'),
            // US-NUT-006: termo de telenutrição (versão atual do texto) e prescrições de suplementos.
            'termo_telenutricao' => [
                'versao' => (string) config('nutricao.termo_telenutricao.versao'),
                'texto' => (string) config('nutricao.termo_telenutricao.texto'),
                'aceite' => ($t = TermoTelenutricao::vigente((int) $plano->id)) === null ? null : ['aceito_em' => $t->aceito_em->toDateString(), 'forma' => $t->forma],
            ],
            'suplementos' => $this->suplementos($plano),
        ]);
    }

    public function registrar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeEscrever($plano, $user), 403, 'Só nutricionista com CRN cadastrado na equipe escreve no prontuário.');
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(Registro::tipos())],
            'texto' => ['required', 'string', 'min:3', 'max:10000'],
            'retifica_id' => ['nullable', 'integer'],
        ]);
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
            'retifica_id' => $dados['retifica_id'] ?? null,
            'autor_id' => (int) $user->getAuthIdentifier(),
            'crn_registro' => (string) $eu->registro,
            'crn_uf' => strtoupper((string) $eu->uf),
        ]);

        return back()->with('success', empty($dados['retifica_id']) ? 'Registro incluído no prontuário.' : 'Retificação incluída; o registro original continua no prontuário.');
    }

    public function medir(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeEscrever($plano, $user), 403, 'Só nutricionista com CRN cadastrado na equipe registra antropometria.');
        $f = (array) config('nutricao.faixas');
        $dados = $request->validate([
            'medido_em' => ['required', 'date', 'before_or_equal:today'],
            'peso_kg' => ['required', 'numeric', "between:{$f['peso_kg'][0]},{$f['peso_kg'][1]}"],
            'altura_cm' => ['required', 'numeric', "between:{$f['altura_cm'][0]},{$f['altura_cm'][1]}"],
            'cintura_cm' => ['nullable', 'numeric', "between:{$f['cintura_cm'][0]},{$f['cintura_cm'][1]}"],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], [
            'medido_em.before_or_equal' => 'A data da medida não pode ser no futuro.',
        ]);

        Antropometria::query()->create($dados + [
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'autor_id' => (int) $user->getAuthIdentifier(),
        ]);

        return back()->with('success', 'Medida registrada.');
    }

    /**
     * Prescrições de suplementos do plano (US-NUT-006), com a situação da assinatura ICP-Brasil.
     *
     * @return list<array<string, mixed>>
     */
    private function suplementos(Plano $plano): array
    {
        $prescricoes = PrescricaoSuplemento::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->orderByDesc('prescrito_em')->orderByDesc('id')->get();
        $assinavel = app(PrescricaoAssinavel::class);
        $hashes = $prescricoes->mapWithKeys(fn (PrescricaoSuplemento $p) => [(int) $p->id => $assinavel->documentoDe($p)->hash()])->all();
        $assinaturas = app(AssinaturaDeDocumento::class)->ultimas(PrescricaoAssinavel::ALVO, array_keys($hashes), (int) $plano->business_id, $hashes);

        return $prescricoes->map(fn (PrescricaoSuplemento $p) => [
            'id' => $p->id, 'prescrito_em' => $p->prescrito_em->toDateString(), 'itens' => $p->itens, 'orientacao' => $p->orientacao,
            'crn' => "CRN {$p->crn_registro}/{$p->crn_uf}", 'meu' => (int) $p->autor_id === (int) auth()->id(),
            'assinatura' => $assinaturas[$p->id] ?? ['situacao' => 'sem_assinatura', 'versao' => null],
        ])->values()->all();
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }
}