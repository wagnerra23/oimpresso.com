<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\Whatsapp\Entities\WhatsappConversation;

/**
 * Função `acompanhamento`: link assinado para o cliente ver o andamento da OS, e para o gestor ver a frota.
 * O link não mostra custo, telefone nem documento. Vale enquanto a assinatura conferir e não vencer.
 */
final class AcompanhamentoDaOs
{
    private const DIAS = 60;

    public function __construct(private readonly RecursosDaOficina $recursos, private readonly FichaDaOs $ficha) {}

    public function link(ServiceOrder $os): string
    {
        return url('/acompanhar-os/'.$this->assinar(['t' => 'os', 'b' => (int) $os->business_id, 'i' => (int) $os->id]));
    }

    public function linkDaFrota(int $businessId, int $contactId): string
    {
        if (app(FrotaDaOficina::class)->contrato($businessId, $contactId) === null) {
            throw new RegraDaOficina('Este cliente não tem contrato de frota ativo.');
        }

        return url('/frota/'.$this->assinar(['t' => 'frota', 'b' => $businessId, 'i' => $contactId]));
    }

<<<<<<< HEAD
=======
    /** Endereço para o sistema da frota ou do rastreador mandar km e horas. Vale um ano. */
    public function linkDeLeituras(int $businessId, int $contactId): string
    {
        $this->linkDaFrota($businessId, $contactId); // mesma exigência: contrato ativo

        return url('/frota-leituras/'.$this->assinar(['t' => 'leituras', 'b' => $businessId, 'i' => $contactId], 365));
    }

    /** @return ?array{b:int,i:int} */
    public function frotaDasLeituras(string $token): ?array
    {
        $dados = $this->abrir($token, 'leituras', 'frota');

        return $dados === null ? null : ['b' => (int) $dados['b'], 'i' => (int) $dados['i']];
    }

>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
    /** Link que a oficina divulga para o cliente pedir horário (função `automacao`). Vale um ano. */
    public function linkDeHorario(int $businessId): string
    {
        return url('/pedir-horario/'.$this->assinar(['t' => 'horario', 'b' => $businessId, 'i' => 0], 365));
    }

    /** @return ?array{b:int,oficina:string} */
    public function oficinaDoHorario(string $token): ?array
    {
        $dados = $this->abrir($token, 'horario', 'automacao');

        return $dados === null ? null : ['b' => (int) $dados['b'], 'oficina' => (string) DB::table('business')->where('id', $dados['b'])->value('name')];
    }

    /** @return ?array<string,mixed> null = link inválido, vencido ou função desligada */
    public function da(string $token): ?array
    {
        $dados = $this->abrir($token, 'os', 'acompanhamento');
        $os = $dados === null ? null : ServiceOrder::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do link assinado
            ->where('business_id', $dados['b'])->whereNull('deleted_at')->find($dados['i']);
        if ($os === null) {
            return null;
        }
        $etapas = DB::table('sale_process_stages as s')->join('sale_process_stages as a', 'a.process_id', '=', 's.process_id')->where('a.id', $os->current_stage_id)
            ->where(fn ($q) => $q->where('s.is_terminal', false)->orWhere('s.key', 'entregue')->orWhereColumn('s.id', 'a.id'))->orderBy('s.sort_order')->get(['s.id', 's.name']);

        return ['numero' => 'OS-'.str_pad((string) $os->id, 5, '0', STR_PAD_LEFT), 'placa' => DB::table('vehicles')->where('business_id', $os->business_id)->where('id', $os->vehicle_id)->value('plate'),
            'oficina' => DB::table('business')->where('id', $os->business_id)->value('name'),
            'etapa' => $etapas->firstWhere('id', $os->current_stage_id)?->name ?? ServiceOrder::ROTULOS_DE_STATUS[$os->status] ?? $os->status,
            'etapas' => $etapas->map(fn ($e) => ['nome' => $e->name, 'atual' => (int) $e->id === (int) $os->current_stage_id])->all(),
            'previsao' => $os->expected_completion?->format('d/m/Y H:i'), 'pronto' => $os->status === 'concluida'];
    }

