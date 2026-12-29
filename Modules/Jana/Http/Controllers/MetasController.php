<?php

namespace Modules\Jana\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Jana\Entities\Meta;
use Modules\Jana\Entities\MetaPeriodo;
use Modules\Jana\Http\Requests\StoreMetaRequest;
use Modules\Jana\Http\Requests\UpdateMetaRequest;
use Modules\Jana\Jobs\ApurarMetaJob;

/**
 * Resource CRUD de metas (US-COPI-011 detalhe · 012 criar · 013 editar). Rotas vivas sob `/ia/metas`.
 *
 * ⚠️ O rótulo "STUB spec-ready" saiu daqui em 2026-08-27 porque era FALSO — e é a
 * mesma classe que o `JanaViewsSemAndaimeTest` impede de chegar ao cliente, só que
 * no docblock: afirmação em PRESENTE sobre o próprio estado, que apodrece
 * (§5 2026-08-17). O que o método faz hoje, medido: CRUD completo, `StoreMetaRequest`
 * e `UpdateMetaRequest` validando (D8.c Wave 14), gate Tier 0 via `findOrFail`.
 *
 * A LISTA de pendências do docblock antigo continua verdadeira, e por isso fica —
 * verificada em 2026-08-27, não herdada: `index()` não filtra (um `orderBy` só,
 * sem `Request`), não há permissão por ação (o grupo inteiro passa por
 * `can:jana.access`) e o retorno é Blade nas 4 telas, não JSON. Ver DoD no SPEC.md.
 */
class MetasController extends Controller
{
    public function index(Request $request)
    {
        // RUNBOOK-tela-unica §8 etapa 8: as metas abrem ao lado na tela única; `?classico=1` abre esta lista.
        if (! $request->boolean('classico') && TelaUnicaController::ligada((int) $request->session()->get('user.business_id'))) {
            return redirect()->route('jana.unica', ['lado' => 'metas']);
        }

        $metas = Meta::orderByDesc('ativo')->orderBy('nome')->get();
        return view('copiloto::metas.index', compact('metas'));
    }

    /**
     * Cutover (RUNBOOK-metas §9.4 PR-4): criar, ver, editar e a fonte da meta vivem no
     * drawer do Painel `/ia` (`JanaMetaNovaDrawer` + `JanaMetaDrawer`). Desde a etapa 8 da tela
     * única o link antigo abre as Metas ao lado da conversa (`/ia/unica?lado=metas`). As 4 Blades saíram;
     * as rotas GET ficam como redirect pra quem tem link antigo. `show`/`edit` seguem com
     * `findOrFail` ANTES do redirect: meta de outro tenant continua 404 (Tier 0).
     */
    public function create()
    {
        return redirect()->route('jana.unica', ['lado' => 'metas']);
    }

    /**
     * Tier 0 (ADR 0093) — o DONO da meta é decidido pelo servidor, nunca pelo payload.
     *
     * É o gate que o docblock do `StoreMetaRequest` já descrevia — *"se business_id veio
     * no payload, controller verifica que matcha session OU user é superadmin antes de
     * persistir"* — e que o controller nunca executava. Mesma família do IDOR que o
     * #4474 fechou no `PeriodosController`, aqui no eixo **ESCRITA**: `HasBusinessScope`
     * só adiciona global scope de SELECT, e nenhum scope cobre INSERT.
     *
     * DOIS defeitos medidos no CI (MySQL real) pelo baseline da F2, com a mesma raiz:
     *  1. sem `business_id` no payload, o campo não era preenchido e a coluna (que é
     *     `nullable`) ficava **NULL** — a meta nascia "de plataforma": sumia da lista do
     *     próprio dono (o scope filtra `business_id = sessão`) e aparecia para superadmin
     *     de QUALQUER tenant (o scope faz `orWhereNull`).
     *  2. com `business_id` de outro tenant no payload, criava lá. O form Blade nunca
     *     manda o campo — não havia uso legítimo pela UI.
     *
     * A regra de superadmin espelha `App\Scopes\ScopeByBusiness` (`jana.superadmin` vê o
     * próprio tenant + `NULL`), pra não existir um segundo conceito de "quem é plataforma".
     *
     * @see Modules/Jana/Tests/Feature/MetasControllerBaselineTest.php
     */
    public function store(StoreMetaRequest $request)
    {
        // D8.c (Wave 14) — FormRequest dedicado substitui validate() inline.
        // Regras endurecidas: slug regex, whitelist unidade/tipo, msgs PT-BR.
        $data = $request->validated();

        $tenant = session('user.business_id');

        if ($request->has('business_id')) {
            $pedido = $data['business_id'] ?? null;   // null explícito = meta de plataforma
            abort_unless(
                auth()->user()?->can('jana.superadmin') || (int) $pedido === (int) $tenant,
                403,
                'Sem permissão para criar meta em outro business.'
            );
            $businessId = $pedido === null ? null : (int) $pedido;
        } else {
            $businessId = $tenant !== null ? (int) $tenant : null;
        }

        $meta = Meta::create(array_merge($data, [
            'business_id'        => $businessId,
            'ativo'              => true,
            'criada_por_user_id' => auth()->id(),
            'origem'             => 'manual',
        ]));

        // O ALVO nasce JUNTO com a meta, quando veio (2026-09-21).
        //
        // Ate aqui este metodo criava SO a `Meta`, enquanto o irmao via IA
        // (`ChatController@escolher`) criava `Meta` + `MetaPeriodo` + `MetaFonte` e
        // ainda despachava o `ApurarMetaJob`. A assimetria nao era teorica: medidas
        // em producao, as 5 metas do tenant tinham ZERO periodo, ZERO apuracao e ZERO
        // fonte, e por isso os 5 cards do Painel saiam identicos, em "Aguardando
        // apuracao...". Sem `periodo_atual` nao ha alvo; sem alvo nao ha barra, nao ha
        // "% do alvo" e nao ha projecao.
        //
        // ⚠️ O que este bloco NAO resolve, e e residual DECLARADO: a `MetaFonte`.
        // Sem fonte a meta nao apura — e isso o proprio `buildMetasPayload` ja dizia
        // ("`null` = meta sem fonte gravada, que e estado REAL: sem fonte a meta nao
        // apura"). Nao se cria fonte aqui porque NAO EXISTE UI pra ela em lugar nenhum:
        // a tela `copiloto::fontes.show` e somente-leitura e declara, no proprio corpo,
        // que "o editor com previa do resultado antes de salvar e a US-COPI-040".
        // Inventar um campo de SQL no drawer seria pior que o buraco.
        //
        // `Meta::create` ignora as chaves de periodo por `$fillable`, entao elas chegam
        // no `$data` sem sujar a meta — mas se lem aqui de forma explicita, e nao por
        // efeito colateral do merge.
        if ($request->temAlvo()) {
            MetaPeriodo::create([
                'meta_id'      => $meta->id,
                'tipo_periodo' => $data['tipo_periodo'] ?? 'mes',
                'data_ini'     => $data['data_ini'],
                'data_fim'     => $data['data_fim'],
                'valor_alvo'   => $data['valor_alvo'],
                'trajetoria'   => $data['trajetoria'] ?? 'linear',
            ]);
        }

        // O drawer de criação (PR-2b) posta daqui sem sair do Painel — mesma regra das
        // outras ações: origem Inertia volta pra origem, HTTP comum mantém o de sempre.
        return $this->voltarPara($request, (int) $meta->id);
    }

