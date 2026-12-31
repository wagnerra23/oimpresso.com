<?php

namespace Modules\Jana\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Modules\Jana\Entities\Meta;
use Modules\Jana\Entities\MetaFonte;
use Modules\Jana\Services\ApuracaoService;

/**
 * A raiz do módulo (`GET /ia`) leva à tela única (`/ia/unica`), e aqui mora o payload das metas que ela mostra.
 *
 * O Painel saiu em 2026-12-31 (decisão [W]: "1 painel deve se juntar junto com visão geral ou morrer"). Os números foram
 * para a Visão geral (`/home`, #13786) e as metas já abriam ao lado da conversa. O endereço antigo, `/ia?classico=1`,
 * entra pelo mesmo redirecionamento.
 */
class IndexController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('jana.unica');
    }

    /**
     * D6.a defer closure — hidrata metas ativas do business com eager loads.
     * Multi-tenant Tier 0: filtra por business_id (ou repo-wide null) — ADR 0093.
     */
    public function buildMetasPayload(int $businessId, ApuracaoService $apuracao): \Illuminate\Support\Collection
    {
        $metas = Meta::where('ativo', true)
            ->where(function ($q) use ($businessId) {
                $q->where('business_id', $businessId)
                  ->orWhereNull('business_id');
            })
            ->with([
                'periodoAtual',
                'ultimaApuracao',
                // As 12 MAIS RECENTES (era `orderBy('data_ref')`: com 13+ apurações o drawer
                // mostrava as 12 mais ANTIGAS — a Blade `metas/show`, que este payload
                // substitui no cutover, sempre mostrou as últimas). A série volta em ordem
                // crescente no `map` abaixo, que é como o drawer desenha.
                'apuracoes' => fn ($q) => $q->orderByDesc('data_ref')->limit(12),
                // A fonte herda tenancy do parent (`BelongsToBusinessViaParent`) e NAO
                // precisa de dispensa nenhuma — medido em 2026-09-08, depois de eu ter
                // posto um `withoutGlobalScope` aqui por uma armadilha que NAO existe:
                //
                //   · usuario COMUM  — `ScopeByBusiness` filtra `business_id = <sessao>`
                //     ESTRITO, entao meta de plataforma (nulo) nem chega no payload; toda
                //     meta que chega casa o escopo do parent.
                //   · SUPERADMIN     — `ScopeByBusiness` abre pra `= X OR IS NULL`, e o
                //     `ScopeByBusinessViaParent` abre EXATAMENTE igual pro parent.
                //
                // Nos dois papeis os dois escopos concordam. Quem provou foi o UC-JPAIN-22:
                // ele reprovou em `expect($plataforma)->not->toBeNull()` — o que sumia era a
                // META, nunca a fonte dela. Dispensar defesa Tier 0 sem necessidade e o
                // oposto do que a ADR 0093 pede.
                'fonte',
            ])
            ->get();

        return $metas->map(fn ($meta) => [
            // Farol vem do SERVIDOR (ApuracaoService::farol) — o charter exigia
            // isso em §Goals e §Anti-hooks desde sempre, e o frontend calculava
            // assim mesmo. Agora ele só consome.
            'farol'              => $apuracao->farol($meta),
            // Projeção vem do SERVIDOR pelo mesmo motivo do farol (§Anti-hooks do
            // charter): a Page só consome. `null` = não há base pra projetar —
            // exatamente os casos em que o farol é 'cinza'.
            'projecao'           => $apuracao->projecao($meta),
            'id'                 => $meta->id,
            'slug'               => $meta->slug,
            'nome'               => $meta->nome,
            'unidade'            => $meta->unidade,
            'tipo_agregacao'     => $meta->tipo_agregacao,
            // Os tres abaixo vinham de `metas/show.blade.php` e nao existiam no payload.
            // `business_id` sai CRU: quem decide como escrever "Plataforma" x "este
            // negocio" e a tela; o back nao manda frase pronta.
            'origem'             => $meta->origem,
            'business_id'        => $meta->business_id,
            // A fonte vinha de `fontes/show.blade.php`, so-leitura por decisao (o editor
            // com previa do numero antes de salvar e a US-COPI-040). `null` = meta sem
            // fonte gravada, que e estado REAL: sem fonte a meta nao apura.
            'fonte'              => $this->fontePayload($meta),
            'periodo_atual'      => $meta->periodoAtual ? [
                'data_ini'   => $meta->periodoAtual->data_ini,
                'data_fim'   => $meta->periodoAtual->data_fim,
                'valor_alvo' => (float) $meta->periodoAtual->valor_alvo,
                'trajetoria' => $meta->periodoAtual->trajetoria,
            ] : null,
            'ultima_apuracao'    => $meta->ultimaApuracao ? [
                'data_ref'         => $meta->ultimaApuracao->data_ref,
                'valor_realizado'  => (float) $meta->ultimaApuracao->valor_realizado,
            ] : null,
            'apuracoes_recentes' => $meta->apuracoes->sortBy('data_ref')->map(fn ($a) => [
                'data_ref'        => $a->data_ref,
                'valor_realizado' => (float) $a->valor_realizado,
            ])->values(),
        ]);
    }

    /**
     * Payload da fonte da meta — o que a `fontes/show.blade.php` mostrava.
     *
     * Existe como METODO, e nao inline no `map`, por causa do analisador estatico:
     * `Meta::fonte()` declara `HasOne` SEM o generico, entao `$meta->fonte` chega
     * tipado como `Model` e acessar `->driver` vira "undefined property" (o PHPStan
     * acusou as 3 linhas). O `instanceof` abaixo e o que estreita o tipo.
     *
     * Tipar a relacao seria o conserto de RAIZ e e melhor — mas ela tem outros dois
     * consumidores vivos (`SqlDriver`, `ApuracaoService`), e mexer no tipo deles pode
     * acordar achado novo num PR que e sobre tela. Fica declarado, nao escondido.
     *
     * `null` = meta sem fonte gravada. Estado REAL: sem fonte a meta nao apura.
     */
    private function fontePayload(Meta $meta): ?array
    {
        $fonte = $meta->fonte;

        if (! $fonte instanceof MetaFonte) {
            return null;
        }

        return [
            'driver'      => $fonte->driver,
            'cadencia'    => $fonte->cadencia,
            'config_json' => $fonte->config_json,
        ];
    }
}
