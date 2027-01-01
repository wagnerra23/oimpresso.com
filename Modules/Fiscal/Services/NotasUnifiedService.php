<?php

namespace Modules\Fiscal\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Fiscal\Http\Controllers\NfeCockpitController;
use Modules\NfeBrasil\Http\Middleware\PermissaoNfe;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NFSe\Http\Controllers\NfseController;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Services\Danfse;
use Modules\NFSe\Services\SaidaDaNfseRecusada;

/**
 * Lista unificada de notas (NF-e/NFC-e + NFS-e) do cockpit Fiscal — DADO REAL.
 *
 * POR QUE EXISTE (CU-FISC-16 · 2026-09-02)
 *   O `CockpitController` servia `mockNotasUnificadas()`: 10 notas fictícias, com
 *   cliente, valor e prazo inventados. Medido em produção no mesmo dia, o efeito era
 *   uma tela que se contradiz — header "Maio 2026 · 0 notas" (KPI real, vindo de
 *   NfeEmissao), lista com 10 linhas "Autorizada" (mock) e chip "Todas 18" (outro
 *   mock). Três números para a mesma coisa, e o operador não tem como saber qual é o
 *   real. Com o certificado A1 vencido há 26 dias no mesmo cockpit, a leitura natural
 *   de quem abre a tela é "está tudo funcionando" — e não está.
 *
 *   Este é o `NotasUnifiedService::query()` que o TODO[CL] do controller já previa.
 *   Não inventa padrão: espelha `NfeCockpitController::mapRow()`, que já servia dado
 *   real na tela irmã (/fiscal/nfe), inclusive a janela legal de cancelamento.
 *
 * TIER 0
 *   Os dois modelos têm escopo global por business (ADR 0093), com traits DIFERENTES:
 *   `NfeEmissao` usa `App\Concerns\HasBusinessScope`; `NfseEmissao` usa
 *   `Modules\NFSe\Models\Concerns\NfseBusinessScope`, do próprio módulo NFSe. As
 *   queries aqui NÃO usam withoutGlobalScopes.
 *   ⚠️ Os dois filtram a partir de `session('user.business_id')` e, SEM sessão (CLI,
 *   job), não filtram nada. Este serviço só é seguro chamado de request web
 *   autenticada; fora dela, tem que receber o business explícito.
 */
class NotasUnifiedService
{
    /** Teto de linhas servidas ao cockpit (é resumo; a lista completa vive em /fiscal/nfe). */
    public const LIMITE = 50;

    /**
     * As que pedem ação entram além das LIMITE mais novas: sem isso a recusada antiga contava no topo e
     * sumia de "Pra resolver hoje" (UC-FCKP-35). O teto é só proteção de carga, por tipo de nota.
     */
    public const LIMITE_PEDE_ACAO = 500;

    /**
     * @return array<int, array<string, mixed>> Notas da mais recente pra mais antiga.
     */
    public function listar(): array
    {
        return $this->nfe()
            ->concat($this->nfse())
            ->sortByDesc(fn (array $n) => $n['sortKey'] ?? '')
            ->values()
            ->filter(fn (array $n, int $i) => $i < self::LIMITE || $this->pedeAcao($n))
            ->map(function (array $n) {
                unset($n['sortKey']);

                return $n;
            })
            ->values()
            ->all();
    }

    /**
     * Contadores das visões salvas — derivados da MESMA fonte da lista.
     *
     * Antes vinham de `mockSavedViewCounts()`, e era daí que saía o "Todas 18" que
     * contradizia as 10 linhas renderizadas. Derivar da lista faz o chip e a tabela
     * concordarem por construção.
     *
     * @param  array<int, array<string, mixed>>  $notas
     * @return array<string, int>
     */
    public function contadores(array $notas): array
    {
        $c = new Collection($notas);

        // ⚠️ As chaves são os `id` das SAVED_VIEWS do Cockpit.tsx, VERBATIM — o frontend
        // lê `savedViewCounts[v.id] ?? 0`, então chave divergente não dá erro: o chip
        // mostra 0 em silêncio (verde no CI, inerte na tela). Medido em Cockpit.tsx:158-163.
        return [
            'todas'       => $c->count(),
            'resolver'    => $c->filter(fn (array $n) => $this->pedeAcao($n))->count(),
            'janela24'    => $c->filter(fn (array $n) => ($n['prazoCancel'] ?? null) !== null)->count(),
            'processando' => $c->filter(fn (array $n) => $n['status'] === 'processando')->count(),
            'nfse'        => $c->where('kind', 'nfse')->count(),
            'nfce'        => $c->where('modelo', 65)->count(),
        ];
    }

    /** @param  array<string, mixed>  $n */
    protected function pedeAcao(array $n): bool
    {
        return ($n['statusKind'] ?? '') === 'sefaz'
            ? in_array($n['situacao'] ?? '', NfeCockpitController::STATUS_REQUER_ACAO, true)
            : (bool) ($n['emAberto'] ?? false);
    }

