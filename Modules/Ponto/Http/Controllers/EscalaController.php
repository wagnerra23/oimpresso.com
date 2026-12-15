<?php

namespace Modules\Ponto\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ponto\Entities\Escala;
use Modules\Ponto\Entities\EscalaTurno;
use Modules\Ponto\Http\Requests\StoreEscalaRequest;

class EscalaController extends Controller
{
    public function index(Request $request): Response
    {
        $businessId = session('business.id') ?? $request->user()->business_id;
        $paginated = Escala::where('business_id', $businessId)
            ->withCount(['turnos', 'colaboradores'])
            // Sub-linha do Nome (forma do protótipo): horário do 1º turno. `turnos` herda o
            // isolamento pela escala (BelongsToBusinessViaParent) — nada de withoutGlobalScope.
            ->with(['turnos' => fn ($q) => $q->orderBy('dia_semana')->orderBy('id')])
            ->paginate(20)
            ->withQueryString();

        $paginated->getCollection()->transform(fn ($e) => [
            'id'                    => $e->id,
            'nome'                  => $e->nome,
            'codigo'                => $e->codigo,
            'tipo'                  => $e->tipo,
            'carga_diaria_minutos'  => (int) $e->carga_diaria_minutos,
            'carga_semanal_minutos' => (int) $e->carga_semanal_minutos,
            'permite_banco_horas'   => (bool) $e->permite_banco_horas,
            'turnos_count'          => (int) $e->turnos_count,
            'primeiro_turno'        => ($t = $e->turnos->first())
                ? substr((string) $t->hora_entrada, 0, 5) . '–' . substr((string) $t->hora_saida, 0, 5)
                : null,
            // D-ESC-DESTROY ([W] 2026-09-14): a UI mostra "Remover", mas INDISPONIVEL com
            // vinculo — e a tela so sabe disso se o contador vier junto.
            'colaboradores_count'   => (int) $e->colaboradores_count,
        ]);

        return Inertia::render('Ponto/Escalas/Index', ['escalas' => $paginated]);
    }

    public function create(): Response
    {
        return Inertia::render('Ponto/Escalas/Form', ['escala' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nome' => 'required|string|max:120',
            'codigo' => 'nullable|string|max:30',
            'tipo' => 'required|in:FIXA,FLEXIVEL,ESCALA_12X36,ESCALA_6X1,ESCALA_5X2',
            'carga_diaria_minutos' => 'required|integer|min:60|max:600',
            'carga_semanal_minutos' => 'required|integer|min:0|max:3600',
            'permite_banco_horas' => 'boolean',
        ]);

        $validated['business_id'] = session('business.id') ?? $request->user()->business_id;
        $escala = Escala::create($validated);

        return redirect()
            ->route('ponto.escalas.edit', $escala->id)
            ->with('success', 'Escala criada. Configure os turnos por dia da semana.');
    }

    public function edit(int $id): Response
    {
        $escala = Escala::with(['turnos' => fn ($q) => $q->orderBy('dia_semana')->orderBy('id')])->findOrFail($id);
        return Inertia::render('Ponto/Escalas/Form', [
            'escala' => [
                'id'                    => $escala->id,
                'nome'                  => $escala->nome,
                'codigo'                => $escala->codigo,
                'tipo'                  => $escala->tipo,
                'carga_diaria_minutos'  => (int) $escala->carga_diaria_minutos,
                'carga_semanal_minutos' => (int) $escala->carga_semanal_minutos,
                'permite_banco_horas'   => (bool) $escala->permite_banco_horas,
                // US-PONTO-012 (SDD §9 D-1/D-8, 3ª instância): as chaves do payload
                // seguem as mesmas (o `Form.tsx` as consome), mas a LEITURA passa a ser
                // das colunas que existem. `entrada`/`saida`/`almoco_inicio`/`almoco_fim`
                // não são coluna nem accessor — a migration e o `$fillable` de
                // EscalaTurno têm `hora_*`. Os 4 resolviam null e o `.tsx` renderiza
                // `{t.entrada ?? '—'}`: a edição de escala mostrava TODOS os horários
                // vazios, de toda escala, sempre.
                'turnos'                => $escala->turnos->map(fn ($t) => [
                    'id'                 => $t->id,
                    'dia_semana'         => $t->dia_semana,
                    'entrada'            => self::hhmm($t->hora_entrada),
                    'saida'              => self::hhmm($t->hora_saida),
                    'almoco_inicio'      => self::hhmm($t->hora_almoco_inicio),
                    'almoco_fim'         => self::hhmm($t->hora_almoco_fim),
                ])->toArray(),
            ],
        ]);
    }

    /**
     * US-PONTO-013 — recebia `Illuminate\Http\Request` e chamava `$request->validated()`,
     * método que só existe em `FormRequest` (medido: 0 ocorrências em
     * `Illuminate/Http/Request.php`; ele mora em `Foundation/Http/FormRequest.php:365`;
     * 0 macros no projeto). A chamada lançava `BadMethodCallException` — salvar a edição
     * de uma escala simplesmente quebrava. O `store()` funciona, então a tela parecia boa:
     * só a edição, que é o caminho menos exercitado, estava morta.
     *
     * O `StoreEscalaRequest` já existia desde a Wave 18 e nunca foi ligado — o que
     * explica o `validated()` órfão: escreveram o controller esperando o FormRequest e
     * deixaram o type-hint em `Request`. Aqui ele é só conectado.
     *
     * ⚠️ Inconsistência DECLARADA, não corrigida: o `store()` acima segue com validação
     * inline mais frouxa (`carga_semanal_minutos` aceita 0; aqui o mínimo é 600, por
     * CLT Art. 7º XIII). Unificar os dois é mudar um caminho que FUNCIONA e que nenhum
     * teste cobre — fica como follow-up, não como carona deste fix.
     */
    public function update(StoreEscalaRequest $request, int $id): RedirectResponse
    {
        $escala = Escala::findOrFail($id);
        $escala->update($request->validated());
        return back()->with('success', 'Escala atualizada.');
    }

