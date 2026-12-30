<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Notifications\AvisoDaLojaNotification;
use App\Services\Support\SupportAccessService;
use App\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Aviso interno das conferências de estoque (US-ESTOQUE-097), pelos canais da conferência do dinheiro: um registro por
 * empresa e por dia em `mcp_alertas_eventos`, sem empresa dona, e um resumo por dia no sino da equipe da plataforma.
 * Leva contagem e número de registro, sem nome, saldo nem valor. Nunca vai a cliente.
 */
final class AvisoDaConferencia
{
    /** @param  array<int, array<string, array{total: int, registros?: list<int|string>}>>  $achados  empresa => sinal => casos */
    public function avisar(string $chave, string $nome, string $comando, array $achados, string $severidade = 'high'): void
    {
        if ($achados === []) {
            return;
        }
        $agora = now();
        $totais = array_map(fn (array $sinais): int => (int) array_sum(array_column($sinais, 'total')), $achados);
        foreach ($achados as $empresa => $sinais) {
            // A chave única por empresa e dia faz a segunda rodada não repetir o aviso.
            DB::table('mcp_alertas_eventos')->insertOrIgnore([
                'user_id' => null, 'business_id' => null, 'tipo' => 'conferencia_estoque', 'severidade' => $severidade,
                'titulo' => "Conferência do estoque ({$nome}): {$totais[$empresa]} caso(s) na empresa {$empresa}",
                'descricao' => implode("\n", array_map(fn (string $s): string => "{$s}: {$sinais[$s]['total']}.", array_keys($sinais)))
                    ."\nPara ver: php artisan {$comando} --business={$empresa}",
                'chave_idempotencia' => "conferencia_estoque:{$chave}:{$empresa}:".$agora->format('Y-m-d'),
                'metadata' => json_encode(['empresa' => $empresa, 'conferencia' => $chave, 'achados' => $sinais], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'status' => 'aberto', 'criado_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora,
            ]);
        }

        arsort($totais);
        $lista = array_map(fn (int $id, int $n): string => "empresa {$id} ({$n})", array_keys($totais), $totais);
        $texto = "Conferência do estoque ({$nome}): ".array_sum($totais).' caso(s). '.ucfirst(implode(', ', array_slice($lista, 0, 10)))
            .(count($lista) > 10 ? ' e mais '.(count($lista) - 10) : '').'.';
        // O `dia` leva o nome da conferência: só com a data, o aviso da manhã da loja acharia que já avisou esta pessoa hoje.
        $aviso = new AvisoDaLojaNotification($texto, '/home', "conferencia_estoque:{$chave}:".$agora->format('Y-m-d'));
        foreach (app(SupportAccessService::class)->equipeDaPlataforma() as $pessoa) {
            DB::table('notifications')->insertOrIgnore([
                'id' => Uuid::uuid5(Uuid::NAMESPACE_OID, "{$aviso->dia}:{$pessoa->id}")->toString(),
                'type' => AvisoDaLojaNotification::class, 'notifiable_type' => User::class, 'notifiable_id' => $pessoa->id,
                'data' => json_encode($aviso->toDatabase($pessoa), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'read_at' => null, 'created_at' => $agora, 'updated_at' => $agora,
            ]);
        }
    }
}