    /** NF-e / NFC-e — espelha NfeCockpitController::mapRow(). */
    protected function nfe(): Collection
    {
        $query = NfeEmissao::query()->orderByDesc('emitido_em');

        // UC-FCKP-26 · se a nota tem XML no backbone de arquivos (o mesmo que o
        // DanfeService::obterXmlContents lê primeiro). Uma subconsulta só, sem N+1.
        if (Schema::hasTable('arquivos')) {
            $query->withExists(['arquivos as tem_xml_arquivo' => fn ($q) => $q
                ->where('sub_destination', 'nfe-xml')
                ->where('bucket', 'active')]);
        }

        $podeConsultar = $this->podeAlgum(PermissaoNfe::CONSULTA);
        $podeRetransmitir = $this->podeAlgum('superadmin,fiscal.nfe.acoes');

        $notas = (clone $query)->limit(self::LIMITE)->get();
        $notas = $notas->concat((clone $query)->whereIn('status', NfeCockpitController::STATUS_REQUER_ACAO)
            ->whereNotIn('id', $notas->modelKeys())->limit(self::LIMITE_PEDE_ACAO)->get());
        $clientes = ClienteDaNota::dasVendas((int) session('user.business_id'), $notas->pluck('transaction_id')->all());

        return $notas
            ->map(function (NfeEmissao $e) use ($podeConsultar, $podeRetransmitir, $clientes): array {
                // `(array)` e nao `?? []`: o cast 'array' do model faz o PHPStan ver
                // metadata como nao-nullable, e o `??` vira erro no ratchet. O cast
                // resolve os dois lados — null vira [] em runtime.
                $meta = (array) $e->metadata;
                $modelo = (int) $e->modelo;
                $quem = ClienteDaNota::campos($meta, $clientes[$e->transaction_id] ?? null);

                return [
                    'id'          => 'nfe-' . $e->id,
                    'tipo'        => $modelo === 65 ? 'NFC-e' : 'NF-e',
                    'kind'        => 'nfe',
                    'num'         => (string) $e->numero,
                    'serie'       => (string) $e->serie ?: null,
                    'when'        => $e->emitido_em?->format('d/m H:i'),
                    'cliente'     => $quem['nome'] ?? '—',
                    'doc'         => $quem['cnpj'] ?? $quem['cpf'] ?? '—',
                    'cnpj'        => $quem['cnpj'],
                    'cpf'         => $quem['cpf'],
                    'uf'          => $quem['uf'],
                    'venda'       => $e->transaction_id ? 'V-' . $e->transaction_id : null,
                    'ref'         => null,
                    'keyOrCode'   => $e->chave_44,
                    'status'      => (int) ($e->cstat ?? 0),
                    'statusKind'  => 'sefaz',
                    'situacao'    => (string) $e->status,
                    'transactionId' => $e->transaction_id ? (int) $e->transaction_id : null,
                    'rejMsg'      => $e->motivo,
                    'modelo'      => $modelo,
                    'value'       => (float) $e->valor_total,
                    'prazoCancel' => $this->janelaCancelamento($e),
                    'emittedAtIso' => $e->emitido_em?->toIso8601String(),
                    'prazoMinutos' => NfeEmissao::prazoDeCancelamento((string) $modelo, $e->chave_44),
                    'prazoCce'    => null,
                    'acoes'       => $this->acoesNfe($e, $podeConsultar, $podeRetransmitir),
                    'sortKey'     => $e->emitido_em?->toIso8601String() ?? '',
                ];
            });
    }

    /**
     * UC-FCKP-26 · o que a linha da NF-e/NFC-e oferece. Cada ação só existe quando o
     * arquivo existe e a pessoa passa no mesmo gate da rota que a ação chama:
     *   - XML: POST /nfe-brasil/emissoes/lote/xml com o id (mesma porta da tela de NF-e);
     *   - PDF: GET /nfe-brasil/emissoes/{id}/danfe-pdf (a DANFE é gerada a partir do XML);
     *   - ↻:  POST /fiscal/acoes/nfe/{id}/retransmitir, com a whitelist do AcoesController
     *         e sem o cStat 204 (a chave já está na SEFAZ: retransmitir duplica).
     *
     * @return array{xmlLoteId: int|null, pdfUrl: string|null, retransmitirUrl: string|null}
     */
    protected function acoesNfe(NfeEmissao $e, bool $podeConsultar, bool $podeRetransmitir): array
    {
        $temXml = $e->status === 'autorizada'
            && (filled($e->xml_path) || (bool) ($e->getAttribute('tem_xml_arquivo') ?? false));

        $retransmite = $podeRetransmitir
            && in_array($e->status, ['rejeitada', 'denegada', 'erro_envio'], true)
            && (int) ($e->cstat ?? 0) !== 204;

        return [
            'xmlLoteId'       => $podeConsultar && $temXml ? (int) $e->id : null,
            'pdfUrl'          => $podeConsultar && $temXml ? route('nfe-brasil.emissoes.danfe-pdf', $e->id) : null,
            'retransmitirUrl' => $retransmite ? route('fiscal.acoes.nfe.retransmitir', $e->id) : null,
        ];
    }

