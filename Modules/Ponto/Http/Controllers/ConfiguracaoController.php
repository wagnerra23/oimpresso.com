<?php

namespace Modules\Ponto\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ponto\Entities\Rep;
use Modules\Ponto\Services\ParametrosDaEmpresa;

class ConfiguracaoController extends Controller
{
    /**
     * Painel de LEITURA dos parâmetros do módulo.
     *
     * ⚠️ O payload é montado por ALLOWLIST, e isso não é preciosismo: prop do Inertia viaja
     * inteira no HTML servido ao browser, e `config('pontowr2')` carrega
     * `rep.certificado_icp_pass` — a senha do certificado ICP-Brasil usado pra assinar
     * marcação (PKCS#7 A1). Antes desta mudança o config INTEIRO ia pra tela: 14 blocos,
     * incluindo o caminho e a senha do certificado, `esocial.*` e `ultimatepos.*`.
     *
     * Medido antes de mexer (sonda no CT 100, não leitura): com
     * `pontowr2.rep.certificado_icp_pass` definido, a string aparecia no corpo da resposta de
     * `/ponto/configuracoes` — status 200, para qualquer usuário com `ponto.access`.
     *
     * Os blocos abaixo são exatamente os que a tela renderiza (`Configuracoes/Index.tsx`).
     *
     * 2026-09-28 — a tela lia 13 chaves que não existem neste config (ex.: pedia
     * `tolerancia_marcacao_minutos`, o config tem `tolerancia_minutos_por_marcacao`) e
     * exibia "—"/"Não" onde havia valor: afirmava imutabilidade desligada num painel de
     * compliance. O `.tsx` passou a ler as chaves reais; `marcacao` (imutabilidade e hash) e
     * `esocial` entram porque agora são lidos. Contrato: `UC-CFGIDX-02` exige que TODA
     * chave lida pelo `.tsx` chegue aqui.
     *
     * Defendido por `UC-CFGIDX-01` e `UC-CFGIDX-02` (`Configuracoes/Index.casos.md`).
     */
    public function index(Request $request, ParametrosDaEmpresa $parametros): Response
    {
        $cfg = config('pontowr2');
        $businessId = (int) (session('business.id') ?? $request->user()->business_id);
        $lojas = $this->lojas($businessId);
        $loja = $lojas->contains('id', $request->integer('loja')) ? $request->integer('loja') : null;

        return $parametros->naLoja($loja, fn () => Inertia::render('Ponto/Configuracoes/Index', [
            'loja'  => $loja,
            'lojas' => $lojas,
            // CLT e banco de horas: o valor vigente DA EMPRESA (o que ela ajustou, senão o padrão
            // do sistema) — [W] 2026-12-15 "Ponto pode editar sim". O resto segue do sistema.
            'editavel' => [
                'pode_editar' => (bool) $request->user()?->can('ponto.configuracoes.manage'),
                'ajustadas'   => $parametros->ajustadas($businessId),
                'faixas'      => collect(ParametrosDaEmpresa::EDITAVEIS)
                    ->map(fn ($f) => ['tipo' => $f[0], 'min' => $f[1], 'max' => $f[2]])->all(),
            ],
            'config' => [
                'clt'         => $parametros->bloco($businessId, 'clt'),
                'banco_horas' => $parametros->bloco($businessId, 'banco_horas'),
                'apuracao'    => $parametros->bloco($businessId, 'apuracao'),
                'aprovacao'   => $parametros->bloco($businessId, 'aprovacao'),
                // `Arr::except` e não uma lista de chaves permitidas: o bloco `rep` ganha
                // parâmetro novo com alguma frequência, e uma allowlist aqui faria o
                // parâmetro novo sumir da tela em silêncio. O que não pode passar é o
                // segredo, e ele é nomeado. Do certificado sai só SE está configurado.
                'rep'         => Arr::except($cfg['rep'] ?? [], ['certificado_icp_path', 'certificado_icp_pass'])
                    + ['certificado_icp_configurado' => filled($cfg['rep']['certificado_icp_path'] ?? null)],
                'afd'         => $cfg['afd'] ?? [],
                'marcacao'    => $parametros->bloco($businessId, 'marcacao'),
                // Allowlist aqui, ao contrário do `rep`: o bloco vai receber credencial do
                // eSocial quando a integração sair do stub, e ela não pode nascer exposta.
                'esocial'     => Arr::only($cfg['esocial'] ?? [], ['ambiente', 'eventos', 'tp_amb']),
            ],
        ]));
    }

