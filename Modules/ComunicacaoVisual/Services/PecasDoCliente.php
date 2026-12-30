<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Entities\PecaDoCliente;

/**
 * Peça ou veículo que o cliente deixa na gráfica (US-COMVIS-037): o estado é conferido com quem trouxe, o dano que
 * acontecer aqui fica registrado, e a devolução diz a quem. O estado da entrada não se edita depois de gravado.
 * Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class PecasDoCliente
{
    /** @param array{descricao: string, estado: string, conferido_com: string, placa?: string|null} $d */
    public function receber(int $businessId, int $osId, array $d, ?int $userId): PecaDoCliente
    {
        Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->exists() || throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        foreach (['descricao' => 'o que o cliente deixou', 'estado' => 'em que estado chegou', 'conferido_com' => 'quem trouxe'] as $campo => $nome) {
            if (trim($d[$campo]) === '') {
                throw new \DomainException("Diga {$nome}.");
            }
        }
        $placa = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($d['placa'] ?? '')));

        return DB::transaction(function () use ($businessId, $osId, $d, $placa, $userId) {
            $jaTemVeiculo = DB::table('comvis_pecas_do_cliente')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('placa')->exists();
            $p = PecaDoCliente::create(['business_id' => $businessId, 'os_id' => $osId, 'descricao' => mb_substr(trim($d['descricao']), 0, 150),
                'placa' => $placa !== '' ? substr($placa, 0, 10) : null, 'estado' => mb_substr(trim($d['estado']), 0, 500),
                'conferido_com' => mb_substr(trim($d['conferido_com']), 0, 120), 'user_id' => $userId]);
            MudancaDaOs::create(['business_id' => $businessId, 'os_id' => $osId, 'tipo' => 'peca_recebida', 'valor_cobrar' => 0, 'user_id' => $userId,
                'motivo' => mb_substr($p->descricao.($p->placa !== null ? ", placa {$p->placa}" : '').". Trazido por {$p->conferido_com}. Estado: {$p->estado}", 0, 500)]);
            if ($placa !== '' && ! $jaTemVeiculo && app(RecursosDaGrafica::class)->ligado($businessId, 'envelopamento')) { // US-COMVIS-068
                app(RoteiroPadraoDaOs::class)->programarVeiculo($businessId, $osId, $userId);
            }

            return $p;
        });
    }

    public function dano(int $businessId, int $id, string $dano): PecaDoCliente
    {
        if (trim($dano) === '') {
            throw new \DomainException('Conte o que aconteceu com a peça.');
        }

        return $this->mudar($businessId, $id, ['dano' => mb_substr(trim($dano), 0, 500), 'dano_em' => now()]);
    }

    public function devolver(int $businessId, int $id, string $aQuem): PecaDoCliente
    {
        if (trim($aQuem) === '') {
            throw new \DomainException('Diga quem levou a peça.');
        }

        return $this->mudar($businessId, $id, ['devolvida_a' => mb_substr(trim($aQuem), 0, 120), 'devolvida_em' => now()]);
    }

    /** Peças que ainda estão na gráfica: com a função ligada, a OS não conclui com elas aqui (UC-CVMUD-26). @return list<string> */
    public function naGrafica(int $businessId, int $osId): array
    {
        return DB::table('comvis_pecas_do_cliente')->where('business_id', $businessId)->where('os_id', $osId)->whereNull('devolvida_em')->orderBy('id')->pluck('descricao')->all();
    }

    /** @param array<string, mixed> $campos */
    private function mudar(int $businessId, int $id, array $campos): PecaDoCliente
    {
        return DB::transaction(function () use ($businessId, $id, $campos) {
            $p = PecaDoCliente::query()->where('comvis_pecas_do_cliente.business_id', $businessId)->whereKey($id)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(PecaDoCliente::class, [$id]);
            if ($p->devolvida_em !== null) {
                throw new \DomainException('Esta peça já foi devolvida.');
            }
            $p->forceFill($campos)->save();

            return $p;
        });
    }
}