    /** Alguma das permissões da lista (vírgula), como o PermissaoNfe faz. */
    protected function podeAlgum(string $lista): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        foreach (explode(',', $lista) as $p) {
            if ($user->can(trim($p))) {
                return true;
            }
        }

        return false;
    }

    /** NFS-e — municipal: sem cstat nem modelo da SEFAZ estadual. */
    protected function nfse(): Collection
    {
        // UC-FCKP-26 · mesmo critério da tela /fiscal/nfse (NfseCockpitController::mapRow).
        $podeVer = $this->podeAlgum('nfse.view');

        $notas = NfseEmissao::query()->orderByDesc('created_at')->limit(self::LIMITE)->get();
        $recusadas = NfseEmissao::query()->recusadaEmAberto()->orderByDesc('created_at')->limit(self::LIMITE_PEDE_ACAO)->get();
        $emAberto = $recusadas->modelKeys();
        $notas = $notas->concat($recusadas->except($notas->modelKeys()));

        return $notas->toBase()->map(function (NfseEmissao $n) use ($podeVer, $emAberto): array {
            $recusa = app(SaidaDaNfseRecusada::class)->daNota($n);

            return [
                'acoes'       => [
                    'xmlUrl'          => $podeVer && NfseController::temXmlDaNota($n->xml_retorno) ? route('nfse.xml', $n->id) : null,
                    'pdfUrl'          => $podeVer && Danfse::disponivel($n) ? route('nfse.pdf', $n->id) : null,
                    'retransmitirUrl' => null, // NFS-e não tem retransmissão por esta tela
                ],
                'id'          => 'nfse-' . $n->id,
                'tipo'        => 'NFS-e',
                'kind'        => 'nfse',
                'num'         => (string) ($n->numero ?? $n->rps_numero ?? '—'),
                'serie'       => (string) $n->serie ?: null,
                // Só `competencia`: ela tem cast 'date' no model, então o `?->` já cobre o
                // nulo e um `?? $n->created_at` vira código morto pro PHPStan (foi este o
                // último erro do ratchet neste PR). Semanticamente é o campo certo — a
                // competência da NFS-e é o mês de referência, não a data de criação da linha.
                'when'        => $n->competencia?->format('m/Y'),
                'cliente'     => $n->tomador_nome ?? '—',
                'doc'         => $n->tomador_cnpj ?? $n->tomador_cpf ?? '—',
                'cnpj'        => $n->tomador_cnpj,
                'uf'          => $n->tomador_municipio_ibge,
                'venda'       => $n->transaction_id ? 'OS #' . $n->transaction_id : null,
                'ref'         => null,
                'keyOrCode'   => $n->lc116_codigo,
                'codServ'     => $n->lc116_codigo,
                'iss'         => ((string) $n->aliquota_iss) === '' ? null : round((float) $n->aliquota_iss * 100, 2), // fração no banco, percentual na tela
                'competencia' => $n->competencia?->format('m/Y'),
                'status'      => $n->status ?? 'processando',
                'statusKind'  => 'nfse',
                'rejMsg'      => $recusa['texto'] ?? $n->erro_mensagem, // o mesmo motivo da gaveta; a frase gravada pode ser antiga
                'recusa'      => $recusa,
                'emAberto'    => in_array($n->id, $emAberto, true),
                'modelo'      => null,
                'value'       => (float) $n->valor_servicos,
                'prazoCancel' => null,
                'prazoCce'    => null,
                'sortKey'     => $n->created_at?->toIso8601String() ?? '',
            ];
        });
    }

    /**
     * Quanto falta para o prazo de cancelar acabar, pela regra da nota (estado e modelo).
     *
     * @return array{label: string, urgency: string}|null
     */
    protected function janelaCancelamento(NfeEmissao $e): ?array
    {
        $minutos = $e->minutosParaCancelar();
        if ($minutos === null || $minutos <= 0) {
            return null;
        }
        if ($minutos < 60) {
            return ['label' => $minutos . 'min', 'urgency' => 'crit'];
        }
        $restantes = intdiv($minutos, 60);

        return [
            'label'   => $restantes >= 24 ? intdiv($restantes, 24) . 'd' : $restantes . 'h',
            'urgency' => $restantes <= 6 ? 'crit' : ($restantes <= 24 ? 'warn' : 'ok'),
        ];
    }
}
