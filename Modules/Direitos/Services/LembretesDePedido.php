<?php

namespace Modules\Direitos\Services;

use Illuminate\Support\Carbon;
use Modules\Direitos\Entities\Evento;
use Modules\Direitos\Entities\Pedido;

/**
 * Lembretes agendados dos pedidos (US-DIREITOS-008): N dias antes da perícia e N dias antes do fim do prazo de
 * recurso (config `direitos.lembretes`). Rodado pelo comando `direitos:lembretes`, uma empresa por vez.
 *
 * Mesmo canal, mesmo opt-in e mesmo registro do aviso da mudança de situação
 * ({@see AcompanhamentoDePedido::avisarLembrete()}): o paciente que não pediu aviso não recebe lembrete.
 * Idempotente: o evento de aviso guarda a chave do lembrete (`pericia:<data>` ou `recurso:<data>`), e a mesma
 * chave não sai duas vezes. A data entra na chave para que a perícia remarcada ganhe lembrete novo.
 *
 * Roda sem usuário logado (cron), por isso cada consulta escolhe a empresa explicitamente.
 */
class LembretesDePedido
{
    public function __construct(private readonly AcompanhamentoDePedido $acompanhamento) {}

    /**
     * Lembretes devidos hoje na empresa, ainda não registrados.
     *
     * @return list<array{pedido: Pedido, chave: string, texto: string}>
     */
    public function devidos(int $businessId, Carbon $hoje): array
    {
        $diasPericia = (int) config('direitos.lembretes.pericia_dias_antes', 2);
        $diasRecurso = (int) config('direitos.lembretes.recurso_dias_antes', 5);
        $dataPericia = $hoje->copy()->startOfDay()->addDays($diasPericia);
        $dataRecurso = $hoje->copy()->startOfDay()->addDays($diasRecurso);

        // SUPERADMIN: o cron roda sem sessão; a empresa é a do laço do comando, nunca outra.
        $pedidos = Pedido::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('avisar_whatsapp', true)
            ->where(function ($q) use ($dataPericia, $dataRecurso) {
                $q->where(fn ($p) => $p->where('situacao', 'pericia_marcada')->whereDate('pericia_em', $dataPericia->toDateString()))
                    ->orWhere(fn ($p) => $p->where('situacao', 'decidido')->where('resultado', 'indeferido')->whereDate('prazo_recurso_ate', $dataRecurso->toDateString()));
            })
            ->orderBy('id')
            ->get();

        $devidos = [];
        foreach ($pedidos as $pedido) {
            $chave = $pedido->situacao === 'pericia_marcada'
                ? 'pericia:'.$pedido->pericia_em->toDateString()
                : 'recurso:'.$pedido->prazo_recurso_ate->toDateString();
            if ($this->jaLembrado($pedido, $chave)) {
                continue;
            }
            $devidos[] = ['pedido' => $pedido, 'chave' => $chave, 'texto' => $this->texto($pedido, $diasPericia, $diasRecurso)];
        }

        return $devidos;
    }

    /** @return array{enviado: bool, motivo: ?string}|null */
    public function enviar(array $lembrete): ?array
    {
        return $this->acompanhamento->avisarLembrete($lembrete['pedido'], $lembrete['chave'], $lembrete['texto']);
    }

    public function texto(Pedido $pedido, int $diasPericia, int $diasRecurso): string
    {
        $tipo = Pedido::rotuloDoTipo($pedido->tipo);
        $aviso = 'Aviso informativo, não substitui orientação jurídica.';

        if ($pedido->situacao === 'pericia_marcada') {
            $local = $pedido->pericia_local ? ' em '.$pedido->pericia_local : '';

            return "Lembrete: faltam {$diasPericia} dias para a perícia do seu pedido de {$tipo}, marcada para "
                .$pedido->pericia_em->format('d/m/Y \à\s H:i')."{$local}. "
                .'Leve documento com foto, laudos e exames originais, receitas recentes e o seu roteiro da perícia. Chegue 30 minutos antes. '.$aviso;
        }

        return "Lembrete: faltam {$diasRecurso} dias para acabar o prazo de recurso do seu pedido de {$tipo}. "
            .'Pela nossa conta vai até '.$pedido->prazo_recurso_ate->format('d/m/Y').', mas confira a data na carta de decisão. '
            .'Procure um advogado ou a Defensoria Pública. '.$aviso;
    }

    private function jaLembrado(Pedido $pedido, string $chave): bool
    {
        // SUPERADMIN: mesma empresa do pedido, lida sem sessão.
        return Evento::withoutGlobalScopes()
            ->where('business_id', $pedido->business_id)
            ->where('pedido_id', $pedido->id)
            ->where('tipo', 'aviso')
            ->get(['detalhe'])
            ->contains(fn (Evento $e) => ($e->detalhe['lembrete'] ?? null) === $chave);
    }
}