    /**
     * D-ESC-TURNOS ([W] 2026-09-14 "turnos editáveis"; escopo liberado pelo [W] em 2026-12-15).
     *
     * Troca o conjunto de turnos da escala de uma vez: o que vem no pedido é o que fica.
     * Um turno por dia da semana (a tabela não tem outra chave de dia). Almoço é opcional,
     * mas vem em par; num turno diurno ele cabe dentro do expediente. Turno que vira a noite
     * (saída antes da entrada, ex.: 12x36 das 19h às 07h) é aceito.
     *
     * Tier 0: a escala é buscada pelo escopo do business (HasBusinessScope) — escala de outra
     * empresa dá 404 antes de qualquer gravação. O turno herda o isolamento pela escala.
     */
    public function turnos(Request $request, int $id): RedirectResponse
    {
        $escala = Escala::findOrFail($id);

        $dados = $request->validate([
            'turnos'                 => 'present|array|max:7',
            'turnos.*.dia_semana'    => 'required|integer|between:0,6|distinct',
            'turnos.*.entrada'       => 'required|date_format:H:i',
            'turnos.*.saida'         => 'required|date_format:H:i|different:turnos.*.entrada',
            'turnos.*.almoco_inicio' => 'nullable|required_with:turnos.*.almoco_fim|date_format:H:i',
            'turnos.*.almoco_fim'    => 'nullable|required_with:turnos.*.almoco_inicio|date_format:H:i',
        ], [
            'turnos.*.dia_semana.distinct' => 'Cada dia da semana pode ter um turno só.',
            'turnos.*.saida.different'     => 'A saída precisa ser diferente da entrada.',
            'turnos.*.almoco_inicio.required_with' => 'Informe o início do almoço junto com o fim.',
            'turnos.*.almoco_fim.required_with'    => 'Informe o fim do almoço junto com o início.',
        ]);

        $erros = [];
        foreach ($dados['turnos'] as $i => $t) {
            $ini = $t['almoco_inicio'] ?? null;
            $fim = $t['almoco_fim'] ?? null;
            if ($ini === null || $fim === null) {
                continue;
            }
            if ($fim <= $ini) {
                $erros["turnos.{$i}.almoco_fim"] = 'O fim do almoço precisa ser depois do início.';
            } elseif ($t['saida'] > $t['entrada'] && ($ini <= $t['entrada'] || $fim >= $t['saida'])) {
                $erros["turnos.{$i}.almoco_inicio"] = 'O almoço precisa ficar dentro do expediente.';
            }
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        DB::transaction(function () use ($escala, $dados) {
            EscalaTurno::where('escala_id', $escala->id)->delete();
            foreach ($dados['turnos'] as $t) {
                EscalaTurno::create([
                    'escala_id'          => $escala->id,
                    'dia_semana'         => (int) $t['dia_semana'],
                    'hora_entrada'       => $t['entrada'],
                    'hora_almoco_inicio' => $t['almoco_inicio'] ?? null,
                    'hora_almoco_fim'    => $t['almoco_fim'] ?? null,
                    'hora_saida'         => $t['saida'],
                ]);
            }
        });

        Log::info('ponto.escala.turnos', [
            'business_id' => $escala->business_id,
            'escala_id'   => $escala->id,
            'user_id'     => $request->user()?->id,
            'turnos'      => count($dados['turnos']),
        ]);

        return back()->with('success', 'Turnos da escala salvos.');
    }

    private static function hhmm(?string $hora): ?string
    {
        return $hora === null ? null : substr($hora, 0, 5);
    }

    /**
     * D-ESC-DESTROY ([W] 2026-09-14): remover e permitido SO sem vinculo.
     *
     * Antes disto o metodo apagava sem condicao nenhuma. Apagar escala em uso deixa
     * `colaboradores.escala_atual_id` apontando pra linha morta, e escala e o que define a jornada
     * ESPERADA na apuracao — sem ela o calculo de HE/intrajornada perde a referencia. Nao e
     * cosmetico nem UX: e integridade de dado com efeito em folha (CLT Art. 58/59).
     *
     * A trava vive AQUI, no servidor, e nao so no botao: o botao desabilitado da tela e
     * conveniencia: a rota e POST/DELETE direto e nao tem como confiar no cliente.
     */
    public function destroy(int $id): RedirectResponse
    {
        $escala = Escala::findOrFail($id);
        $vinculados = $escala->vinculosAtivos();

        if (! $escala->podeSerRemovida()) {
            return redirect()->route('ponto.escalas.index')->with(
                'error',
                $vinculados === 1
                    ? 'Escala nao removida: 1 colaborador ainda esta vinculado a ela. Troque a escala dele antes.'
                    : "Escala nao removida: {$vinculados} colaboradores ainda estao vinculados a ela. Troque a escala deles antes."
            );
        }

        $escala->delete();
        return redirect()->route('ponto.escalas.index')->with('success', 'Escala removida.');
    }
}
