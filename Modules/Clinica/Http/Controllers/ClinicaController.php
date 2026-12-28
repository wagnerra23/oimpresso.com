<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Contact;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Telas\TelaDeGestao;
use App\Support\Validacao\ValidacaoHumana;
use App\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Clinica\Entities\Atendimento;
use Modules\Clinica\Entities\Clinica;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Services\AgendaDaClinica;
use Modules\Clinica\Services\Atendimentos;
use Modules\Clinica\Services\NiveisDaClinica;
use Modules\Clinica\Services\PedidosDoTitular;
use Modules\Clinica\Services\RascunhoPorIa;
use Modules\Clinica\Services\RascunhosDeAtendimento;
use Modules\NucleoPaciente\Support\Compartilhamentos;
use Modules\NucleoPaciente\Support\LeituraCompartilhada;

/**
 * Telas da clínica (PR C4 · ADR 0474): "Hoje" (pacientes, pendências do supervisor, plano) e a ficha
 * do paciente (prontuário da clínica + o que o paciente liberou). O nível decide o que aparece; o
 * servidor barra também por URL — a Recepção nunca recebe dado clínico (C4-09).
 */
class ClinicaController extends Controller
{
    public function __construct(
        private readonly Atendimentos $atendimentos,
        private readonly NiveisDaClinica $niveis,
        private readonly Compartilhamentos $compartilhamentos,
        private readonly RascunhosDeAtendimento $rascunhos,
        private readonly AgendaDaClinica $agenda,
    ) {}

    public function hoje(Request $request): Response
    {
        [$biz, $user] = $this->contexto($request);
        abort_unless($user->can('clinica.pacientes.ver'), 403);

        $indicacoes = collect($this->compartilhamentos->daClinica($biz));
        $comAtendimento = Atendimento::query()->where('business_id', $biz)->distinct()->pluck('contact_id')->map(fn ($id) => (int) $id);
        // PR U2: quem a recepção marcou também é paciente da clínica (consulta dos últimos 30 dias ou futura).
        $comConsulta = Consulta::query()->where('business_id', $biz)->where('situacao', Consulta::MARCADA)
            ->where('inicio', '>=', now()->subDays(30))->distinct()->pluck('contact_id')->map(fn ($id) => (int) $id);
        $ids = $indicacoes->pluck('destino_contact_id')->merge($comAtendimento)->merge($comConsulta)->unique()->values()->all();
        $nomes = Contact::query()->where('business_id', $biz)->whereIn('id', $ids)->pluck('name', 'id');

        $pacientes = [];
        foreach ($ids as $id) {
            if (! isset($nomes[$id])) {
                continue;
            }
            $minha = $indicacoes->first(fn ($i) => $i['destino_contact_id'] === $id && $i['destino_user_id'] === (int) $user->id);
            $pacientes[] = [
                'id' => $id,
                'nome' => (string) $nomes[$id],
                // Seguimento r3: "indicado pela associação" diz de onde a pessoa veio (dado de saúde) —
                // só para quem tem nível clínico; a Recepção vê só o nome (UC-CLIHOJ-02).
                'indicado' => $user->can('clinica.clinico.ver') && $indicacoes->contains(fn ($i) => $i['destino_contact_id'] === $id),
                'compartilha_comigo' => $minha !== null && $minha['vigente'],
            ];
        }

        $pendentes = $this->atendimentos->pendentesPara($user, $biz);
        $nomesPend = Contact::query()->where('business_id', $biz)->whereIn('id', array_column($pendentes, 'contact_id'))->pluck('name', 'id');
        $autores = User::query()->where('business_id', $biz)->whereIn('id', array_column($pendentes, 'autor_id'))->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $nivel = $this->niveis->nivelDe($user, $biz);

        return Inertia::render('Clinica/Hoje', [
            'clinica' => ['nome' => (string) (Clinica::query()->where('business_id', $biz)->value('nome') ?? ''), 'plano' => 'gratis'],
            'nivel' => $nivel,
            'rotulo_nivel' => (string) ($nivel !== null ? config('clinica.niveis.'.$nivel.'.rotulo') : ''),
            'pacientes' => $pacientes,
            'pendentes' => array_map(fn ($p) => $p + ['paciente' => (string) ($nomesPend[$p['contact_id']] ?? ''), 'autor' => (string) ($autores[$p['autor_id']] ?? '')], $pendentes),
            'pode' => [
                'clinico' => $user->can('clinica.clinico.ver'),
                'agenda' => $user->can('clinica.agenda'),
                'financeiro' => $user->can('clinica.financeiro'),
                'equipe' => $user->can('clinica.equipe'),
                'plano' => $user->can('clinica.plano'),
            ],
            'planos' => PlanosController::vitrine(),
            // PR U2: o que ficou pela metade (só do próprio autor, sem o texto) e as consultas do dia.
            'rascunhos' => $user->can('clinica.clinico.escrever') ? $this->rascunhos->pendentesDoAutor($user, $biz) : [],
            'consultas_hoje' => $user->can('clinica.agenda') ? $this->agenda->doDia($biz, now()) : [],
        ]);
    }

