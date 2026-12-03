<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Lacunas;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\PainelDoCaso;
use Modules\Juridico\Services\RegistroDeAcesso;

/**
 * Lacunas e próximas ações do caso (US-JURIDICO-018 · ADR 0468), calculadas para o BENEFÍCIO PRETENDIDO do caso.
 *
 *  - lacuna = quesito do benefício sem prova FORTE (situação `lacuna` ou `parcial` da matriz). Rascunho de IA não fecha
 *    lacuna: a matriz só lê jr_prova_quesito;
 *  - cada lacuna traz os destinatários sugeridos e o texto do modelo, que o advogado revisa;
 *  - pedido registrado fica no histórico (jr_pedidos_lacuna, só inclusão) — o sistema NÃO envia mensagem;
 *  - ação feita some da lista: quando a prova nova é ligada como forte, o quesito sai das lacunas (o pedido fica no
 *    histórico, marcado como atendido);
 *  - projeção: completude se as lacunas que já têm pedido forem fechadas — conta do que existe, não promessa.
 */
class LacunasDoCaso
{
    public function __construct(
        private readonly PainelDoCaso $painel,
        private readonly ModelosDeSolicitacao $modelos,
        private readonly RegistroDeAcesso $registro,
    ) {}

    /**
     * @return array{quesitos: int, fortes: int, completude: int|null, completude_com_pedidos: int|null,
     *               lacunas: list<array<string, mixed>>, pedidos: list<array<string, mixed>>,
     *               destinatarios: list<array{valor: string, rotulo: string}>}
     */
    public function calcular(Caso $caso, string $cliente): array
    {
        $matriz = collect($this->painel->matriz($caso));
        $pedidos = PedidoDaLacuna::query()->where('caso_id', $caso->id)->orderByDesc('id')->get();
        $porQuesito = $pedidos->groupBy('quesito_id');
        $situacaoPorQuesito = $matriz->pluck('situacao', 'id');
        $total = $matriz->count();
        $fortes = $matriz->where('situacao', 'forte')->count();
        $abertas = $matriz->where('situacao', '!=', 'forte')->values();
        $comPedido = $abertas->filter(fn (array $q) => $porQuesito->has($q['id']))->count();

        return [
            'quesitos' => $total,
            'fortes' => $fortes,
            'completude' => $total === 0 ? null : (int) floor(100 * $fortes / $total),
            'completude_com_pedidos' => $total === 0 ? null : (int) floor(100 * ($fortes + $comPedido) / $total),
            'lacunas' => $abertas->map(fn (array $q) => [
                'quesito_id' => $q['id'],
                'codigo' => $q['codigo'],
                'texto' => $q['texto'],
                'situacao' => $q['situacao'],
                'provas_parciais' => array_column($q['provas'], 'titulo'),
                'acoes' => collect($this->modelos->sugeridos($q['codigo']))->map(fn (string $d) => [
                    'destinatario' => $d,
                    'rotulo' => ModelosDeSolicitacao::DESTINATARIOS[$d],
                    'texto' => $this->modelos->texto($d, $cliente, $q['codigo'], $q['texto']),
                ])->values()->all(),
                'pedidos' => ($porQuesito->get($q['id']) ?? collect())->count(),
            ])->all(),
            'pedidos' => $pedidos->map(fn (PedidoDaLacuna $p) => [
                'id' => (int) $p->id,
                'quesito_id' => $p->quesito_id,
                'codigo' => (string) ($matriz->firstWhere('id', $p->quesito_id)['codigo'] ?? ''),
                'destinatario' => ModelosDeSolicitacao::DESTINATARIOS[$p->destinatario] ?? $p->destinatario,
                'registrado_em' => $p->created_at?->toDateTimeString(),
                // Atendido = o quesito já tem prova forte (a ação some das lacunas).
                'atendido' => ($situacaoPorQuesito[$p->quesito_id] ?? null) === 'forte',
            ])->values()->all(),
            'destinatarios' => collect(ModelosDeSolicitacao::DESTINATARIOS)->map(fn ($r, $k) => ['valor' => $k, 'rotulo' => $r])->values()->all(),
        ];
    }

    /** Registra o pedido revisado pelo advogado. Só para quesito do benefício que ainda é lacuna. */
    public function registrarPedido(Caso $caso, Authenticatable $user, int $quesitoId, string $destinatario, string $texto): PedidoDaLacuna
    {
        $situacao = collect($this->painel->matriz($caso))->firstWhere('id', $quesitoId)['situacao'] ?? null;
        if ($situacao === null) {
            throw ValidationException::withMessages(['quesito_id' => 'Quesito fora do benefício pretendido do caso.']);
        }
        if ($situacao === 'forte') {
            throw ValidationException::withMessages(['quesito_id' => 'Este quesito já tem prova forte.']);
        }

        $pedido = PedidoDaLacuna::query()->create([
            'business_id' => $caso->business_id,
            'caso_id' => $caso->id,
            'quesito_id' => $quesitoId,
            'destinatario' => $destinatario,
            'texto' => $texto,
            'registrado_por' => (int) $user->getAuthIdentifier(),
        ]);
        $this->registro->doCaso($caso, $user, 'lacuna_pedido_registrado', ['pedido_id' => $pedido->id, 'quesito_id' => $quesitoId, 'destinatario' => $destinatario]);

        return $pedido;
    }
}
