<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\AcoesDoCaso;
use Modules\Juridico\Services\AvisoDePrazo;
use Modules\Juridico\Services\DossieDoCaso;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;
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
        private readonly AcoesDoCaso $acoes,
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

        return Inertia::render('Juridico/CasoDoAssociado', [
            'caso' => [
                'id' => $caso->id,
                'associado' => $this->pacientes->nome($caso->paciente_id) ?? 'Associado #'.$caso->paciente_id,
                'tipo' => $caso->tipo,
                'situacao' => $caso->situacao,
                'resultado' => $caso->resultado,
                'autorizado_em' => $caso->autorizacao->concedida_em->toDateString(),
                'meio' => (string) config("juridico.meios.{$caso->autorizacao->meio}", $caso->autorizacao->meio),
                'finalidade' => $caso->autorizacao->finalidade,
                'escopo' => (array) $caso->autorizacao->escopo,
            ],
            // US-JURIDICO-007: o pedido do associado (quem registra é a equipe com `juridico.autorizar`) e a prévia
            // da mensagem, montada pela mesma porta que envia.
            'aviso_whatsapp' => [
                'autorizacao_id' => (int) $caso->autorizacao_id,
                'pediu' => (bool) $caso->autorizacao->avisos_whatsapp,
                'pode_registrar' => $this->acesso->podeAutorizar($user),
                'saudacao' => app(AvisoDePrazo::class)->saudacao((int) $caso->business_id, (int) $caso->id),
                'fecho' => AvisoDePrazo::FECHO,
            ],
            'aviso' => (string) config('juridico.aviso_oab'),
            'tipos' => $this->opcoes('juridico.tipos_caso'),
            'situacoes' => $this->opcoes('juridico.situacoes_caso'),
            'resultados' => $this->opcoes('juridico.resultados_caso'),
            'dossie' => $this->dossie->partes($caso),
            'pode_importar_cnis' => $caso->autorizacao->libera('cnis'),
            ...$this->acoes->props($request, $caso, $caso->autorizacao->libera('cnis')),
        ]);
    }

    public function situacao(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoOuFalha($id, $request->user());
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys((array) config('juridico.tipos_caso')))],
            'situacao' => ['required', Rule::in(array_keys((array) config('juridico.situacoes_caso')))],
            // Encerrar exige o resultado (US-JURIDICO-008); fora do encerramento ele não é gravado.
            'resultado' => ['nullable', 'required_if:situacao,'.Caso::SITUACAO_ENCERRADO, Rule::in(array_keys((array) config('juridico.resultados_caso')))],
        ], ['resultado.required_if' => 'Ao encerrar, informe o resultado: deferido, negado ou sem resultado.']);
        $dados['resultado'] = $dados['situacao'] === Caso::SITUACAO_ENCERRADO ? ($dados['resultado'] ?? null) : null;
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
    /** @return list<array{valor: string, rotulo: string}> */
    private function opcoes(string $chave): array
    {
        return collect((array) config($chave))->map(fn ($r, $k) => ['valor' => (string) $k, 'rotulo' => (string) $r])->values()->all();
    }
}