    public function paciente(Request $request, int $contactId, LeituraCompartilhada $leitura): Response
    {
        [$biz, $user] = $this->contexto($request);
        // Recepção e quem não tem nível clínico: 403 também por URL (C4-09).
        abort_unless($user->can('clinica.clinico.ver'), 403);
        $contato = Contact::query()->where('business_id', $biz)->findOrFail($contactId);
        PedidosDoTitular::registrarAcesso($biz, (int) $contato->id, (int) $user->id, 'abriu o prontuário');
        $funcoes = app(FuncoesDaEmpresa::class);
        $profissao = $this->atendimentos->profissaoDe($user, $biz);
        $bloqueio = $this->atendimentos->bloqueioDeEscrita($user, $biz);

        return Inertia::render('Clinica/Paciente', [
            'paciente' => ['id' => (int) $contato->id, 'nome' => (string) $contato->name],
            'atendimentos' => $this->atendimentos->doPaciente($user, $biz, (int) $contato->id),
            'compartilhado' => $user->can('clinica.compartilhado.ver') ? $leitura->painel($biz, (int) $user->id, (int) $contato->id) : null,
            'historico' => app(\Modules\Clinica\Services\ImportacaoDePacientes::class)->doPaciente($biz, (int) $contato->id),
            'videos' => app(\Modules\Clinica\Services\TeleconsultaDaClinica::class)->doPaciente($biz, (int) $contato->id),
            'escrita' => [
                'pode' => $bloqueio === null,
                'motivo' => $bloqueio,
                'supervisionado' => $this->niveis->nivelDe($user, $biz) === 'supervisionado',
                'nota_privada' => $profissao !== null && in_array($profissao, (array) config('clinica.nota_privada', []), true),
            ],
            'modelos' => $bloqueio === null && $funcoes->ligada($biz, 'clinica', 'modelos')
                ? DB::table('clinica_modelos')->where('business_id', $biz)->where('ativo', true)->orderBy('titulo')->get(['id', 'titulo', 'corpo'])->map(fn ($m) => (array) $m)->all() : [],
            'ia' => $bloqueio === null && $funcoes->ligada($biz, 'clinica', 'ia_evolucao'),
            'pode_aceitar' => $user->can('clinica.clinico.supervisionar'),
            // PR U2 (U2-05): o rascunho volta se a pessoa fechou a tela no meio. Só o autor lê.
            'rascunho' => $bloqueio === null ? $this->rascunhos->doAutor($user, $biz, (int) $contato->id) : null,
        ]);
    }

