<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Contracts\Atendimento\EnviaPesquisaSatisfacao;
use App\Services\Sells\RecebidoPeloFinanceiro;
use App\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Função `entrega`: do carro pronto até a saída, e o que pode dar errado depois. */
final class EntregaDaOs
{
    public function __construct(private readonly RecursosDaOficina $recursos, private readonly FichaDaOs $ficha) {}

    /** Porta da entrega: qualidade conferida e conta paga, ou liberada por quem manda. */
    public function conferir(ServiceOrder $os): void
    {
        $biz = (int) $os->business_id;
        if ($this->recursos->ajuste($biz, 'exige_qualidade') && $this->ficha->os($os)->qualidade_em === null) {
            throw new RegraDaOficina('Falta a conferência de qualidade antes de entregar.');
        }
        if (! $this->recursos->ajuste($biz, 'exige_pagamento') || $this->liberada($os) || $this->faturada($os)) {
            return;
        }
        $falta = $this->faltaReceber($os);
        if ($falta > 0) {
            throw new RegraDaOficina('Faltam R$ '.number_format($falta, 2, ',', '.').' a receber desta OS. Receba ou peça ao gerente para liberar a entrega.');
        }
    }

    /** Com a função ligada agora, esta OS pronta ficaria sem poder sair? (AntesDeLigar) */
    public function prenderia(ServiceOrder $os): bool
    {
        return $this->recursos->ajuste((int) $os->business_id, 'exige_pagamento') && ! $this->liberada($os) && ! $this->faturada($os) && $this->faltaReceber($os) > 0;
    }

    public function faltaReceber(ServiceOrder $os): float
    {
        $falta = 0.0;
        $algumaVenda = false;
        foreach (DesfazerCobrancaDaOs::vendasDaOs($os) as $v) {
            $algumaVenda = true;
            $pago = (float) DB::table('transaction_payments')->where('business_id', $os->business_id)->where('transaction_id', $v->id)
                ->selectRaw('COALESCE(SUM(IF(is_return = 0, amount, -amount)), 0) AS v')->value('v');
            // O que a seguradora deve não prende o carro do cliente.
            if ((int) $v->contact_id !== (int) $this->ficha->os($os)->seguradora_id) {
                $falta += max(0.0, (float) $v->final_total - $pago - app(RecebidoPeloFinanceiro::class)->valor((int) $os->business_id, (int) $v->id));
            }
        }

        return round($algumaVenda ? $falta : (float) $os->total_items, 2);
    }

    public function liberar(ServiceOrder $os, string $motivo): void
    {
        $this->ficha->evento((int) $os->business_id, 'entrega_liberada', ['motivo' => $motivo, 'falta' => $this->faltaReceber($os)], (int) $os->id);
    }

    private function liberada(ServiceOrder $os): bool
    {
        return $this->ficha->eventos((int) $os->business_id, ['service_order_id' => (int) $os->id, 'tipo' => 'entrega_liberada'])->isNotEmpty();
    }

    private function faturada(ServiceOrder $os): bool
    {
        $cliente = $os->clienteDaCobranca();
        if ($cliente !== null && (int) DB::table('contacts')->where('business_id', $os->business_id)->where('id', $cliente)->value('pay_term_number') > 0) {
            return true; // cliente com prazo no cadastro leva o carro e paga depois
        }

        return $this->recursos->ligado((int) $os->business_id, 'frota')
            && (app(FrotaDaOficina::class)->contrato((int) $os->business_id, $os->clienteDaCobranca())?->prazo_dias ?? 0) > 0;
    }

    public function qualidade(ServiceOrder $os, bool $aprovada, ?string $obs): void
    {
        $this->ficha->evento((int) $os->business_id, 'qualidade', ['aprovada' => $aprovada, 'obs' => $obs], (int) $os->id);
        $this->ficha->salvarOs($os, $aprovada ? ['qualidade_por' => auth()->id(), 'qualidade_em' => now()] : ['qualidade_por' => null, 'qualidade_em' => null]);
    }

    /** Teste de rua: quem dirigiu, km de saída e de volta. */
    public function testeDeRua(ServiceOrder $os, int $kmSaida, int $kmVolta, ?string $obs): void
    {
        if ($kmVolta < $kmSaida) {
            throw new RegraDaOficina('O km da volta não pode ser menor que o da saída.');
        }
        $this->ficha->evento((int) $os->business_id, 'teste_de_rua', ['km_saida' => $kmSaida, 'km_volta' => $kmVolta, 'rodou' => $kmVolta - $kmSaida, 'obs' => $obs], (int) $os->id);
    }

    /** Reclamação de dano ou objeto sumido, com as fotos da OS lado a lado e o que foi anotado na entrada. */
    public function ocorrencia(ServiceOrder $os, string $tipo, string $descricao, array $fotosEntrada, array $fotosSaida): int
    {
        $daOs = $os->arquivos()->pluck('arquivos.id')->map(fn ($id) => (int) $id)->all();
        if (array_diff(array_merge($fotosEntrada, $fotosSaida), $daOs) !== []) {
            throw new RegraDaOficina('Há foto que não é desta OS.');
        }

        return $this->ficha->evento((int) $os->business_id, 'ocorrencia', ['tipo' => $tipo, 'descricao' => $descricao, 'fotos_entrada' => $fotosEntrada,
            'fotos_saida' => $fotosSaida, 'avarias_na_entrada' => $os->entry_damages ?? [], 'objetos_na_entrada' => $this->ficha->os($os)->objetos_deixados], (int) $os->id);
    }

