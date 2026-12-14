<?php

namespace Modules\Medicina\Http\Controllers;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Services\Assinatura\AssinaturaDeDocumento;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoNaLinha;
use Modules\Medicina\Contracts\PrescricaoEletronica;
use Modules\Medicina\Entities\Acesso;
use Modules\Medicina\Entities\Alergia;
use Modules\Medicina\Entities\Documento;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Entities\Medicamento;
use Modules\Medicina\Entities\Registro;
use Modules\Medicina\Services\AvaliacaoAcrAssinada;
use Modules\Medicina\Services\MedicinaAcesso;
use Modules\Medicina\Services\PacienteDoPlano;
use Modules\Medicina\Services\Questionarios;
use Modules\Medicina\Services\RegistroDeAcessoMedico;

/**
 * Prontuário médico do paciente de um plano de cuidado (US-MED-001/003/005 · ADR 0461 D4).
 *
 *  - show: registros SOAP (com adendos), alergias, medicamentos em uso, escores calculados,
 *          WPI/SSS da avaliação assinada no DiagnosticoFibro e o histórico de acesso;
 *  - registrar: nova consulta SOAP com CID-10 — só o médico da equipe do plano;
 *  - adendo: complemento de um registro. Registro não se altera nem se apaga (CFM 1.821/2007).
 *
 * Nota de psiquiatria só sai para médico com perfil ativo. Todo acesso fica em `med_acessos`.
 */
class ProntuarioController extends Controller
{
    public function __construct(
        private readonly MedicinaAcesso $acesso,
        private readonly PacienteDoPlano $pacientes,
        private readonly RegistroDeAcessoMedico $log,
    ) {}

    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $biz = (int) $plano->business_id;
        $pac = (int) $plano->paciente_id;
        $verPsi = $this->acesso->podeLerPsiquiatria($user);
        $escreve = $this->acesso->medicoQueEscreve($plano, $user);
        $this->log->registrar($biz, $plano->id, $pac, $user, 'prontuario_visto');