    public function registrar(Request $request, int $contactId): JsonResponse
    {
        [$biz, $user] = $this->contexto($request);
        abort_unless($user->can('clinica.clinico.escrever'), 403);
        $contato = Contact::query()->where('business_id', $biz)->findOrFail($contactId);
        $d = ValidacaoHumana::validar($request, [
            'evolucao' => ['required', 'string', 'max:20000'],
            'nota_privada' => ['nullable', 'string', 'max:20000'],
            'atendido_em' => ['nullable', 'date', 'before_or_equal:today'],
        ], ['evolucao' => 'o texto do atendimento', 'nota_privada' => 'a nota privada', 'atendido_em' => 'a data do atendimento'],
            ['evolucao.required' => 'Escreva como foi o atendimento.']);

        try {
            $a = $this->atendimentos->registrar($user, $biz, (int) $contato->id, $d['evolucao'], $d['nota_privada'] ?? null,
                isset($d['atendido_em']) ? Carbon::parse($d['atendido_em']) : now());
        } catch (AuthorizationException $e) {
            return response()->json(['erro' => $e->getMessage()], 403);
        }

        PedidosDoTitular::registrarAcesso($biz, (int) $contato->id, (int) $user->id, 'escreveu no prontuário');
        $this->rascunhos->apagar($user, $biz, (int) $contato->id);

        return response()->json(['id' => (int) $a->id, 'situacao' => $a->situacao,
            'atendimentos' => $this->atendimentos->doPaciente($user, $biz, (int) $contato->id)], 201);
    }

    /**
     * Rascunho salvo sozinho enquanto o profissional digita (PR U2 · U2-05). Seguimento r3: o mesmo
     * portão de registrar ({@see Atendimentos::bloqueioDeEscrita}) — sem profissão na equipe ou com o
     * conselho não conferido, nem o rascunho grava (403 com o motivo).
     */
    public function salvarRascunho(Request $request, int $contactId): JsonResponse
    {
        [$biz, $user] = $this->contexto($request);
        abort_unless($user->can('clinica.clinico.escrever'), 403);
        $contato = Contact::query()->where('business_id', $biz)->findOrFail($contactId);
        $bloqueio = $this->atendimentos->bloqueioDeEscrita($user, $biz);
        if ($bloqueio !== null) {
            return response()->json(['erro' => $bloqueio], 403);
        }
        $d = ValidacaoHumana::validar($request, [
            'evolucao' => ['nullable', 'string', 'max:20000'],
            'nota_privada' => ['nullable', 'string', 'max:20000'],
            'base' => ['nullable', 'string', 'max:64'],
        ], ['evolucao' => 'o texto do atendimento', 'nota_privada' => 'a nota privada']);
        $versao = $this->rascunhos->salvar($user, $biz, (int) $contato->id, $d['evolucao'] ?? null, $d['nota_privada'] ?? null, $request->has('base') ? (string) ($d['base'] ?? '') : null);
        if ($versao === null) {
            return response()->json(['erro' => 'Este paciente está aberto em outra janela, e o rascunho de lá mudou.', 'outro' => $this->rascunhos->doAutor($user, $biz, (int) $contato->id)], 409);
        }

        return response()->json(['salvo_em' => now()->format('H:i'), 'versao' => $versao]);
    }

    /** Organiza as anotações em rascunho. Volta para o campo; nada entra no prontuário por aqui. */
    public function rascunhoPorIa(Request $request, int $contactId, RascunhoPorIa $ia): JsonResponse
    {
        [$biz, $user] = $this->contexto($request);
        $bloqueio = $this->atendimentos->bloqueioDeEscrita($user, $biz);
        abort_if($bloqueio !== null, 403, (string) $bloqueio);
        $contato = Contact::query()->where('business_id', $biz)->findOrFail($contactId);
        $d = $request->validate(['anotacoes' => ['required', 'string', 'max:8000']], ['anotacoes.*' => 'Escreva ou dite algumas anotações primeiro.']);
        $texto = TelaDeGestao::tentar(fn () => $ia->escrever($biz, $user, (int) $contato->id, $d['anotacoes']), 'anotacoes');

        return response()->json(['texto' => $texto]);
    }

    public function aceitar(Request $request, int $id): JsonResponse
    {
        [$biz, $user] = $this->contexto($request);
        abort_unless($user->can('clinica.clinico.supervisionar'), 403);
        try {
            $a = $this->atendimentos->aceitar($user, $biz, $id);
        } catch (AuthorizationException $e) {
            return response()->json(['erro' => $e->getMessage()], 403);
        }

        return response()->json(['id' => (int) $a->id, 'situacao' => $a->situacao]);
    }

    /** @return array{0: int, 1: User} */
    private function contexto(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        return [(int) $request->session()->get('user.business_id'), $user];
    }
}