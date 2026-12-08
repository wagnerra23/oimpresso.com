<?php

namespace Modules\EducacaoFisica\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\EducacaoFisica\Entities\AjusteDose;
use Modules\EducacaoFisica\Entities\Bateria;
use Modules\EducacaoFisica\Entities\Matricula;
use Modules\EducacaoFisica\Entities\Passagem;
use Modules\EducacaoFisica\Entities\PlanoIndividual;
use Modules\EducacaoFisica\Entities\Turma;
use Modules\EducacaoFisica\Services\DadosDaFisio;
use Modules\EducacaoFisica\Services\EducacaoFisicaAcesso;
use Modules\EducacaoFisica\Services\MotorDose;
use Modules\EducacaoFisica\Services\Turmas;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Acompanhamento do educador físico (US-EF-001/002/003 · ADR 0461 · Res. CONFEF 542/2024).
 *
 *  - index:          pacientes cujo plano de cuidado tem o usuário como educador físico (ou fisio do pilates) — PT-01;
 *  - show:           passagem da fisio, plano individual assinado, dose em vigor e ajustes — PT-03;
 *  - receber:        passagem da fisio (resumo de alta, restrições, encaminhamento anexado);
 *  - encaminhamento: o arquivo do encaminhamento, só para quem acompanha o plano;
 *  - prescrever:     plano individual assinado com o termo de consentimento (exige passagem);
 *  - ajustar:        decisão sobre a sugestão do motor de dose (o servidor recalcula a sugestão).
 *
 * Plano, equipe e paciente vêm do LinhaCuidado; o resumo da fisio e a dor do app vêm do Fisio — todos
 * lidos só pelos Models e serviços do dono (SCOPE.md). Fora da equipe → 404; sem perfil do conselho
 * completo, lê mas não grava (403).
 */
class AcompanhamentoController extends Controller
{
    public function __construct(
        private readonly EducacaoFisicaAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
        private readonly DadosDaFisio $fisio,
        private readonly MotorDose $motor,
        private readonly Turmas $turmas,
    ) {}

    public function index(Request $request): Response
    {
        $planos = $this->acesso->planos($request->user())->with('linha')->orderByDesc('id')->get();
        $ids = $planos->pluck('id')->all();
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map('intval')->all());
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $biz = (int) $request->session()->get('user.business_id');
        $passagens = Passagem::query()->where('business_id', $biz)->whereIn('plano_id', $ids)->pluck('plano_id')->map('intval')->unique()->all();
        $vigentes = PlanoIndividual::query()->where('business_id', $biz)->whereIn('plano_id', $ids)->orderBy('id')->get()->keyBy('plano_id');
        $ajustes = AjusteDose::query()->where('business_id', $biz)->whereIn('plano_id', $ids)->where('decisao', 'aprovada')
            ->orderBy('id')->get()->keyBy('plano_individual_id');

