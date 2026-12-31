<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Entities\PendenciaDaOs;
use Modules\ComunicacaoVisual\Entities\Terceiro;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\CancelarOs;
use Modules\ComunicacaoVisual\Services\EntregasDaOs;
use Modules\ComunicacaoVisual\Services\FotosDeCampo;
use Modules\ComunicacaoVisual\Services\PendenciasDaOs;
use Modules\ComunicacaoVisual\Services\ServicoDeTerceiro;

/**
 * O que muda numa OS depois do aceite, cada ação com a sua função ligada (US-COMVIS-024):
 *   GET  /comunicacao-visual/api/os/{os}/cancelamento · POST …/cancelar      cancelar_os  (US-COMVIS-026)
 *   POST …/os/{os}/terceiros · POST …/terceiros/{id}/volta                  terceiros    (US-COMVIS-027)
 *   POST …/os/{os}/entregas · GET …/entregas/{id}/etiquetas · PUT …/os/{os}/prateleira   entregas (US-COMVIS-028)
 *   POST …/os/{os}/pendencias · PUT …/pendencias/{id}                       pendencias   (US-COMVIS-029)
 * Permissão `comvis.os.update_status`. Cancelar também exige ver o orçamento, porque mostra valor. Outra empresa = 404.
 */
class OsMudancaController extends Controller
{
    use ExigeRecurso;

    private const DOCUMENTO = ['numero' => ['nullable', 'string', 'max:60'], 'responsavel' => ['nullable', 'string', 'max:120'], 'hora_de' => ['nullable', 'date_format:H:i'], 'hora_ate' => ['nullable', 'date_format:H:i']];

    private const MUDAR = ['comvis.os.update_status'];

    public function previaDoCancelamento(int $os, CancelarOs $cancelar): JsonResponse
    {
        $biz = $this->entrarParaCancelar();

        return $this->tentar(fn () => $cancelar->previa($biz, $os));
    }

    public function cancelar(Request $request, int $os, CancelarOs $cancelar): JsonResponse
    {
        $biz = $this->entrarParaCancelar();
        $d = $request->validate(['motivo' => ['required', 'string', 'max:500'], 'responsavel' => ['required', Rule::in(['cliente', 'grafica'])],
            'valor_cobrar' => ['required', 'numeric', 'min:0']], ['motivo.required' => 'Conte o motivo do cancelamento.', 'valor_cobrar.required' => 'Diga quanto cobrar (pode ser zero).']);

        return $this->tentar(fn () => ['id' => $os, 'etapa' => $cancelar->cancelar($biz, $os, $d['motivo'], $d['responsavel'], $d['valor_cobrar'], (int) auth()->id())->status_etapa]);
    }

    public function terceiro(Request $request, int $os, ServicoDeTerceiro $terceiros): JsonResponse
    {
        $biz = $this->entrar('terceiros', self::MUDAR);
        $d = $request->validate(['tipo' => ['required', Rule::in(Terceiro::TIPOS)], 'descricao' => ['required', 'string', 'max:255'],
            'fornecedor_id' => ['nullable', 'integer', 'min:1'], 'custo' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'enviado_em' => ['nullable', 'date'], 'prometido_para' => ['nullable', 'date'], 'refaz_id' => ['nullable', 'integer', 'min:1']],
            ['descricao.required' => 'Diga o que vai para o terceiro.']);

        return $this->tentar(fn () => ['id' => $terceiros->registrar($biz, $os, $d, (int) auth()->id())->id], 201);
    }

    public function voltaDoTerceiro(Request $request, int $id, ServicoDeTerceiro $terceiros): JsonResponse
    {
        $biz = $this->entrar('terceiros', self::MUDAR);
        $d = $request->validate(['situacao' => ['required', Rule::in(['recebido', 'com_defeito', 'cancelado'])], 'motivo' => ['nullable', 'string', 'max:500']]);

        return $this->tentar(fn () => ['id' => $id, 'situacao' => $terceiros->voltou($biz, $id, $d['situacao'], $d['motivo'] ?? null)->situacao]);
    }

    public function entrega(Request $request, int $os, EntregasDaOs $entregas): JsonResponse
    {
        $biz = $this->entrar('entregas', self::MUDAR);
        $d = $request->validate(['tipo' => ['required', Rule::in(['entrega', 'avaria'])], 'itens' => ['required', 'array', 'min:1'], 'itens.*.id' => ['required', 'integer', 'distinct'],
            'itens.*.quantidade' => ['required', 'integer', 'min:0'], 'recebido_por' => ['nullable', 'string', 'max:120'], 'volumes' => ['nullable', 'integer', 'min:1', 'max:999'],
            'observacoes' => ['nullable', 'string', 'max:500'], 'transportadora' => ['nullable', 'string', 'max:100'], 'rastreio' => ['nullable', 'string', 'max:60'],
            'chave' => ['nullable', 'uuid']]);

        return $this->tentar(fn () => [
            'id' => $entregas->registrar($biz, $os, $d['tipo'], array_column($d['itens'], 'quantidade', 'id'), $d['recebido_por'] ?? null, (int) ($d['volumes'] ?? 1), $d['observacoes'] ?? null, (int) auth()->id(), ['transportadora' => $d['transportadora'] ?? null, 'rastreio' => $d['rastreio'] ?? null], $d['chave'] ?? null)->id,
            'saldo' => array_values($entregas->saldo($biz, $os)),
        ], 201);
    }

