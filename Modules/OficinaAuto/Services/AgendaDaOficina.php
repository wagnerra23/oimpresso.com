<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Contact;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Modules\OficinaAuto\Entities\Agendamento;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\Vehicle;

/**
 * Agenda da oficina na web: entradas marcadas, da mesma tabela que o app das lojas usa.
 *
 * As regras são as do app (memory/requisitos/AppMobile/api/oficina-agenda.md): dois no mesmo horário
 * valem, dia passado não, e só o que está `agendado` muda. Tier 0 (ADR 0093): business_id explícito.
 */
class AgendaDaOficina
{
    /** Quem não veio continua à vista por este tanto de dias. */
    private const DIAS_ATRAS = 30;

    private const LIMITE = 500;

    /**
     * @param array<int,string>|null $equipe nomes por usuário; null = função `equipe` desligada
     * @return list<array<string, mixed>> entradas em aberto, da mais antiga para a mais nova
     */
    public function listar(int $businessId, ?array $equipe = null): array
    {
        return array_values($this->daEmpresa($businessId)
            ->where('status', Agendamento::AGENDADO)
            ->where('inicio', '>=', now()->startOfDay()->subDays(self::DIAS_ATRAS))
            ->with([
                'vehicle' => fn ($q) => $q->withTrashed(),
                'contact' => fn ($q) => $q->where('contacts.business_id', $businessId)->select('contacts.id', 'contacts.name'),
            ])
            ->orderBy('inicio')->orderBy('id')
            ->limit(self::LIMITE)
            ->get()
            ->map(fn (Agendamento $a) => [
                'id'         => (int) $a->id,
                'dia'        => $a->inicio->format('Y-m-d'),
                'hora'       => $a->inicio->format('H:i'),
                'vehicle_id' => (int) $a->vehicle_id,
                'placa'      => $a->vehicle?->getAttribute('plate'),
                'veiculo'    => SituacaoNoPatio::nomeDoVeiculo($a->vehicle),
                'motivo'     => $a->observacao,
                'cliente'    => $a->contact?->getAttribute('name'),
                'confirmado' => $a->confirmado_em !== null,
            ] + ($equipe === null ? [] : [
                'box'          => $a->getAttribute('box_label'),
                'mecanico_id'  => $a->getAttribute('mecanico_id'),
                'mecanico'     => $equipe[$a->getAttribute('mecanico_id')] ?? null,
                'duracao_min'  => $a->getAttribute('duracao_min'),
            ]))->all());
    }

    /** @return list<array{id:int, placa:string, nome:?string}> */
    public function veiculos(int $businessId): array
    {
        return array_values(Vehicle::query()
            ->where('business_id', $businessId)
            ->orderBy('plate')
            ->limit(self::LIMITE)
            ->get()
            ->map(fn (Vehicle $v) => [
                'id'    => (int) $v->id,
                'placa' => (string) $v->plate,
                'nome'  => SituacaoNoPatio::nomeDoVeiculo($v),
            ])->all());
    }

    public function marcar(int $businessId, int $usuarioId, int $vehicleId, CarbonInterface $inicio, ?string $motivo): Agendamento
    {
        $veiculo = Vehicle::query()->where('business_id', $businessId)->find($vehicleId);
        if ($veiculo === null) {
            throw ValidationException::withMessages(['vehicle_id' => 'Veículo não encontrado.']);
        }
        if ($inicio->copy()->startOfDay()->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['inicio' => 'O agendamento não pode ser num dia que já passou.']);
        }
        $motivo = trim((string) $motivo);

        // O cliente é o dono do veículo, se for desta empresa.
        $dono = $veiculo->contact_id === null ? null
            : Contact::where('business_id', $businessId)->whereKey($veiculo->contact_id)->value('id');

        return Agendamento::create([
            'business_id' => $businessId,
            'vehicle_id'  => (int) $veiculo->id,
            'contact_id'  => $dono,
            'inicio'      => $inicio,
            'observacao'  => $motivo !== '' ? $motivo : null,
            'status'      => Agendamento::AGENDADO,
            'created_by'  => $usuarioId,
        ]);
    }

    /** null = feito; texto = por que não deu. */
    public function confirmar(int $businessId, int $id): ?string
    {
        return $this->mudarAberto($businessId, $id, ['confirmado_em' => now()]);
    }

    /** null = feito; texto = por que não deu. */
    public function cancelar(int $businessId, int $id): ?string
    {
        return $this->mudarAberto($businessId, $id, ['status' => Agendamento::CANCELADO]);
    }

    /** A entrada que a Nova OS vai atender, ou null se ela não está mais em aberto nesta empresa. */
    public function aberto(int $businessId, int $id): ?Agendamento
    {
        return $this->daEmpresa($businessId)->where('status', Agendamento::AGENDADO)->find($id);
    }

    /**
     * Liga a entrada à OS recém-criada. Chamar na mesma transação que cria a OS: se a entrada mudou
     * nesse meio-tempo, a exceção desfaz a OS (mesma regra do app, OficinaController@store).
     */
    public function atender(int $businessId, int $id, ServiceOrder $os): void
    {
        $entrada = $this->aberto($businessId, $id);
        if ($entrada === null) {
            throw ValidationException::withMessages(['agendamento_id' => 'Este agendamento não está mais aberto.']);
        }
        if ((int) $entrada->vehicle_id !== (int) $os->vehicle_id) {
            throw ValidationException::withMessages(['agendamento_id' => 'O agendamento é de outro veículo. Escolha o veículo marcado ou abra uma OS fora da agenda.']);
        }
        $erro = $this->mudarAberto($businessId, $id, ['status' => Agendamento::ATENDIDO, 'os_id' => $os->id]);
        if ($erro !== null) {
            throw ValidationException::withMessages(['agendamento_id' => $erro]);
        }
    }

    /**
     * O filtro por status vai no próprio UPDATE: dois pedidos ao mesmo tempo, só um muda.
     *
     * @param array<string, mixed> $dados
     */
    private function mudarAberto(int $businessId, int $id, array $dados): ?string
    {
        if ($this->daEmpresa($businessId)->whereKey($id)->where('status', Agendamento::AGENDADO)->update($dados) === 1) {
            return null;
        }
        $status = $this->daEmpresa($businessId)->findOrFail($id)->status;

        return match ($status) {
            Agendamento::ATENDIDO  => 'Este agendamento já virou OS.',
            Agendamento::CANCELADO => 'Este agendamento já foi cancelado.',
            // Nada mudou porque o valor já era o mesmo (dois cliques no mesmo segundo).
            default => null,
        };
    }

    /** @return Builder<Agendamento> */
    private function daEmpresa(int $businessId): Builder
    {
        return Agendamento::query()->where('business_id', $businessId);
    }
}
