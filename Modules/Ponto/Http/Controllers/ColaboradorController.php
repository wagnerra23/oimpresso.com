<?php

namespace Modules\Ponto\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Escala;

class ColaboradorController extends Controller
{
    public function index(Request $request): Response
    {
        $businessId = session('business.id') ?: $request->user()->business_id;
        $search = $request->input('q');
        // Situação da lista. Só 'sem-pis' filtra; qualquer outro valor (ou ausente) é "todos".
        // As outras situações do charter (Ativos · Só quem controla ponto · Desligados) seguem
        // a construir — não entram aqui sem UC e teste. UC-COLIDX-04.
        $situacao = $request->input('situacao') === 'sem-pis' ? 'sem-pis' : null;
        // Ordem no SERVIDOR (onda F backend, 2026-12-14) — whitelist; fora dela, matrícula.
        $ordem = in_array($request->input('ordem'), self::ORDENS, true) ? $request->input('ordem') : 'matricula';

        $paginated = Colaborador::where('business_id', $businessId)
            ->with(['user:id,first_name,last_name,email', 'escalaAtual:id,nome'])
            ->when($search, function ($q) use ($search) {
                // O bloco de busca precisa de grupo PRÓPRIO. Sem ele, o `where('business_id')`
                // acima fica do lado esquerdo de um OR e deixa de valer assim que a matrícula
                // ou o CPF casam. Medido no SQL (não suposto):
                //   (business_id = ? and exists(users…) or matricula like ? or cpf like ?)
                // Quem segurava sozinho era o global scope do trait HasBusinessScope, que o
                // Laravel adiciona como um segundo grupo ligado por AND (callScope →
                // addNewWheresWithinGroup). Isso é DEFESA ÚNICA: remover o trait do model ou
                // chamar withoutGlobalScopes() "pra simplificar" transformaria esta busca num
                // varredor de todos os empregadores. Com o grupo, volta a ser defesa dupla.
                // Comportamento observável não muda — UC-COLIDX-01 [T0] provava antes e segue
                // provando depois. ADR 0093 (multi-tenant Tier 0 IRREVOGÁVEL).
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('user', fn ($u) => $u->where('first_name', 'like', "%{$search}%"))
                        ->orWhere('matricula', 'like', "%{$search}%")
                        ->orWhere('cpf', 'like', "%{$search}%");
                });
            })
            // Grupo PRÓPRIO pelo mesmo motivo do bloco de busca: o `orWhere` solto deixaria o
            // `where('business_id')` do lado esquerdo de um OR, e a lista "Sem PIS" viraria um
            // varredor de todos os empregadores. PIS vazio conta como ausente — o AFD da
            // Portaria 671/2021 é chaveado por PIS e rejeita os dois do mesmo jeito.
            ->when($situacao === 'sem-pis', function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('pis')->orWhere('pis', '');
                });
            })
            ->when($ordem === 'nome', fn ($q) => $q->orderBy(
                DB::table('users')->select('first_name')
                    ->whereColumn('users.id', 'ponto_colaborador_config.user_id')
                    ->limit(1)
            ))
            ->when($ordem === 'admissao', fn ($q) => $q->orderByDesc('admissao'))
            ->orderBy('matricula')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $paginated->getCollection()->transform(fn ($c) => [
            'id'              => $c->id,
            'matricula'       => $c->matricula,
            // Lista é tela de varredura: CPF e PIS saem REDIGIDOS do servidor (UC-COLIDX-03,
            // LGPD Art. 46). A máscara só no front deixava o documento inteiro no payload
            // Inertia, legível no DevTools. Inteiros só no form de edição (`edit`).
            'cpf'             => self::redigirDigitos($c->cpf),
            'pis'             => self::redigirDigitos($c->pis),
            'nome'            => trim(optional($c->user)->first_name . ' ' . optional($c->user)->last_name) ?: '—',
            'email'           => optional($c->user)->email,
            'escala'          => optional($c->escalaAtual)->nome,
            'controla_ponto'  => (bool) $c->controla_ponto,
            'usa_banco_horas' => (bool) $c->usa_banco_horas,
            'admissao'        => optional($c->admissao)->format('Y-m-d'),
            'desligamento'    => optional($c->desligamento)->format('Y-m-d'),
        ]);

        return Inertia::render('Ponto/Colaboradores/Index', [
            'colaboradores' => $paginated,
            'search'        => $search,
            'situacao'      => $situacao,
            'ordem'         => $ordem,
        ]);
    }

    /**
     * Mesmo formato do `redigirDigitos` do front (`Lib/format-br.ts`): só os 3 últimos dígitos
     * visíveis, o resto vira `•`. Valor mais curto que a janela é escondido inteiro. Sem dígito
     * devolve null — a tela lê null como "PIS não cadastrado".
     */
    public static function redigirDigitos(?string $valor, int $visiveis = 3): ?string
    {
        $d = preg_replace('/\D/', '', (string) $valor);
        if ($d === '' || $d === null) {
            return null;
        }
        $n = strlen($d);
        if ($n <= $visiveis) {
            return str_repeat('•', $n);
        }

        return str_repeat('•', $n - $visiveis) . substr($d, -$visiveis);
    }

    /** Ordens aceitas na lista (whitelist). `admissao` = mais recentes primeiro. */
    public const ORDENS = ['matricula', 'nome', 'admissao'];

    public function edit($id): Response
    {
        $colaborador = Colaborador::with(['user', 'escalaAtual'])->findOrFail($id);
        $businessId = session('business.id') ?: request()->user()->business_id;

        return Inertia::render('Ponto/Colaboradores/Edit', [
            'colaborador' => [
                'id'              => $colaborador->id,
                'matricula'       => $colaborador->matricula,
                'cpf'             => $colaborador->cpf,
                'pis'             => $colaborador->pis,
                'nome'            => trim(optional($colaborador->user)->first_name . ' ' . optional($colaborador->user)->last_name) ?: '—',
                'email'           => optional($colaborador->user)->email,
                'controla_ponto'  => (bool) $colaborador->controla_ponto,
                'usa_banco_horas' => (bool) $colaborador->usa_banco_horas,
                'admissao'        => optional($colaborador->admissao)->format('Y-m-d'),
                'desligamento'    => optional($colaborador->desligamento)->format('Y-m-d'),
                'escala_atual_id' => $colaborador->escala_atual_id,
                'escala_inicio'   => optional($colaborador->escala_inicio)->format('Y-m-d'),
            ],
            'escalas' => Escala::where('business_id', $businessId)
                ->orderBy('nome')
                ->get(['id', 'nome', 'tipo', 'permite_banco_horas'])
                // `permite_banco_horas` é da escala (ponto_escalas, desde a migration de
                // 2026-04-18): a tela trava a chave "Usa banco de horas" quando a escala
                // escolhida não tem banco de horas. Só exibe — nenhuma regra nova no update.
                ->map(fn ($e) => [
                    'id'                  => $e->id,
                    'nome'                => $e->nome,
                    'tipo'                => $e->tipo,
                    'permite_banco_horas' => (bool) $e->permite_banco_horas,
                ]),
        ]);
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $colaborador = Colaborador::findOrFail($id);

        $businessId = (int) (session('business.id') ?: $request->user()->business_id);

        $validated = $request->validate([
            'matricula'       => 'nullable|string|max:30',
            'pis'             => 'nullable|string|max:14',
            'cpf'             => 'nullable|string|max:14',
            // ADR 0093 (Tier 0): escala só do empregador da sessão. O select da tela já vem
            // escopado, mas um PUT montado com id de escala alheia passava (UC-COLEDT-04).
            'escala_atual_id' => [
                'nullable',
                Rule::exists('ponto_escalas', 'id')->where('business_id', $businessId),
            ],
            // Só a 12x36 usa: é dele que se contam os dias de trabalho e de folga.
            'escala_inicio'   => 'nullable|date',
            'controla_ponto'  => 'boolean',
            'usa_banco_horas' => 'boolean',
            'admissao'        => 'required|date',
            'desligamento'    => 'nullable|date|after:admissao',
        ]);

        $colaborador->update($validated);

        return back()->with('success', 'Configuração de ponto atualizada.');
    }
}