    /**
     * Grava os parâmetros CLT e de banco de horas da empresa ([W] 2026-12-15).
     * Cada chave tem a faixa que a lei permite (ParametrosDaEmpresa::EDITAVEIS); valor igual
     * ao padrão do sistema apaga o ajuste. A empresa vem da sessão, nunca do corpo do pedido.
     */
    public function update(Request $request, ParametrosDaEmpresa $parametros): RedirectResponse
    {
        $regras = [];
        foreach (ParametrosDaEmpresa::EDITAVEIS as $chave => [$tipo, $min, $max]) {
            $campo = 'valores.' . str_replace('.', '__', $chave);
            $regras[$campo] = match ($tipo) {
                'bool'  => ['sometimes', 'boolean'],
                'float' => ['sometimes', 'numeric', "between:{$min},{$max}"],
                default => ['sometimes', 'integer', "between:{$min},{$max}"],
            };
        }
        $dados = $request->validate(['valores' => 'required|array'] + $regras);

        $valores = [];
        foreach ($dados['valores'] as $campo => $valor) {
            $valores[str_replace('__', '.', $campo)] = $valor;
        }

        $businessId = (int) (session('business.id') ?? $request->user()->business_id);
        $loja = $request->integer('loja') ?: null;
        abort_if($loja !== null && ! $this->lojas($businessId)->contains('id', $loja), 404);
        $semConta = array_filter(ParametrosDaEmpresa::PEDEM_CONTA_NOVA, fn ($c) => ! empty($valores[$c]));
        if ($semConta !== [] && ! ($valores['apuracao.conta_nova'] ?? $parametros->contaNova($businessId))) {
            throw \Illuminate\Validation\ValidationException::withMessages(
                array_fill_keys(array_map(fn ($c) => 'valores.' . str_replace('.', '__', $c), $semConta), 'Ligue antes a conta nova do dia, em Cálculo do dia.')
            );
        }
        $mudou = $parametros->naLoja($loja, fn () => $parametros->salvar($businessId, $valores, $request->user()?->id));

        return back()->with('success', $mudou
            ? 'Configuração salva. Vale para as próximas apurações; dias já apurados mudam só se forem reapurados.'
            : 'Nada mudou.');
    }

    /** Lojas da empresa, para a regra que muda por acordo ou sindicato. */
    private function lojas(int $businessId): \Illuminate\Support\Collection
    {
        return \Illuminate\Support\Facades\DB::table('business_locations')->where('business_id', $businessId)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
    }

    public function reps(Request $request): Response
    {
        $businessId = session('business.id') ?? $request->user()->business_id;
        $paginated = Rep::where('business_id', $businessId)
            ->orderBy('identificador')
            ->paginate(20)
            ->withQueryString();

        $paginated->getCollection()->transform(fn ($r) => [
            'id'            => $r->id,
            'tipo'          => $r->tipo,
            'identificador' => $r->identificador,
            'descricao'     => $r->descricao,
            'local'         => $r->local,
            'cnpj'          => $r->cnpj,
            'ativo'         => (bool) ($r->ativo ?? true),
        ]);

        return Inertia::render('Ponto/Configuracoes/Reps', [
            'reps' => $paginated,
        ]);
    }

    public function storeRep(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tipo'          => 'required|in:REP_P,REP_C,REP_A',
            'identificador' => 'required|string|size:17|unique:ponto_reps,identificador',
            'descricao'     => 'required|string|max:120',
            'local'         => 'nullable|string|max:120',
            'cnpj'          => 'nullable|string|size:14',
        ]);

        $validated['business_id'] = session('business.id') ?? $request->user()->business_id;
        Rep::create($validated);

        return back()->with('success', 'REP cadastrado.');
    }
}
