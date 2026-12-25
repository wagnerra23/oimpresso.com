<?php

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Representante;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\BibliotecaDeLeis;
use Modules\Associacoes\Services\Consentimentos;
use Modules\Associacoes\Services\FichaDoAssociado;
use Modules\Associacoes\Services\PedidoDeCarteirinha;
use Modules\LinhaCuidado\Services\DossieDoPaciente;

/**
 * Dossiê do paciente (US-ASSOC-020): uma associada vista pela associação dela.
 *
 * Quem abre: empresa da sessão (ADR 0093) e alcance por associação (D4), com a mesma regra da
 * lista de associadas (ADR 0469, sem papel de rede): na empresa da associação, a equipe dela (e o
 * superadmin em suporte, com registro); na empresa da plataforma, quem representa a associação e o
 * superadmin da plataforma (acesso geral decidido pelo [W] em 2026-12-03), sempre com registro.
 * O aceite `visivel_rede` não abre mais nada. Dado de saúde só com o aceite `dossie_saude` da própria associada.
 */
class PacienteDossieController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly Consentimentos $consentimentos,
        private readonly PedidoDeCarteirinha $pedidos,
        private readonly BibliotecaDeLeis $leis,
    ) {}

    public function show(Request $request, int $id): Response
    {
        $u = $request->user();
        abort_if($u === null, 403);
        $biz = (int) $request->session()->get('user.business_id');
        $query = Associada::query()->where('assoc_associadas.business_id', $biz)
            ->with(['contato:id,name,mobile,city,state', 'associacao:id,nome,sigla,cidade,uf']);
        $this->acesso->restringir($query, $u);
        /** @var Associada $a */
        $a = $query->findOrFail($id);

        $autorizacoes = $this->consentimentos->situacao($a);
        $representa = Representante::query()
            ->where('user_id', (int) $u->getAuthIdentifier())
            ->where('associacao_id', (int) $a->associacao_id)
            ->exists();
        $plataforma = $this->acesso->ehEmpresaDaPlataforma($biz);
        $geral = $plataforma && $u->can('superadmin');
        abort_unless($representa || $geral || ! $plataforma, 403);
        if ($geral && ! $representa) {
            activity('associacoes')->causedBy($u)->performedOn($a)->event('dossie_aberto_plataforma')
                ->log('Dossiê aberto pela administração da plataforma');
        }

        $contato = $a->contato;
        $associacao = $a->associacao;
        $cidade = (string) ($contato?->getAttribute('city') ?: $associacao?->getAttribute('cidade'));
        $ufBruta = (string) ($contato?->getAttribute('state') ?: $associacao?->getAttribute('uf'));
        $uf = $ufBruta !== '' ? $ufBruta : null;
        $carteirinha = $this->pedidos->daAssociada($biz, (int) $a->id);
        $liberado = (bool) ($autorizacoes[Consentimentos::DOSSIE_SAUDE] ?? false);

        // ADR 0470 D6: esta é a página da associada — abas Dados · Mensalidade · Autorizações · Portal ·
        // Documentos · Saúde. Mensalidade lida do Financeiro; o portal só diz até quando o link vale.
        $mensalidades = app(\Modules\Associacoes\Services\MensalidadesDaAssociada::class);
        // Até quando vale o link do app (o link antigo da área saiu em 2026-12-05).
        $portalAte = app(\Modules\Associacoes\Services\LinkDoAppDaAssociada::class)->validoAte($biz, [(int) $a->contact_id])[(int) $a->contact_id] ?? null;
        $pode = (bool) ($u->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u->can('superadmin'));

        return Inertia::render('Associacoes/Paciente', [
            'pode_editar' => $pode,
            'mensalidade' => $mensalidades->situacao($a) + [
                'historico' => $mensalidades->historico($a),
                'proxima' => $mensalidades->adiantavel($mensalidades->titulosDeMensalidade($biz, [(int) $a->contact_id])),
                'financeiro_url' => '/financeiro/unificado?'.http_build_query(['lente' => 'receber', 'busca' => (string) $a->contato?->getAttribute('name')]),
            ],
            'portal' => ['ate' => $portalAte !== null ? substr((string) $portalAte, 0, 10) : null],
            'associada' => [
                'id' => (int) $a->id,
                'nome' => (string) $contato?->getAttribute('name'),
                'celular' => AssociadasController::mascarar((string) $contato?->getAttribute('mobile')),
                'cidade' => $cidade,
                'uf' => $uf,
                'situacao' => (string) $a->situacao,
                'entrou_em' => $a->entrou_em?->format('Y-m-d'),
                'associacao' => [
                    'id' => (int) $a->associacao_id,
                    'nome' => (string) $associacao?->getAttribute('nome'),
                    'sigla' => $associacao?->getAttribute('sigla'),
                ],
            ],
            'carteirinha' => $carteirinha,
            'etapas' => array_map(
                static fn (int $n, array $e) => ['n' => $n, 'titulo' => $e['titulo'], 'dica' => $e['dica']],
                array_keys(PedidoDeCarteirinha::ETAPAS),
                PedidoDeCarteirinha::ETAPAS,
            ),
            'documentos' => $docs = PedidoDeCarteirinha::documentos($carteirinha['etapa'] ?? null),
            // US-ASSOC-037 (canvas AssocAssociadaDocs): "Pedir documentos que faltam" — mensagem e link
            // wa.me prontos, só com WhatsApp autorizado pela associada. O sistema não envia.
            'pedido_documentos' => PedidoDeCarteirinha::pedidoDeDocumentos(
                (string) $contato?->getAttribute('name'),
                $docs,
                (bool) ($autorizacoes[Consentimentos::WHATSAPP] ?? false),
            ),
            'direitos' => BibliotecaDeLeis::emOrdem(
                $this->leis->daAssociacao(BibliotecaDeLeis::empresaCentral() ?? $biz, $cidade, $uf)
            ),
            'autorizacoes' => $autorizacoes,
            'termos' => $this->consentimentos->textos(),
            // Camada da associação do Dossiê do paciente (ADR 0485 D2): sem aceite, null, e nenhuma chave
            // clínica sai do servidor (UC-PAC-01). Sem o LinhaCuidado no código, também null (fail-closed).
            'saude' => class_exists(DossieDoPaciente::class)
                ? DossieDoPaciente::saudeDaAssociacao(
                    $liberado,
                    $liberado ? $this->consentimentos->concedidoEm($a, Consentimentos::DOSSIE_SAUDE) : null,
                )
                : null,
            // PR U1 (U1-06): ficha única — Saúde, Direitos, Jurídico e Documentos vêm da porta de cada
            // módulo dono, com a permissão dele e a autorização do próprio associado.
            'aceite_pendente' => ! ($autorizacoes[Consentimentos::ASSOCIADA] ?? false),
            'abas' => app(FichaDoAssociado::class)->abas($a, $u, $biz, $liberado),
            // US-ASSOC-012: pedidos de direito pelo motor de processos (modelo com checklist e o documento
            // do site). US-ASSOC-013: só a situação da conferência do laudo ("6 de 7"), nunca o laudo.
            'pedidos_de_direito' => Inertia::defer(fn () => $this->pedidosDeDireito($biz, $a), 'motor'),
            'laudo_conferencia' => Inertia::defer(fn () => [
                'itens' => \Modules\Associacoes\Services\ConferenciaDoLaudoDaAssociada::ITENS,
                'situacao' => app(\Modules\Associacoes\Services\ConferenciaDoLaudoDaAssociada::class)->situacao($biz, (int) $a->id),
            ], 'motor'),
        ]);
    }

    /** @return array{modelos: list<array<string, mixed>>, pedidos: list<array<string, mixed>>} */
    private function pedidosDeDireito(int $biz, Associada $a): array
    {
        $motor = app(\Modules\Associacoes\Services\MotorDeProcessos::class);

        return [
            'modelos' => \Modules\Associacoes\Entities\ProcessoModelo::query()->where('business_id', $biz)
                ->where('categoria', 'direito')->where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'modelo_url'])
                ->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome, 'modelo_url' => $m->modelo_url])->values()->all(),
            'pedidos' => \Modules\Associacoes\Entities\Processo::query()->where('business_id', $biz)
                ->where('associada_id', (int) $a->id)->with('modelo')->orderByDesc('id')->get()
                ->map(fn ($p) => $motor->paraTela($p))->values()->all(),
        ];
    }

    /**
     * Pacientes e Linha de cuidado abrem a ficha única (PR U1): o paciente da Saúde é o mesmo contato
     * do associado. Paciente que não é associado volta para a tela de onde veio.
     */
    public function doPaciente(Request $request, int $paciente): RedirectResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        $id = app(FichaDoAssociado::class)->associadoDoPaciente($biz, $paciente);
        $aba = in_array($request->query('aba'), ['dados', 'saude', 'direitos', 'juridico', 'documentos', 'autorizacoes'], true) ? (string) $request->query('aba') : 'dados';

        return $id === null
            ? redirect("/linha-cuidado/pacientes/{$paciente}")
            : redirect("/associacoes/associados/{$id}?aba={$aba}");
    }
}