    /**
     * Pra onde volta depois de uma ação de escrita.
     *
     * O drawer do Painel (`JanaMetaDrawer`, PR-2 do RUNBOOK-metas §9.4) faz a ação SEM sair
     * de `/ia` — mandar ele pro `metas.show` (Blade) desfaria justamente o que o drawer
     * existe pra resolver. Requisição do Inertia volta pra origem; requisição comum mantém
     * o redirect de sempre, que é o que o baseline F2 assevera em 3 casos.
     */
    private function voltarPara(Request $request, int $metaId)
    {
        return $request->header('X-Inertia')
            ? back()
            : redirect()->route('jana.metas.show', $metaId);
    }

    public function show($id)
    {
        Meta::findOrFail($id);

        return redirect()->route('jana.unica', ['lado' => 'metas']);
    }

    public function edit($id)
    {
        Meta::findOrFail($id);

        return redirect()->route('jana.unica', ['lado' => 'metas']);
    }

    public function update(UpdateMetaRequest $request, $id)
    {
        // D8.c (Wave 14) — FormRequest valida partial update (sometimes) +
        // whitelist nos enums. Antes era `only([...])` sem validação alguma.
        $meta = Meta::findOrFail($id);
        $meta->update($request->validated());

        return $this->voltarPara($request, (int) $meta->id);
    }

    public function destroy(Request $request, $id)
    {
        // SOFT de propósito (RUNBOOK §3): a linha sobrevive, e por isso a UI diz
        // "desativar", nunca "excluir".
        Meta::findOrFail($id)->update(['ativo' => false]);

        return $request->header('X-Inertia')
            ? back()
            : redirect()->route('jana.metas.index');
    }

    /**
     * Enfileira a reapuração da meta na data de hoje (US-COPI-031).
     *
     * Multi-tenant Tier 0 (ADR 0093): quem garante o isolamento aqui é o
     * `Meta::findOrFail` — `MetaApuracao` NÃO tem coluna `business_id` (o scope é
     * indireto, via `meta_id`), então tocar apuração a partir do `$id` cru da URL
     * vazaria entre tenants. Carregue a Meta pelo global scope ANTES de tudo.
     *
     * ⚠️ A outra metade do DoD da US-COPI-031 — "apaga MetaApuracao do range" —
     * segue ABERTA, e não é esquecimento: a rota `POST /ia/metas/{id}/reapurar`
     * não tem parâmetro de range. Apagar todas as apurações pra reexecutar só
     * `now()` destruiria as 12 janelas que a US-COPI-011 exige na tela de detalhe.
     * Como `ApuracaoService::apurar()` é idempotente por
     * (`meta_id`, `data_ref`, `fonte_query_hash`), o dispatch abaixo já sobrescreve
     * a apuração do dia — que é o caso de uso real (correção retroativa de venda).
     * Reapurar um intervalo exige contrato de rota novo: decisão [W].
     */
    public function reapurar(Request $request, $id)
    {
        $meta = Meta::findOrFail($id);

        // businessId explícito: o worker da fila (CT 100) não tem `session()`, e o
        // docblock do próprio Job pede que callers novos passem — defesa em
        // profundidade contra scope drift entre o dispatch e a execução.
        ApurarMetaJob::dispatch($meta, now(), (int) $meta->business_id);

        return $this->voltarPara($request, (int) $meta->id)
            ->with('status', 'Reapuração enfileirada para hoje. O valor atualiza quando a fila processar.');
    }
}
