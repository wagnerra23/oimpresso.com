<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Entities\NegativaDoPedido;
use Modules\Associacoes\Services\CatalogoDeDocumentos;
use Modules\Associacoes\Services\ConferenciaDoLaudoDaAssociada;
use Modules\Associacoes\Services\DocumentosDaAssociacao;
use Modules\Associacoes\Services\NegativasDosPedidos;
use Modules\Associacoes\Services\Portal\EntradaDaAssociada;
use Modules\Associacoes\Services\Portal\PortaDaAssociada;

/**
 * "Meus documentos e pedidos" na área da associada — `/associacoes/m/{token}/documentos`
 * (US-ASSOC-007 · 013 · 014 · ADR 0463 D3/D7). Controller próprio para não tocar o portal existente.
 *
 * Mesma porta da área (link + PIN, {@see PortaDaAssociada}): sem PIN, nada sai. Empresa e associada vêm
 * SEMPRE da linha do token. A associada:
 *  - envia documento por foto ou PDF (o que é dela: identidade, residência, negativa) e acompanha a
 *    situação — a recusa mostra o motivo;
 *  - vê a situação da conferência do laudo ("6 de 7" e o que falta), nunca o conteúdo;
 *  - registra onde o pedido travou. Nada disso é público.
 * Laudo, exame e receita são recusados aqui e vão para o app de saúde (núcleo do paciente).
 */
class PortalDocumentosController extends Controller
{
    public const PAGINA = 'Associacoes/Public/MeusDocumentos';

    public function __construct(
        private readonly PortaDaAssociada $porta,
        private readonly DocumentosDaAssociacao $documentos,
        private readonly NegativasDosPedidos $negativas,
        private readonly ConferenciaDoLaudoDaAssociada $laudo,
    ) {}

    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $e = $this->porta->liberada($request, $token);
        if ($e === null) {
            return redirect('/associacoes/m/'.$token);
        }

        return Inertia::render(self::PAGINA, ['token' => $token] + $this->estado($e));
    }

    public function enviar(Request $request, string $token): JsonResponse
    {
        $e = $this->porta->liberada($request, $token);
        if ($e === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $dados = $request->validate([
            'arquivo' => DocumentosDaAssociacao::regras()['arquivo'],
            'tipo' => ['bail', 'required', 'string', DocumentosDaAssociacao::regraSensivel(), Rule::in(CatalogoDeDocumentos::daAssociada())],
            'substitui_id' => ['nullable', 'integer'],
        ], DocumentosDaAssociacao::mensagens() + ['tipo.in' => 'Escolha o tipo do documento.']);
        $a = $e->associada;
        /** @var Associacao $associacao */
        $associacao = Associacao::withoutGlobalScopes() // SUPERADMIN: área pública; empresa vem do token.
            ->where('business_id', $e->businessId)->findOrFail((int) $a->associacao_id);
        try {
            $this->documentos->anexar($associacao, $dados, $request->file('arquivo'), null, $a);
        } catch (InvalidArgumentException $ex) {
            return response()->json(['message' => $ex->getMessage(), 'errors' => ['tipo' => [$ex->getMessage()]]], 422);
        }

        return response()->json($this->estado($e));
    }

    public function negativa(Request $request, string $token): JsonResponse
    {
        $e = $this->porta->liberada($request, $token);
        if ($e === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $dados = $request->validate([
            'orgao' => ['required', Rule::in(array_keys(NegativaDoPedido::ORGAOS))],
            'etapa' => ['required', Rule::in(array_keys(NegativaDoPedido::ETAPAS))],
            'cidade' => ['nullable', 'string', 'max:120'],
            'o_que_disseram' => ['nullable', 'string', 'max:2000'],
            'processo_id' => ['nullable', 'integer'],
            'arquivo' => array_merge(['bail', 'nullable'], array_slice(DocumentosDaAssociacao::regras()['arquivo'], 2)),
        ], DocumentosDaAssociacao::mensagens() + [
            'orgao.required' => 'Escolha onde o pedido travou.',
            'etapa.required' => 'Escolha em que etapa.',
        ]);
        $a = $e->associada;
        $docId = null;
        if ($request->hasFile('arquivo')) {
            /** @var Associacao $associacao */
            $associacao = Associacao::withoutGlobalScopes() // SUPERADMIN: área pública; empresa vem do token.
                ->where('business_id', $e->businessId)->findOrFail((int) $a->associacao_id);
            $docId = (int) $this->documentos->anexar($associacao, ['tipo' => 'negativa_pedido', 'descricao' => 'Negativa: '.(NegativaDoPedido::ORGAOS[$dados['orgao']] ?? '')], $request->file('arquivo'), null, $a)->id;
        }
        $this->negativas->registrar($a, $dados, $docId, true);

        return response()->json($this->estado($e));
    }

    /** @return array<string, mixed> */
    private function estado(EntradaDaAssociada $e): array
    {
        $a = $e->associada;
        $tipos = CatalogoDeDocumentos::tipos();
        $docs = DocumentoAssociacao::withoutGlobalScopes() // SUPERADMIN: área pública; empresa e associada do token.
            ->where('business_id', $e->businessId)->where('associada_id', (int) $a->id)
            ->whereNull('removido_em')->whereNull('substituido_em')
            ->orderByDesc('enviado_em')->orderByDesc('id')->get()
            ->map(fn (DocumentoAssociacao $d) => [
                'id' => (int) $d->id,
                'tipo' => $d->tipo,
                'nome' => $tipos[$d->tipo]['nome'] ?? $d->tipo,
                'situacao' => (string) $d->situacao,
                'recusa_motivo' => $d->recusa_motivo,
                'enviado_em' => $d->enviado_em->toDateString(),
            ])->values()->all();
        $pedidos = DB::table('assoc_processos')->where('business_id', $e->businessId)->where('associada_id', (int) $a->id)
            ->where('situacao', 'aberto')->orderByDesc('id')->get(['id', 'titulo'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'titulo' => (string) $r->titulo])->values()->all();

        return [
            'associacao' => $this->nomeDaAssociacao($a),
            'tipos' => array_map(static fn (string $t) => ['chave' => $t, 'nome' => $tipos[$t]['nome']], CatalogoDeDocumentos::daAssociada()),
            'documentos' => $docs,
            'laudo' => $this->laudo->situacao($e->businessId, (int) $a->id),
            'negativas' => $this->negativas->daAssociada($a),
            'pedidos' => $pedidos,
            'orgaos' => NegativaDoPedido::ORGAOS,
            'etapas' => NegativaDoPedido::ETAPAS,
            'app_de_saude' => $e->doNucleo,
        ];
    }

    private function nomeDaAssociacao(Associada $a): ?string
    {
        $nome = DB::table('assoc_associacoes')->where('business_id', (int) $a->business_id)->where('id', (int) $a->associacao_id)->value('nome');

        return is_string($nome) ? $nome : null;
    }
}