    /** @return ?array<string,mixed> carros, OS e valores do cliente do link, e só dele */
    public function frota(string $token): ?array
    {
        $dados = $this->abrir($token, 'frota', 'frota');
        if ($dados === null || app(FrotaDaOficina::class)->contrato($dados['b'], $dados['i']) === null) {
            return null;
        }
        $contestadas = array_flip(app(FrotaDaOficina::class)->contestadas($dados['b']));
        $vencidos = collect(app(PlanosDeManutencao::class)->vencidos($dados['b']))->groupBy('vehicle_id');

        return [
            'cliente' => DB::table('contacts')->where('business_id', $dados['b'])->where('id', $dados['i'])->value('name'),
            'carros' => DB::table('vehicles')->where('business_id', $dados['b'])->where('contact_id', $dados['i'])->whereNull('deleted_at')->orderBy('plate')->get(['id', 'plate'])
                ->map(fn ($v) => ['id' => (int) $v->id, 'placa' => $v->plate, 'vencidos' => ($vencidos[$v->id] ?? collect())->pluck('descricao')->all()])->all(),
            'ordens' => DB::table('service_orders as o')->leftJoin('vehicles as v', 'v.id', '=', 'o.vehicle_id')->leftJoin('transactions as t', 't.id', '=', 'o.transaction_id')
                ->where('o.business_id', $dados['b'])->where('o.contact_id', $dados['i'])->whereNull('o.deleted_at')->orderByDesc('o.id')->limit(200)
                ->get(['o.id', 'o.status', 'o.completed_at', 'v.plate', 't.final_total', 't.invoice_no'])
                ->map(fn ($o) => ['os' => (int) $o->id, 'placa' => $o->plate, 'situacao' => ServiceOrder::ROTULOS_DE_STATUS[$o->status] ?? $o->status, 'concluida' => $o->completed_at,
                    'valor' => $o->final_total === null ? null : (float) $o->final_total, 'documento' => $o->invoice_no, 'contestada' => isset($contestadas[$o->id])])->all(),
        ];
    }

    /** O gestor contesta uma OS ou o motorista conta um defeito pelo link da frota. */
    public function agirPelaFrota(string $token, string $acao, int $id, string $texto, string $quem): bool
    {
        $dados = $this->abrir($token, 'frota', 'frota');
        if ($dados === null) {
            return false;
        }
        if ($acao === 'relatar') {
            if (DB::table('vehicles')->where('business_id', $dados['b'])->where('contact_id', $dados['i'])->where('id', $id)->doesntExist()) {
                return false;
            }
            app(FrotaDaOficina::class)->relatar($dados['b'], $id, $texto, $quem);

            return true;
        }
        $os = ServiceOrder::withoutGlobalScopes()->where('business_id', $dados['b'])->where('contact_id', $dados['i'])->whereNull('deleted_at')->find($id); // SUPERADMIN: rota pública assinada
        if ($os === null) {
            return false;
        }
        app(FrotaDaOficina::class)->contestar($os, $texto, $quem);

        return true;
    }

    /** Prende uma conversa do WhatsApp à OS, para achar depois o que foi combinado. */
    public function prenderConversa(ServiceOrder $os, int $conversaId): void
    {
        if (WhatsappConversation::query()->where('business_id', $os->business_id)->whereKey($conversaId)->doesntExist()) {
            throw new RegraDaOficina('Conversa não encontrada.');
        }
        if (! in_array($conversaId, $this->conversas($os), true)) {
            $this->ficha->evento((int) $os->business_id, 'conversa', ['conversa' => $conversaId], (int) $os->id);
        }
    }

    /** @return list<int> */
    public function conversas(ServiceOrder $os): array
    {
        return $this->ficha->eventos((int) $os->business_id, ['service_order_id' => (int) $os->id, 'tipo' => 'conversa'])->map(fn ($e) => (int) $e->dados['conversa'])->values()->all();
    }

    private function assinar(array $dados, int $dias = self::DIAS): string
    {
        $corpo = rtrim(strtr(base64_encode((string) json_encode($dados + ['e' => now()->addDays($dias)->timestamp])), '+/', '-_'), '=');

        return $corpo.'.'.hash_hmac('sha256', 'oficina-acompanhar|'.$corpo, (string) config('app.key'));
    }

    private function abrir(string $token, string $tipo, string $recurso): ?array
    {
        [$corpo, $assinatura] = array_pad(explode('.', $token, 2), 2, '');
        if (! hash_equals(hash_hmac('sha256', 'oficina-acompanhar|'.$corpo, (string) config('app.key')), $assinatura)) {
            return null;
        }
        $dados = json_decode((string) base64_decode(strtr($corpo, '-_', '+/')), true);

        return is_array($dados) && ($dados['t'] ?? null) === $tipo && ($dados['e'] ?? 0) > now()->timestamp && $this->recursos->ligado((int) $dados['b'], $recurso) ? $dados : null;
    }
}