    /** Descarte de óleo e resíduos, com quem coletou e o comprovante (não depende de OS). */
    public function residuo(int $businessId, array $dados): int
    {
        return $this->ficha->evento($businessId, 'residuo', $dados);
    }

    /** Carros prontos que ninguém retirou. @return Collection<int,object> */
    public function parados(int $businessId): Collection
    {
        $dias = (int) $this->recursos->ajuste($businessId, 'dias_parado');

        return DB::table('service_orders as o')->leftJoin('vehicles as v', 'v.id', '=', 'o.vehicle_id')->leftJoin('contacts as c', 'c.id', '=', 'o.contact_id')
            ->where('o.business_id', $businessId)->whereNull('o.deleted_at')->where('o.status', 'concluida')->whereNull('o.delivered_at')
            ->where('o.completed_at', '<=', now()->subDays($dias))->orderBy('o.completed_at')
            ->get(['o.id as os', 'o.completed_at', 'v.plate as placa', 'c.name as cliente', 'c.mobile'])
            ->map(function (object $l) {
                $l->dias = (int) \Carbon\Carbon::parse($l->completed_at)->startOfDay()->diffInDays(now()->startOfDay());

                return $l;
            });
    }

    /** Avisa o cliente que o carro está pronto. Só no clique de quem atende, uma vez por conclusão. */
    public function avisarPronto(ServiceOrder $os): string
    {
        if ($os->status !== 'concluida') {
            throw new RegraDaOficina('O carro ainda não está pronto.');
        }
        $ficha = $this->ficha->os($os);
        if ($ficha->pronto_avisado_em !== null && $ficha->pronto_avisado_em >= (string) $os->completed_at) {
            throw new RegraDaOficina('O cliente já foi avisado em '.\Carbon\Carbon::parse($ficha->pronto_avisado_em)->format('d/m H:i').'.');
        }
        if (! app()->bound(AvisaClienteWhatsapp::class) || $os->clienteDaCobranca() === null) {
            throw new RegraDaOficina('Não há WhatsApp ligado ou cliente nesta OS. Avise por outro meio.');
        }
        $placa = (string) $os->vehicle?->getAttribute('plate');
        $r = app(AvisaClienteWhatsapp::class)->avisar((int) $os->business_id, (int) $os->clienteDaCobranca(), "Seu veículo {$placa} está pronto para retirada.");
        if (! $r['enviado']) {
            throw new RegraDaOficina('O aviso não saiu ('.($r['motivo'] ?? 'sem motivo informado').'). Avise por outro meio.');
        }
        $this->ficha->salvarOs($os, ['pronto_avisado_em' => now()]);

        return 'Aviso na fila de envio para o cliente.';
    }

    /**
     * Pesquisa de satisfação dois dias depois da entrega, uma por OS, na mesma tabela da pesquisa das vendas.
     *
     * @return array{enviadas:int,nao_enviadas:int}
     */
    public function pesquisar(int $businessId): array
    {
        $r = ['enviadas' => 0, 'nao_enviadas' => 0];
        if (! $this->recursos->ligado($businessId, 'entrega') || ! $this->recursos->ajuste($businessId, 'pesquisa') || ! app()->bound(EnviaPesquisaSatisfacao::class)) {
            return $r;
        }
        $vendas = DB::table('service_orders as o')->join('transactions as t', 't.id', '=', 'o.transaction_id')
            ->where('o.business_id', $businessId)->where('t.business_id', $businessId)->whereNull('o.deleted_at')->where('o.status', 'entregue')->where('t.status', 'final')
            ->whereBetween('o.delivered_at', [now()->subDays(9), now()->subDays(2)])
            ->whereNotExists(fn ($q) => $q->from('transaction_satisfaction_surveys as s')->whereColumn('s.transaction_id', 't.id')->where('s.business_id', $businessId))
            ->get(['t.id', 't.contact_id', 't.created_by', 'o.delivered_at']);
        foreach ($vendas as $v) {
            if (DB::table('transaction_satisfaction_surveys')->insertOrIgnore(['business_id' => $businessId, 'transaction_id' => $v->id, 'contact_id' => $v->contact_id,
                'entregue_em' => $v->delivered_at, 'status' => 'nao_enviado', 'motivo' => 'pendente', 'created_at' => now(), 'updated_at' => now()]) === 0) {
                continue;
            }
            $envio = app(EnviaPesquisaSatisfacao::class)->enviar($businessId, (int) $v->contact_id, (int) $v->id, (int) $v->created_by);
            DB::table('transaction_satisfaction_surveys')->where('business_id', $businessId)->where('transaction_id', $v->id)->update([
                'status' => $envio['enviado'] ? 'enviado' : 'nao_enviado', 'canal' => 'whatsapp', 'motivo' => $envio['motivo'], 'csat_response_id' => $envio['referencia'], 'updated_at' => now()]);
            $r[$envio['enviado'] ? 'enviadas' : 'nao_enviadas']++;
        }

        return $r;
    }
}