    /** Uma etiqueta por volume, "1 de 3" (100 × 60 mm). Sem valor nem telefone: a etiqueta anda fora da gráfica. */
    public function etiquetas(int $id): Response
    {
        $biz = $this->entrar('entregas', ['comvis.os.view', 'comvis.os.update_status']);
        $e = DB::table('comvis_entregas as e')->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'e.os_id')->on('o.business_id', '=', 'e.business_id'))
            ->leftJoin('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'o.orcamento_id')->on('orc.business_id', '=', 'e.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')->on('c.business_id', '=', 'e.business_id'))
            ->where('e.business_id', $biz)->where('e.id', $id)->where('e.tipo', 'entrega')
            ->first(['e.volumes', 'e.created_at', 'o.numero', 'o.prateleira', 'e.transportadora', 'e.rastreio', 'orc.entregar_a', 'c.name as cliente']) ?? abort(404);

        return Pdf::loadView('comunicacao-visual::pdf.etiquetas-volume', ['e' => $e, 'pecas' => DB::table('comvis_entrega_itens as ei')->join('comvis_os_itens as i', fn ($j) => $j->on('i.id', '=', 'ei.os_item_id')->on('i.business_id', '=', 'ei.business_id'))
            ->where('ei.business_id', $biz)->where('ei.entrega_id', $id)->orderBy('i.ordem')->get(['i.descricao', 'ei.quantidade'])->map(fn ($p) => (int) $p->quantidade.' × '.$p->descricao)->implode(', '), 'empresa' => (string) DB::table('business')->where('id', $biz)->value('name')])
            ->setPaper([0, 0, 283.46, 170.08])->stream('etiquetas-'.preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $e->numero).'.pdf');
    }

    public function prateleira(Request $request, int $os): JsonResponse
    {
        $biz = $this->entrar('entregas', self::MUDAR);
        $onde = trim((string) ($request->validate(['prateleira' => ['nullable', 'string', 'max:40']])['prateleira'] ?? ''));

        return $this->tentar(function () use ($biz, $os, $onde) {
            Os::query()->where('comvis_os.business_id', $biz)->whereKey($os)->firstOrFail()->forceFill(['prateleira' => $onde !== '' ? $onde : null])->save();

            return ['prateleira' => $onde !== '' ? $onde : null];
        });
    }

    public function pendencia(Request $request, int $os, PendenciasDaOs $pendencias): JsonResponse
    {
        $biz = $this->entrar('pendencias', self::MUDAR);
        $d = $request->validate(['tipo' => ['required', Rule::in(PendenciaDaOs::TIPOS)], 'descricao' => ['required', 'string', 'max:255'], 'validade' => ['nullable', 'date']] + self::DOCUMENTO,
            ['descricao.required' => 'Diga o que falta.']);

        return $this->tentar(fn () => ['id' => $pendencias->criar($biz, $os, $d['tipo'], $d['descricao'], $d['validade'] ?? null, (int) auth()->id(), $d)->id], 201);
    }

    public function resolverPendencia(Request $request, int $id, PendenciasDaOs $pendencias): JsonResponse
    {
        $biz = $this->entrar('pendencias', self::MUDAR);
        $d = $request->validate(['resolvida' => ['required', 'boolean'], 'validade' => ['nullable', 'date']] + self::DOCUMENTO);

        return $this->tentar(fn () => ['id' => $id, 'resolvida' => $pendencias->resolver($biz, $id, (bool) $d['resolvida'], (int) auth()->id(), $d['validade'] ?? null, $d)->resolvida_em !== null]);
    }

    public function apagarPendencia(int $id, PendenciasDaOs $pendencias): JsonResponse
    {
        $biz = $this->entrar('pendencias', self::MUDAR);

        return $this->tentar(function () use ($biz, $id, $pendencias) {
            $pendencias->apagar($biz, $id, (int) auth()->id());

            return ['id' => $id];
        });
    }

    /** O arquivo da licença, da ART ou da autorização (US-COMVIS-064). */
    public function arquivoDoDocumento(Request $request, int $id, FotosDeCampo $fotos): JsonResponse
    {
        $biz = $this->entrar('pendencias', self::MUDAR);
        $d = $request->validate(['arquivo' => ['required', 'file', 'max:20480', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf']], ['arquivo.mimetypes' => 'Mande PDF ou imagem.']);
        DB::table('comvis_os_pendencias')->where('business_id', $biz)->where('id', $id)->where('tipo', 'documento')->exists() || abort(404);

        return $this->tentar(fn () => ['id' => $fotos->anexar($biz, 'documento', $id, $d['arquivo'], null, null, null, (int) auth()->id())->id], 201);
    }

    public function verDocumento(int $id, FotosDeCampo $fotos): Response
    {
        $biz = $this->entrar('pendencias', ['comvis.os.view', 'comvis.os.update_status']);
        DB::table('comvis_os_pendencias')->where('business_id', $biz)->where('id', $id)->exists() || abort(404);
        $ultimo = DB::table('comvis_fotos')->where('business_id', $biz)->where('dono', 'documento')->where('dono_id', $id)->max('id') ?? abort(404);
        $c = $fotos->conteudo($biz, (int) $ultimo) ?? abort(404);

        return response($c['corpo'], 200, ['Content-Type' => $c['tipo'], 'Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function entrarParaCancelar(): int
    {
        $this->exigirPermissao(['comvis.orcamento.view', 'comvis.orcamento.create']);

        return $this->entrar('cancelar_os', self::MUDAR);
    }
}
