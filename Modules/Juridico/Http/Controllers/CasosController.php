<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Assinatura;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;
use Modules\Juridico\Entities\Documento;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\DossieDoCaso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\ModelosJuridicos;
use Modules\Juridico\Services\RegistroDeAcesso;
use Modules\Juridico\Services\SimulacaoDoCaso;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Caixa de casos do advogado da associação (US-JURIDICO-001 · PT-01) e o caso (PT-03).
 *
 *  - index:  casos com autorização ATIVA para este advogado, com o próximo prazo; sem perfil OAB, o formulário;
 *  - perfil: grava o número e a UF da OAB (cadastro simples, sem nota nem destaque);
 *  - show:   o caso — só as partes do dossiê que o associado liberou, o CNIS, os documentos e os prazos.
 *
 * Toda visita ao caso e ao dossiê fica no registro de acesso (LGPD art. 37). Revogada a autorização → 404.
 */
class CasosController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
        private readonly DossieDoCaso $dossie,
        private readonly RegistroDeAcesso $registro,
        private readonly SimulacaoDoCaso $simulacao,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $advogado = $this->acesso->advogadoDo($user);
        $casos = $this->acesso->casos($user)->with('autorizacao')->orderByDesc('id')->get();
        $nomes = $this->pacientes->nomes($casos->pluck('paciente_id')->map('intval')->all());
        $hoje = now()->startOfDay();
        $alerta = (int) config('juridico.dias_alerta', 5);
        $prazos = Prazo::query()->where('business_id', (int) $request->session()->get('user.business_id'))->whereIn('caso_id', $casos->pluck('id'))->whereNull('cumprido_em')
            ->orderBy('vence_em')->get()->groupBy('caso_id');

        return Inertia::render('Juridico/Index', [
            'perfil' => $advogado !== null ? ['oab_numero' => $advogado->oab_numero, 'oab_uf' => $advogado->oab_uf] : null,
            'aviso' => (string) config('juridico.aviso_oab'),
            'casos' => $casos->map(function (Caso $c) use ($nomes, $prazos, $hoje, $alerta) {
                /** @var Prazo|null $proximo */
                $proximo = $prazos->get($c->id)?->first();

                return [
                    'id' => $c->id,
                    'associado' => $nomes[$c->paciente_id] ?? 'Associado #'.$c->paciente_id,
                    'tipo' => (string) config("juridico.tipos_caso.{$c->tipo}", $c->tipo),
                    'situacao' => $c->situacao,
                    'autorizado_em' => $c->autorizacao->concedida_em->toDateString(),
                    'escopo' => (array) $c->autorizacao->escopo,
                    'proximo_prazo' => $proximo?->vence_em->toDateString(),
                    'proximo_prazo_descricao' => $proximo?->descricao,
                    'prazo_alerta' => $proximo !== null && $proximo->vence_em->lessThanOrEqualTo($hoje->copy()->addDays($alerta)),
                ];
            })->values()->all(),
        ]);
    }

    public function perfil(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'oab_numero' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-\/]+$/'],
            'oab_uf' => ['required', 'string', 'size:2', 'alpha'],
        ]);
        $biz = (int) $request->session()->get('user.business_id');
        Advogado::query()->updateOrCreate(
            ['business_id' => $biz, 'user_id' => (int) $request->user()->getAuthIdentifier()],
            ['oab_numero' => trim($dados['oab_numero']), 'oab_uf' => mb_strtoupper($dados['oab_uf']), 'situacao' => 'ativo'],
        );

        return back()->with('status', ['success' => true, 'msg' => 'Perfil OAB salvo.']);
    }

    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $caso = $this->acesso->casoOuFalha($id, $user);
        $caso->load('autorizacao');
        $this->registro->doCaso($caso, $user, 'caso_visto');
        $this->registro->doCaso($caso, $user, 'dossie_visto', ['partes' => (array) $caso->autorizacao->escopo]);

        $documentos = Documento::query()->with('assinaturas')->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByDesc('id')->get();
        $prazos = Prazo::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByRaw('cumprido_em is not null')->orderBy('vence_em')->get();

        return Inertia::render('Juridico/CasoDoAssociado', [
            'caso' => [
                'id' => $caso->id,
                'associado' => $this->pacientes->nome($caso->paciente_id) ?? 'Associado #'.$caso->paciente_id,
                'tipo' => $caso->tipo,
                'situacao' => $caso->situacao,
                'autorizado_em' => $caso->autorizacao->concedida_em->toDateString(),
                'meio' => (string) config("juridico.meios.{$caso->autorizacao->meio}", $caso->autorizacao->meio),
                'finalidade' => $caso->autorizacao->finalidade,
                'escopo' => (array) $caso->autorizacao->escopo,
            ],
            'aviso' => (string) config('juridico.aviso_oab'),
            'tipos' => $this->opcoes('juridico.tipos_caso'),
            'situacoes' => $this->opcoes('juridico.situacoes_caso'),
            'dossie' => $this->dossie->partes($caso),
            'pode_importar_cnis' => $caso->autorizacao->libera('cnis'),
            'simulacao' => $this->simulacao($request, $caso),
            'destinos' => $this->opcoes('juridico.destinos_exportacao'),
            'modelos' => collect(ModelosJuridicos::CAMPOS)->map(fn ($campos, $k) => [
                'valor' => $k,
                'rotulo' => (string) config("juridico.modelos.{$k}.rotulo", $k),
                'campos' => collect($campos)->map(fn ($r, $c) => ['campo' => $c, 'rotulo' => $r])->values()->all(),
            ])->values()->all(),
            'poderes_padrao' => ModelosJuridicos::PODERES_PADRAO,
            'documentos' => $documentos->map(fn (Documento $d) => [
                'id' => $d->id,
                'modelo' => (string) config("juridico.modelos.{$d->modelo}.rotulo", $d->modelo),
                'criado_em' => $d->created_at?->toDateString(),
                'hash' => $d->texto_hash,
                'assinantes' => collect($d->assinantes())->map(function (string $papel) use ($d) {
                    /** @var Assinatura|null $a */
                    $a = $d->assinaturas->firstWhere('papel', $papel);

                    return [
                        'papel' => $papel,
                        'assinado' => $a !== null,
                        'titular' => $a?->certificado_titular,
                        'em' => $a?->created_at?->toDateString(),
                        'cadeia_verificada' => $a?->cadeia_verificada,
                    ];
                })->values()->all(),
            ])->values()->all(),
            'tipos_prazo' => collect((array) config('juridico.tipos_prazo'))->map(fn ($t, $k) => ['valor' => $k, 'rotulo' => $t['rotulo'], 'contagem' => $t['contagem']])->values()->all(),
            'prazos' => $prazos->map(fn (Prazo $p) => [
                'id' => $p->id,
                'tipo' => $p->tipo,
                'descricao' => $p->descricao,
                'inicio' => $p->inicio->toDateString(),
                'dias' => $p->dias,
                'contagem' => $p->contagem,
                'vence_em' => $p->vence_em->toDateString(),
                'cumprido_em' => $p->cumprido_em?->toDateString(),
            ])->values()->all(),
        ]);
    }

    public function situacao(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoOuFalha($id, $request->user());
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys((array) config('juridico.tipos_caso')))],
            'situacao' => ['required', Rule::in(array_keys((array) config('juridico.situacoes_caso')))],
        ]);
        $caso->fill($dados);
        $mudou = array_keys($caso->getDirty());
        $caso->save();
        if ($mudou !== []) {
            $this->registro->doCaso($caso, $request->user(), 'caso_alterado', ['campos' => $mudou]);
        }

        return back()->with('status', ['success' => true, 'msg' => 'Caso atualizado.']);
    }

    /** Texto de um documento do dossiê (Direitos), se o associado liberou a parte `documentos`. */
    public function documentoDoDossie(Request $request, int $id, int $doc): HttpResponse
    {
        $caso = $this->acesso->casoOuFalha($id, $request->user());
        $texto = $this->dossie->textoDoDocumento($caso, $doc);
        abort_if($texto === null, 404);
        $this->registro->doCaso($caso, $request->user(), 'documento_baixado', ['origem' => 'direitos', 'documento_id' => $doc]);

        return response($texto, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => "inline; filename=\"dossie-{$doc}.txt\""]);
    }

    /**
     * Simulador LC 142 do Direitos sobre a última leitura do CNIS (US-JURIDICO-006), quando o advogado pede
     * (?sexo=&idade=&deficiencia[]=seq). Só tempo; nada é gravado.
     *
     * @return array<string, mixed>|null
     */
    private function simulacao(Request $request, Caso $caso): ?array
    {
        if (! $request->filled('sexo') || ! $caso->autorizacao->libera('cnis')) {
            return null;
        }
        $leitura = Cnis::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByDesc('id')->first();
        if ($leitura === null) {
            return ['erro' => 'Leia o CNIS antes de simular.'];
        }
        $sexo = (string) $request->query('sexo');
        $idade = $request->filled('idade') && ctype_digit((string) $request->query('idade')) ? (int) $request->query('idade') : null;
        $seqs = array_values(array_map('intval', array_filter((array) $request->query('deficiencia', []), 'is_numeric')));
        try {
            return $this->simulacao->simular((array) $leitura->vinculos, $seqs, $sexo, $idade, (string) ($leitura->resumo['referencia'] ?? now()->toDateString()))
                + ['sexo' => strtoupper($sexo), 'deficiencia' => $seqs];
        } catch (\InvalidArgumentException $e) {
            return ['erro' => $e->getMessage()];
        }
    }

    /** @return list<array{valor: string, rotulo: string}> */
    private function opcoes(string $chave): array
    {
        return collect((array) config($chave))->map(fn ($r, $k) => ['valor' => (string) $k, 'rotulo' => (string) $r])->values()->all();
    }
}
