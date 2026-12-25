<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * O que depende do cliente (US-COMVIS-035): a OS para enquanto falta arte aprovada, sinal ou material, e o prazo
 * prometido, o da OS e o de cada peça, anda os mesmos dias quando ela volta. Mais de DIAS_LIMITE dias parada, a ficha pede para rever o preço.
 * Também conta as alterações de arte: acima do limite da regra de preço, cada uma guarda um valor a cobrar, que entra
 * na venda da OS como serviço. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class EsperaDoCliente
{
    public const MOTIVOS = ['arte' => 'Falta aprovar a arte', 'sinal' => 'Falta pagar o sinal', 'material' => 'Falta o cliente mandar algo', 'outro' => 'Outro motivo'];

    public const DIAS_LIMITE = 30;

    public function parar(int $businessId, int $osId, string $motivo, ?int $userId): Os
    {
        if (! isset(self::MOTIVOS[$motivo])) {
            throw new \DomainException('Escolha por que a OS está parada.');
        }

        return DB::transaction(function () use ($businessId, $osId, $motivo, $userId) {
            $os = $this->aberta($businessId, $osId);
            if ($os->parada_desde !== null) {
                throw new \DomainException('A OS já está parada.');
            }
            $os->forceFill(['parada_desde' => Carbon::today(), 'parada_motivo' => $motivo])->save();
            $this->registrar($os, 'parada_do_cliente', self::MOTIVOS[$motivo], ['prazo' => $this->dia($os->data_prazo)], $userId);

            return $os;
        });
    }

    public function retomar(int $businessId, int $osId, ?int $userId): Os
    {
        return DB::transaction(function () use ($businessId, $osId, $userId) {
            $os = $this->aberta($businessId, $osId);
            if ($os->parada_desde === null) {
                throw new \DomainException('A OS não está parada.');
            }
            $dias = (int) Carbon::parse($os->parada_desde)->startOfDay()->diffInDays(Carbon::today());
            $antes = $this->dia($os->data_prazo);
            $depois = $antes === null ? null : Carbon::parse($antes)->addDays($dias)->toDateString();
            $motivo = self::MOTIVOS[(string) $os->parada_motivo] ?? self::MOTIVOS['outro'];
            $os->forceFill(['parada_desde' => null, 'parada_motivo' => null, 'data_prazo' => $depois])->save();
            if ($dias > 0) { // a peça com prazo próprio anda os mesmos dias, senão a fila a mostra atrasada
                DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('data_prazo')
                    ->update(['data_prazo' => DB::raw("DATE_ADD(data_prazo, INTERVAL {$dias} DAY)"), 'updated_at' => now()]);
            }
            $this->registrar($os, 'retomada', sprintf('%s: %d %s parada', $motivo, $dias, $dias === 1 ? 'dia' : 'dias'),
                ['dias' => $dias, 'prazo_de' => $antes, 'prazo_para' => $depois], $userId);

            return $os;
        });
    }

    /** @return array{numero: int, limite: int|null, valor_cobrar: float} */
    public function alterarArte(int $businessId, int $osId, string $oQue, ?int $userId): array
    {
        if (trim($oQue) === '') {
            throw new \DomainException('Conte o que o cliente pediu para mudar.');
        }

        return DB::transaction(function () use ($businessId, $osId, $oQue, $userId) {
            $os = $this->aberta($businessId, $osId);
            $regra = RegrasDePreco::daEmpresa($businessId)?->alteracaoDeArte();
            $numero = self::alteracoes($businessId, $osId) + 1;
            $valor = $regra !== null && $numero > $regra['limite'] ? $regra['valor'] : 0.0;
            $this->registrar($os, 'alteracao_arte', trim($oQue), ['numero' => $numero, 'limite' => $regra['limite'] ?? null], $userId, $valor);

            if (in_array($os->status_etapa, ['arte', 'producao'], true) && $os->arte_aprovada_em !== null) { // a arte mudou: o cliente aprova de novo
                app(LiberacaoDaOs::class)->reabrirArte($businessId, $osId, $userId);
            }

            return ['numero' => $numero, 'limite' => $regra['limite'] ?? null, 'valor_cobrar' => $valor];
        });
    }

    public static function alteracoes(int $businessId, int $osId): int
    {
        return DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $osId)->where('tipo', 'alteracao_arte')->count();
    }

    private function aberta(int $businessId, int $osId): Os
    {
        $os = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->lockForUpdate()->first()
            ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        if (in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." está encerrada.");
        }

        return $os;
    }

    /** @param array<string, mixed> $dados */
    private function registrar(Os $os, string $tipo, string $motivo, array $dados, ?int $userId, float $valor = 0): void
    {
        MudancaDaOs::create(['business_id' => (int) $os->business_id, 'os_id' => (int) $os->id, 'tipo' => $tipo, 'responsavel' => 'cliente',
            'motivo' => mb_substr($motivo, 0, 500), 'valor_cobrar' => $valor, 'dados_json' => $dados, 'user_id' => $userId]);
    }

    private function dia(mixed $v): ?string
    {
        return $v === null ? null : Carbon::parse($v)->toDateString();
    }
}