        return Inertia::render('EducacaoFisica/Index', [
            'pacientes' => $planos->map(function (Plano $p) use ($nomes, $passagens, $vigentes, $ajustes) {
                /** @var PlanoIndividual|null $pi */
                $pi = $vigentes->get($p->id);
                $dose = $pi !== null ? $this->dose($pi, $ajustes->get($pi->id)) : null;

                return [
                    'plano_id' => $p->id,
                    'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
                    'linha' => $p->linha->nome ?? '',
                    'situacao' => $p->situacao,
                    'passagem' => in_array($p->id, $passagens, true),
                    'modalidade' => $pi?->modalidade,
                    'volume_min' => $dose['volume_min'] ?? null,
                    'nivel' => $dose['nivel'] ?? null,
                    'valido_ate' => $pi?->valido_ate?->toDateString(),
                    'vencido' => $pi?->vencido() ?? false,
                ];
            })->values()->all(),
            'modalidades' => $this->rotulosModalidades(),
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $plano->load('linha');
        $eu = $this->acesso->membro($plano, $user);

        $passagens = Passagem::query()->with('recebedor:id,first_name,last_name')
            ->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('id')->get();
        $planosInd = PlanoIndividual::query()->with('assinante:id,first_name,last_name')
            ->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('id')->get();
        $vigente = $planosInd->first();
        $ajustes = $vigente === null ? collect() : AjusteDose::query()->with('autor:id,first_name,last_name')
            ->where('business_id', $plano->business_id)->where('plano_individual_id', $vigente->id)->orderByDesc('id')->get();
        $dose = $vigente !== null ? $this->dose($vigente, $ajustes->firstWhere('decisao', 'aprovada')) : null;

        // Prévia da sugestão (partial reload com dor_24h e borg): só leitura, a gravação recalcula no servidor.
        $sugestao = null;
        if ($vigente !== null && $dose !== null && $request->filled(['dor_24h', 'borg'])) {
            $sugestao = $this->sugerir($vigente, $dose, (int) $request->query('dor_24h'), (int) $request->query('borg'));
        }

        return Inertia::render('EducacaoFisica/Acompanhamento', [
            'plano' => [
                'id' => $plano->id,
                'titulo' => $plano->titulo,
                'linha' => $plano->linha->nome ?? '',
                'paciente' => $this->pacientes->nome($plano->paciente_id) ?? 'Paciente #'.$plano->paciente_id,
                'situacao' => $plano->situacao,
                'inicio' => $plano->inicio->toDateString(),
            ],
            'perfil' => [
                'papel' => $eu?->papel,
                'conselho' => $eu?->conselho,
                'registro' => $eu?->registro,
                'uf' => $eu?->uf,
                'pode_prescrever' => $this->acesso->podePrescrever($plano, $user),
                'modalidades' => $this->acesso->modalidadesDo($eu),
            ],
            'modalidades' => $this->rotulosModalidades(),
            'termo' => ['versao' => (string) config('educacaofisica.termo.versao'), 'texto' => (string) config('educacaofisica.termo.texto')],
            'distancia_dias' => (int) config('educacaofisica.distancia_dias'),
            'resumo_fisio' => $this->fisio->resumoDeAlta($plano->paciente_id),
            'dor_app' => $this->fisio->dor24h($plano->paciente_id),
            'passagens' => $passagens->map(fn (Passagem $p) => [
                'id' => $p->id,
                'resumo_alta' => $p->resumo_alta,
                'restricoes' => (array) $p->restricoes,
                'encaminhamento_nome' => $p->encaminhamento_nome,
                'fisio_assinado_em' => $p->fisio_assinado_em?->toIso8601String(),
                'recebido_por' => $p->recebedor !== null ? trim($p->recebedor->first_name.' '.$p->recebedor->last_name) : 'Usuário #'.$p->recebido_por,
                'em' => $p->created_at->toIso8601String(),
            ])->values()->all(),
            'planos' => $planosInd->map(fn (PlanoIndividual $pi) => [
                'id' => $pi->id,
                'substitui_id' => $pi->substitui_id,
                'modalidade' => $pi->modalidade,
                'objetivo' => $pi->objetivo,
                'frequencia_semanal' => $pi->frequencia_semanal,
                'volume_min' => $pi->volume_min,
                'nivel' => $pi->nivel,
                'borg_alvo_min' => $pi->borg_alvo_min,
                'borg_alvo_max' => $pi->borg_alvo_max,
                'dor_base' => $pi->dor_base,
                'a_distancia' => $pi->a_distancia,
                'valido_ate' => $pi->valido_ate?->toDateString(),
                'vencido' => $pi->vencido(),
                'termo_canal' => $pi->termo_canal,
                'termo_versao' => $pi->termo_versao,
                'assinado_por' => $pi->assinante !== null ? trim($pi->assinante->first_name.' '.$pi->assinante->last_name) : 'Usuário #'.$pi->assinado_por,
                'conselho' => "{$pi->conselho} {$pi->registro}/{$pi->uf}",
                'assinado_em' => $pi->assinado_em->toIso8601String(),
                'assinatura_confere' => $pi->assinaturaConfere(),
            ])->values()->all(),
            'dose' => $dose,
            // US-EF-004: baterias em ordem de data, dor de 24 h do check-in do app e situação da reavaliação.
            'baterias' => ($baterias = Bateria::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
                ->orderBy('aplicada_em')->orderBy('id')->get())->map(fn (Bateria $b) => [
                    'id' => $b->id, 'aplicada_em' => $b->aplicada_em->toDateString(), 'tc6_m' => $b->tc6_m,
                    'sentar_levantar_30s' => $b->sentar_levantar_30s, 'tug_s' => $b->tug_s !== null ? (float) $b->tug_s : null,
                    'borg' => $b->borg, 'dor_antes' => $b->dor_antes, 'dor_depois' => $b->dor_depois, 'observacao' => $b->observacao,
                    'dor_24h' => $this->fisio->dorNoDia($plano->paciente_id, $b->aplicada_em->copy()->addDay()->toDateString()),
                ])->values()->all(),
            'reavaliacao' => Bateria::reavaliacao($baterias->last()?->aplicada_em),
            // US-EF-005: turmas da grade e matrículas do paciente (espera, faltas seguidas, retomar).
            'turmas' => Turma::query()->where('business_id', $plano->business_id)->where('ativa', true)->orderBy('dia_semana')->orderBy('horario')->get()
                ->map(fn (Turma $t) => ['id' => $t->id, 'nome' => $t->nome, 'modalidade' => $t->modalidade, 'dia_semana' => $t->dia_semana,
                    'horario' => substr((string) $t->horario, 0, 5), 'vagas' => $t->vagas, 'ocupadas' => $t->ocupadas()])->values()->all(),
            'matriculas' => Matricula::query()->with('turma')->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
                ->where('situacao', '!=', Matricula::SAIU)->orderBy('id')->get()
                ->map(function (Matricula $m) {
                    $faltas = $this->turmas->faltasSeguidas($m, $m->turma);

                    return ['id' => $m->id, 'turma' => $m->turma->nome, 'turma_id' => $m->turma_id, 'situacao' => $m->situacao,
                        'posicao' => $this->turmas->posicao($m), 'faltas_seguidas' => $faltas,
                        'retomar' => $faltas >= (int) config('educacaofisica.retomada_faltas', 2)];
                })->values()->all(),
            'ajustes' => $ajustes->map(fn (AjusteDose $a) => [
                'id' => $a->id,
                'dor_base' => $a->dor_base,
                'dor_24h' => $a->dor_24h,
                'borg' => $a->borg,
                'regra' => $a->regra,
                'volume_de' => $a->volume_de,
                'volume_para' => $a->volume_para,
                'nivel_de' => $a->nivel_de,
                'nivel_para' => $a->nivel_para,
                'decisao' => $a->decisao,
                'nota' => $a->nota,
                'autor' => $a->autor !== null ? trim($a->autor->first_name.' '.$a->autor->last_name) : 'Usuário #'.$a->autor_id,
                'em' => $a->created_at->toIso8601String(),
            ])->values()->all(),
            'sugestao' => $sugestao,
        ]);
    }

    public function receber(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podePrescrever($plano, $user), 403, 'Só profissional com CREF (ou CREFITO no pilates) cadastrado na equipe recebe a passagem.');
        $cfg = (array) config('educacaofisica.encaminhamento');
        $dados = $request->validate([
            'resumo_alta' => ['required', 'string', 'min:10', 'max:10000'],
            'restricoes' => ['nullable', 'array', 'max:20'],
            'restricoes.*' => ['string', 'min:2', 'max:200'],
            'encaminhamento' => ['required', 'file', 'mimes:'.implode(',', (array) $cfg['mimes']), 'max:'.(int) $cfg['max_kb']],
        ], [
            'encaminhamento.required' => 'Anexe o encaminhamento: sem ele não há prescrição.',
        ]);

        $arquivo = $request->file('encaminhamento');
        $ext = strtolower((string) $arquivo->getClientOriginalExtension()) ?: 'pdf';
        $caminho = "educacaofisica/{$plano->business_id}/encaminhamentos/".Str::uuid().".{$ext}";
        Storage::disk((string) $cfg['disco'])->put($caminho, (string) file_get_contents($arquivo->getRealPath()));
        $resumoFisio = $this->fisio->resumoDeAlta($plano->paciente_id);

        Passagem::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'resumo_alta' => trim($dados['resumo_alta']),
            'restricoes' => array_values(array_filter(array_map('trim', (array) ($dados['restricoes'] ?? [])), static fn ($r) => $r !== '')),
            'encaminhamento_path' => $caminho,
            'encaminhamento_nome' => Str::limit((string) $arquivo->getClientOriginalName(), 180, ''),
            'encaminhamento_mime' => (string) $arquivo->getMimeType(),
            'encaminhamento_sha256' => (string) hash_file('sha256', $arquivo->getRealPath()),
            'fisio_assinado_em' => $resumoFisio['assinado_em'] ?? null,
            'recebido_por' => (int) $user->getAuthIdentifier(),
        ]);

        return back()->with('success', 'Passagem registrada com o encaminhamento anexado.');
    }

    public function encaminhamento(Request $request, int $id, int $passagem): HttpResponse
    {
        $plano = $this->acesso->planoOuFalha($id, $request->user());
        $p = Passagem::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->findOrFail($passagem);
        $disco = Storage::disk((string) config('educacaofisica.encaminhamento.disco'));
        abort_unless($disco->exists($p->encaminhamento_path), 404);

        return response((string) $disco->get($p->encaminhamento_path), 200, [
            'Content-Type' => $p->encaminhamento_mime,
            'Content-Disposition' => 'inline; filename="encaminhamento-'.$p->id.'.'.pathinfo($p->encaminhamento_path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function prescrever(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $eu = $this->acesso->membro($plano, $user);
        abort_unless($this->acesso->podePrescrever($plano, $user), 403, 'Só profissional com CREF (ou CREFITO no pilates) cadastrado e conferido na equipe prescreve.');

        $passagem = Passagem::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('id')->first();
        if ($passagem === null) {
            throw ValidationException::withMessages(['passagem' => 'Sem encaminhamento guardado não há prescrição: registre a passagem da fisio primeiro.']);
        }

        $f = (array) config('educacaofisica.faixas');
        $dados = $request->validate([
            'modalidade' => ['required', Rule::in($this->acesso->modalidadesDo($eu))],
            'objetivo' => ['required', 'string', 'min:5', 'max:2000'],
            'frequencia_semanal' => ['required', 'integer', "between:{$f['frequencia_semanal'][0]},{$f['frequencia_semanal'][1]}"],
            'volume_min' => ['required', 'integer', "between:{$f['volume_min'][0]},{$f['volume_min'][1]}"],
            'nivel' => ['required', 'integer', "between:{$f['nivel'][0]},{$f['nivel'][1]}"],
            'borg_alvo_min' => ['required', 'integer', 'between:0,10'],
            'borg_alvo_max' => ['required', 'integer', 'between:0,10', 'gte:borg_alvo_min'],
            'dor_base' => ['required', 'integer', 'between:0,10'],
            'a_distancia' => ['required', 'boolean'],
            'termo_aceito' => ['accepted'],
            'termo_canal' => ['required', Rule::in(PlanoIndividual::CANAIS)],
        ], [
            'modalidade.in' => 'Seu conselho não prescreve esta modalidade (CREFITO prescreve só o pilates).',
            'termo_aceito.accepted' => 'O plano só é assinado com o termo de consentimento aceito pelo paciente.',
        ]);

        $anterior = PlanoIndividual::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('id')->first();
        $assinadoEm = now()->startOfSecond();
        $aDistancia = (bool) $dados['a_distancia'];
        $conteudo = [
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'passagem_id' => $passagem->id,
            'modalidade' => $dados['modalidade'],
            'objetivo' => trim($dados['objetivo']),
            'frequencia_semanal' => (int) $dados['frequencia_semanal'],
            'volume_min' => (int) $dados['volume_min'],
            'nivel' => (int) $dados['nivel'],
            'borg_alvo_min' => (int) $dados['borg_alvo_min'],
            'borg_alvo_max' => (int) $dados['borg_alvo_max'],
            'dor_base' => (int) $dados['dor_base'],
            'a_distancia' => $aDistancia,
            // Res. CONFEF 542/2024: a distância vale no máximo 30 dias.
            'valido_ate' => $aDistancia ? $assinadoEm->copy()->addDays((int) config('educacaofisica.distancia_dias'))->toDateString() : null,
            'termo_versao' => (string) config('educacaofisica.termo.versao'),
            'conselho' => (string) $eu->conselho,
            'registro' => trim((string) $eu->registro),
            'uf' => strtoupper(trim((string) $eu->uf)),
            'assinado_em' => $assinadoEm->format('Y-m-d H:i:s'),
        ];

        PlanoIndividual::query()->create($conteudo + [
            'business_id' => $plano->business_id,
            'substitui_id' => $anterior?->id,
            'termo_canal' => $dados['termo_canal'],
            'termo_aceito_em' => $assinadoEm,
            'assinado_por' => (int) $user->getAuthIdentifier(),
            'assinatura_sha256' => PlanoIndividual::hashDoConteudo($conteudo),
        ]);

        return back()->with('success', $anterior === null ? 'Plano individual assinado.' : 'Plano novo assinado; o anterior continua no histórico.');
    }

    public function ajustar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $eu = $this->acesso->membro($plano, $user);
        abort_unless($this->acesso->podePrescrever($plano, $user), 403, 'Só profissional com conselho cadastrado e conferido na equipe decide o ajuste de dose.');
        $vigente = PlanoIndividual::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('id')->first();
        if ($vigente === null) {
            throw ValidationException::withMessages(['plano' => 'Assine o plano individual antes de ajustar a dose.']);
        }
        $dados = $request->validate([
            'dor_24h' => ['required', 'integer', 'between:0,10'],
            'borg' => ['required', 'integer', 'between:0,10'],
            'decisao' => ['required', Rule::in(AjusteDose::DECISOES)],
            'nota' => ['nullable', 'string', 'max:500'],
        ]);

        $ultimo = AjusteDose::query()->where('business_id', $plano->business_id)->where('plano_individual_id', $vigente->id)
            ->where('decisao', 'aprovada')->orderByDesc('id')->first();
        // O servidor recalcula: a sugestão gravada nunca vem do cliente.
        $s = $this->sugerir($vigente, $this->dose($vigente, $ultimo), (int) $dados['dor_24h'], (int) $dados['borg']);

        AjusteDose::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'plano_individual_id' => $vigente->id,
            'dor_base' => $vigente->dor_base,
            'dor_24h' => (int) $dados['dor_24h'],
            'borg' => (int) $dados['borg'],
            'regra' => $s['regra'],
            'versao' => $s['versao'],
            'volume_de' => $s['volume_de'],
            'volume_para' => $s['volume_para'],
            'nivel_de' => $s['nivel_de'],
            'nivel_para' => $s['nivel_para'],
            'decisao' => $dados['decisao'],
            'nota' => $dados['nota'] ?? null,
            'autor_id' => (int) $user->getAuthIdentifier(),
            'conselho' => (string) $eu->conselho,
            'registro' => trim((string) $eu->registro),
            'uf' => strtoupper(trim((string) $eu->uf)),
        ]);

        return back()->with('success', $dados['decisao'] === 'aprovada' ? 'Ajuste aprovado: a dose nova vale a partir do próximo treino.' : 'Sugestão recusada e registrada; a dose continua a mesma.');
    }

    /** Dose em vigor: a do último ajuste aprovado do plano, ou a do plano assinado. @return array{volume_min: int, nivel: int} */
    private function dose(PlanoIndividual $pi, ?AjusteDose $ultimoAprovado): array
    {
        return $ultimoAprovado !== null
            ? ['volume_min' => $ultimoAprovado->volume_para, 'nivel' => $ultimoAprovado->nivel_para]
            : ['volume_min' => $pi->volume_min, 'nivel' => $pi->nivel];
    }

    /**
     * @param  array{volume_min: int, nivel: int}  $dose
     * @return array{regra: string, versao: string, texto: string, volume_de: int, volume_para: int, nivel_de: int, nivel_para: int}
     */
    private function sugerir(PlanoIndividual $pi, array $dose, int $dor24h, int $borg): array
    {
        $f = (array) config('educacaofisica.faixas.volume_min', [5, 180]);

        return $this->motor->sugerir($pi->dor_base, max(0, min(10, $dor24h)), max(0, min(10, $borg)), $pi->borg_alvo_min, $pi->borg_alvo_max,
            $dose['volume_min'], $dose['nivel'], [(int) $f[0], (int) $f[1]]);
    }

    /** @return list<array{modalidade: string, rotulo: string}> */
    private function rotulosModalidades(): array
    {
        return collect((array) config('educacaofisica.modalidades'))
            ->map(fn ($m, $k) => ['modalidade' => (string) $k, 'rotulo' => (string) ($m['rotulo'] ?? $k)])->values()->all();
    }
}