        return Inertia::render('Medicina/Prontuario', [
            'plano' => [
                'id' => $plano->id,
                'titulo' => $plano->titulo,
                'paciente' => $this->pacientes->nome($pac),
                'situacao' => $plano->situacao,
                'inicio' => $plano->inicio->toDateString(),
            ],
            'permissoes' => [
                'escrever' => $escreve !== null,
                'ler_psiquiatria' => $verPsi,
            ],
            'eu' => $escreve !== null ? ['nome' => $escreve->nome(), 'crm' => $escreve->crm()] : null,
            'registros' => $this->registros($biz, $pac, $verPsi),
            'alergias' => Alergia::query()->where('business_id', $biz)->where('paciente_id', $pac)
                ->orderByRaw("situacao = 'ativa' desc")->orderBy('substancia')->get()
                ->map(fn (Alergia $a) => $a->only(['id', 'substancia', 'reacao', 'gravidade', 'situacao']) + ['inativada_em' => $a->inativada_em?->toDateString()])
                ->values()->all(),
            'medicamentos' => Medicamento::query()->where('business_id', $biz)->where('paciente_id', $pac)
                ->orderByRaw("situacao = 'em_uso' desc")->orderBy('nome')->get()
                ->map(fn (Medicamento $m) => $m->only(['id', 'nome', 'posologia', 'situacao', 'origem']) + [
                    'inicio' => $m->inicio?->toDateString(), 'suspenso_em' => $m->suspenso_em?->toDateString(),
                ])->values()->all(),
            'escores' => Escore::query()->where('business_id', $biz)->where('paciente_id', $pac)->orderBy('aplicado_em')->orderBy('id')->get()
                ->map(fn (Escore $e) => [
                    'id' => $e->id,
                    'instrumento' => $e->instrumento,
                    'escore' => $e->escore,
                    'maximo' => $e->maximo,
                    'aplicado_em' => $e->aplicado_em->toDateString(),
                    // Item de atenção do PHQ-9: só para médico (como a nota de psiquiatria).
                    'atencao' => $verPsi && $e->atencao,
                ])->values()->all(),
            'questionarios' => app(Questionarios::class)->paraTela(),
            'acr' => Inertia::defer(fn () => app(AvaliacaoAcrAssinada::class)->maisRecente($biz, $pac)),
            'cid_favoritos' => collect((array) config('medicina.cid_favoritos'))
                ->map(fn ($rotulo, $codigo) => ['codigo' => (string) $codigo, 'rotulo' => (string) $rotulo])->values()->all(),
            'memed' => ['disponivel' => (bool) config('medicina.memed.habilitado') && app()->bound(PrescricaoEletronica::class)],
            // US-MED-014: o médico da equipe publica no plano; exige o consentimento registrado no LinhaCuidado.
            'publicar' => ['pode' => $escreve !== null, 'consentido' => app(PublicacaoNaLinha::class)->consentimentoVigente($plano) !== null],
            // US-MED-004/006/007: documentos emitidos e a situação da assinatura ICP-Brasil (documento não muda).
            'documentos' => $this->documentos($biz, $pac, (int) $user->getAuthIdentifier()),
            'tipos_documento' => Documento::TIPOS,
            // US-MED-006: kit de exames do config e os profissionais da equipe deste plano (encaminhamento interno).
            'opcoes_documento' => [
                'kit_exames' => collect((array) config('medicina.kit_exames'))
                    ->map(fn ($nome, $codigo) => ['codigo' => (string) $codigo, 'nome' => (string) $nome])->values()->all(),
                'profissionais' => Membro::query()->ativos()->where('business_id', $biz)->where('plano_id', $plano->id)
                    ->where('tipo', 'profissional')->orderBy('papel')->orderBy('id')->get()
                    ->map(fn (Membro $m) => ['id' => $m->id, 'rotulo' => trim((string) config("linhacuidado.papeis.{$m->papel}.rotulo", $m->papel).($m->nome ? ' · '.$m->nome : ''))])
                    ->values()->all(),
            ],
            'historico' => $this->historico($biz, $pac),
        ]);
    }

    public function registrar(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $medico = $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $request->merge([
            'cid_principal' => $this->cidNormalizado($request->input('cid_principal')),
            'cids_secundarios' => array_values(array_filter(array_map(fn ($c) => $this->cidNormalizado($c), (array) $request->input('cids_secundarios', [])))),
        ]);
        $dados = $request->validate([
            'subjetivo' => ['nullable', 'string', 'max:10000', 'required_without_all:objetivo,avaliacao,conduta'],
            'objetivo' => ['nullable', 'string', 'max:10000'],
            'avaliacao' => ['nullable', 'string', 'max:10000'],
            'conduta' => ['nullable', 'string', 'max:10000'],
            'cid_principal' => ['nullable', 'string', 'regex:'.Registro::CID_REGEX],
            'cids_secundarios' => ['array', 'max:5'],
            'cids_secundarios.*' => ['string', 'regex:'.Registro::CID_REGEX],
            'psiquiatria' => ['boolean'],
        ], [
            'subjetivo.required_without_all' => 'Preencha ao menos um campo do SOAP.',
            'cid_principal.regex' => 'CID-10 inválido. Use o formato M79.7.',
            'cids_secundarios.*.regex' => 'CID-10 secundário inválido. Use o formato M79.7.',
        ]);

        $registro = Registro::query()->create([
            'business_id' => (int) $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => (int) $plano->paciente_id,
            'medico_id' => $medico->id,
            'user_id' => (int) $user->getAuthIdentifier(),
            'tipo' => 'consulta',
            'subjetivo' => $dados['subjetivo'] ?? null,
            'objetivo' => $dados['objetivo'] ?? null,
            'avaliacao' => $dados['avaliacao'] ?? null,
            'conduta' => $dados['conduta'] ?? null,
            'cid_principal' => $dados['cid_principal'] ?? null,
            'cids_secundarios' => $dados['cids_secundarios'] ?? [],
            'psiquiatria' => (bool) ($dados['psiquiatria'] ?? false),
            'guardar_ate' => now()->addYears((int) config('medicina.guarda_anos', 20))->toDateString(),
        ]);
        $this->log->registrar((int) $plano->business_id, $plano->id, (int) $plano->paciente_id, $user, 'registro_criado', ['registro_id' => $registro->id]);

        return back()->with('success', 'Consulta registrada no prontuário.');
    }

    public function adendo(Request $request, int $id, int $registro): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $medico = $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $dados = $request->validate(['adendo' => ['required', 'string', 'max:5000']], ['adendo.required' => 'Escreva o adendo.']);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $pai = Registro::query()->where('business_id', $plano->business_id)->where('paciente_id', $plano->paciente_id)
            ->where('tipo', 'consulta')->whereKey($registro)->firstOrFail();

        $novo = Registro::query()->create([
            'business_id' => (int) $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => (int) $plano->paciente_id,
            'medico_id' => $medico->id,
            'user_id' => (int) $user->getAuthIdentifier(),
            'tipo' => 'adendo',
            'registro_pai_id' => $pai->id,
            'adendo' => $dados['adendo'],
            // O adendo herda o sigilo da consulta: adendo de nota de psiquiatria também é restrito.
            'psiquiatria' => $pai->psiquiatria,
            'guardar_ate' => now()->addYears((int) config('medicina.guarda_anos', 20))->toDateString(),
        ]);
        $this->log->registrar((int) $plano->business_id, $plano->id, (int) $plano->paciente_id, $user, 'adendo_criado', ['registro_id' => $novo->id, 'pai_id' => $pai->id]);

        return back()->with('success', 'Adendo incluído. O registro original não muda.');
    }

    /** @return list<array<string, mixed>> */
    private function documentos(int $biz, int $pac, int $userId): array
    {
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $docs = Documento::query()->where('business_id', $biz)->where('paciente_id', $pac)->latest('id')->limit(30)->get();
        $assinaturas = app(AssinaturaDeDocumento::class)->ultimas('medicina-documento', $docs->pluck('id')->map(fn ($i) => (int) $i)->all(), $biz);

        return $docs->map(fn (Documento $d) => [
            'id' => $d->id,
            'tipo' => $d->tipo,
            'rotulo' => Documento::TIPOS[$d->tipo] ?? $d->tipo,
            'conteudo' => $d->conteudo,
            'codigo' => $d->codigo_verificacao,
            'verificacao_url' => route('medicina.verificar', ['codigo' => $d->codigo_verificacao]),
            'emitido_em' => $d->created_at->toIso8601String(),
            'meu' => (int) $d->user_id === $userId,
            'assinatura' => $assinaturas[(int) $d->id]['situacao'] ?? 'sem_assinatura',
        ])->values()->all();
    }

    private function cidNormalizado(mixed $cid): ?string
    {
        $c = strtoupper(str_replace(' ', '', (string) $cid));

        return $c === '' ? null : $c;
    }

    /** @return list<array<string, mixed>> */
    private function registros(int $biz, int $pacienteId, bool $verPsi): array
    {
        $q = Registro::query()->with('medico.usuario:id,first_name,last_name')->where('business_id', $biz)->where('paciente_id', $pacienteId);
        if (! $verPsi) {
            $q->semPsiquiatria();
        }
        $todos = $q->orderByDesc('created_at')->orderByDesc('id')->limit(300)->get();
        $adendos = $todos->where('tipo', 'adendo')->groupBy('registro_pai_id');
        $favoritos = (array) config('medicina.cid_favoritos');
        $assinatura = fn (Registro $r) => ['medico' => $r->medico->nome(), 'crm' => $r->medico->crm(), 'quando' => $r->created_at->toIso8601String()];

        return $todos->where('tipo', 'consulta')->map(fn (Registro $r) => [
            'id' => $r->id,
            'plano_id' => $r->plano_id,
            'subjetivo' => $r->subjetivo,
            'objetivo' => $r->objetivo,
            'avaliacao' => $r->avaliacao,
            'conduta' => $r->conduta,
            'cid_principal' => $r->cid_principal,
            'cid_rotulo' => $r->cid_principal !== null ? ($favoritos[$r->cid_principal] ?? null) : null,
            'cids_secundarios' => $r->cids_secundarios ?? [],
            'psiquiatria' => $r->psiquiatria,
            'guardar_ate' => $r->guardar_ate->toDateString(),
            'adendos' => ($adendos[$r->id] ?? collect())->sortBy('id')->map(fn (Registro $a) => ['id' => $a->id, 'texto' => $a->adendo] + $assinatura($a))->values()->all(),
        ] + $assinatura($r))->values()->all();
    }

    /**
     * Últimos 30 acessos ao prontuário: quem, o quê e quando — sem conteúdo clínico.
     *
     * @return list<array{id: int, acao: string, quem: string, quando: string}>
     */
    private function historico(int $biz, int $pacienteId): array
    {
        $acessos = Acesso::query()->where('business_id', $biz)->where('paciente_id', $pacienteId)->latest('id')->limit(30)->get();
        $ids = $acessos->pluck('user_id')->filter()->unique()->values()->all();
        $nomes = User::query()->whereIn('id', $ids)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();

        return $acessos->map(fn (Acesso $a) => [
            'id' => $a->id,
            'acao' => $a->acao,
            'quem' => $a->user_id === null ? 'sistema' : ($nomes[$a->user_id] ?? 'Usuário #'.$a->user_id),
            'quando' => $a->created_at->toIso8601String(),
        ])->values()->all();
    }
}
