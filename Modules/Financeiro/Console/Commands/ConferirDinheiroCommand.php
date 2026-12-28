<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Services\Support\SupportAccessService;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Notifications\ConferenciaDoDinheiroNotification;
use Modules\Financeiro\Services\ConferenciaDoDinheiro;
use Ramsey\Uuid\Uuid;

/**
 * financeiro:conferir-dinheiro — compara baixas, títulos, vendas e caixa, empresa por empresa.
 *
 * Não corrige nada. Única escrita possível: com `--avisar`, UM aviso por empresa e por dia em
 * `mcp_alertas_eventos`, a lista da equipe interna. O aviso sai com `business_id` nulo e o número da
 * empresa no `metadata`: aviso com empresa dona poderia aparecer em tela do cliente. Não manda e-mail,
 * WhatsApp a ninguém. Com `--avisar` sai também um resumo por dia no sino da equipe da plataforma.
 *
 * O aviso leva a contagem e os números dos registros. Valor em reais só sai no terminal.
 *
 *   php artisan financeiro:conferir-dinheiro                  o que mudou nos últimos dias, todas as empresas
 *   php artisan financeiro:conferir-dinheiro --business=98    uma empresa
 *   php artisan financeiro:conferir-dinheiro --tudo           sem janela: confere o histórico inteiro
 */
class ConferirDinheiroCommand extends Command
{
    protected $signature = 'financeiro:conferir-dinheiro
        {--business= : Só esta empresa (padrão: todas as que têm lançamento)}
        {--dias= : Confere o que mudou nos últimos N dias (padrão: financeiro.conferencia_diaria.dias)}
        {--tudo : Confere o histórico inteiro, sem janela}
        {--avisar : Grava um aviso por empresa e por dia para a equipe interna}
        {--json : Saída em JSON}';

    protected $description = 'Confere baixas × títulos × vendas × caixa por empresa (só leitura; --avisar grava aviso interno)';

    public function handle(ConferenciaDoDinheiro $conferencia): int
    {
        if (! Schema::hasTable('fin_titulos')) {
            $this->error('Tabelas do Financeiro ausentes.');

            return self::FAILURE;
        }

        $desde = $this->option('tudo') ? null : now()->subDays(max(1, (int) (
            $this->option('dias') ?? config('financeiro.conferencia_diaria.dias', 2)
        )))->toDateTimeString();

        // SUPERADMIN: rotina de plataforma sem sessão; cada empresa é conferida sozinha, com o próprio id.
        $empresas = $this->option('business') !== null
            ? [(int) $this->option('business')]
            : DB::table('fin_titulos')->distinct()->orderBy('business_id')->pluck('business_id')->map(fn ($v) => (int) $v)->all();

        $resultado = [];
        $falhou = false;
        foreach ($empresas as $id) {
            try {
                $resultado[$id] = $conferencia->divergencias($id, $desde);
            } catch (\Throwable $e) {
                // Uma empresa com erro não pode calar a conferência das outras.
                report($e);
                $falhou = true;
                $this->error("Empresa {$id}: não consegui conferir.");

                continue;
            }
            if ($this->option('avisar') && $resultado[$id] !== []) {
                $this->avisar($id, $resultado[$id]);
            }
        }

        if ($this->option('avisar')) {
            $this->avisarEquipe(array_map(fn (array $d) => (int) array_sum(array_column($d, 'total')), array_filter($resultado)));
        }

        $this->option('json')
            ? $this->line((string) json_encode(['desde' => $desde, 'empresas' => (object) array_filter($resultado)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))
            : $this->mostrar($resultado);

        return $falhou ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<int, array<string, array{total: int, diferenca: float, exemplos: list<array<string, int|float|string|null>>}>> $resultado */
    private function mostrar(array $resultado): void
    {
        foreach ($resultado as $empresa => $divergencias) {
            if ($divergencias === []) {
                $this->info("Empresa {$empresa}: confere.");

                continue;
            }
            $this->warn("Empresa {$empresa}:");
            foreach ($divergencias as $chave => $d) {
                $this->line(sprintf('  %s: %d (diferença %s)', ConferenciaDoDinheiro::CHECAGENS[$chave], $d['total'], number_format($d['diferenca'], 2, ',', '.')));
                foreach ($d['exemplos'] as $e) {
                    $this->line(sprintf('    %s %d: esperado %s, encontrado %s%s', $e['tipo'], $e['id'],
                        number_format((float) $e['esperado'], 2, ',', '.'), number_format((float) $e['encontrado'], 2, ',', '.'),
                        isset($e['detalhe']) ? " ({$e['detalhe']})" : ''));
                }
            }
        }
    }

    /** @param array<string, array{total: int, diferenca: float, exemplos: list<array<string, int|float|string|null>>}> $divergencias */
    private function avisar(int $empresa, array $divergencias): void
    {
        if (! Schema::hasTable('mcp_alertas_eventos')) {
            return;
        }
        $total = array_sum(array_column($divergencias, 'total'));
        $registros = array_map(fn (array $d) => ['total' => $d['total'],
            'registros' => array_map(fn (array $e) => $e['tipo'].' '.$e['id'], $d['exemplos'])], $divergencias);
        $agora = now();

        DB::table('mcp_alertas_eventos')->insertOrIgnore([
            'user_id' => null,
            'business_id' => null,
            'tipo' => 'conferencia_dinheiro',
            'severidade' => isset($divergencias['empresa_trocada']) ? 'critical' : 'high',
            'titulo' => "Conferência do dinheiro: {$total} divergência(s) na empresa {$empresa}",
            'descricao' => implode("\n", array_map(
                fn (string $chave) => ConferenciaDoDinheiro::CHECAGENS[$chave].': '.$divergencias[$chave]['total'].'.',
                array_keys($divergencias)
            ))."\nPara ver: php artisan financeiro:conferir-dinheiro --business={$empresa}",
            'chave_idempotencia' => "conferencia_dinheiro:{$empresa}:".$agora->format('Y-m-d'),
            'metadata' => json_encode(['empresa' => $empresa, 'divergencias' => $registros], JSON_UNESCAPED_UNICODE),
            'status' => 'aberto',
            'criado_em' => $agora,
            'created_at' => $agora,
            'updated_at' => $agora,
        ]);
    }

    /**
     * Um resumo por dia no sino de quem administra a plataforma: usuário ativo da empresa operadora que está
     * em `administrator_usernames`. As duas condições juntas: usuário de empresa cliente nunca recebe.
     *
     * @param array<int, int> $empresas
     */
    private function avisarEquipe(array $empresas): void
    {
        if ($empresas === []) {
            return;
        }
        $aviso = new ConferenciaDoDinheiroNotification($empresas);
        foreach (self::equipe() as $usuario) {
            // Id fixo por pessoa e dia: rodar de novo não repete o aviso.
            DB::table('notifications')->insertOrIgnore([
                'id' => Uuid::uuid5(Uuid::NAMESPACE_OID, "conferencia_dinheiro:{$usuario->id}:".now()->format('Y-m-d'))->toString(),
                'type' => ConferenciaDoDinheiroNotification::class,
                'notifiable_type' => User::class,
                'notifiable_id' => $usuario->id,
                'data' => json_encode($aviso->toArray($usuario), JSON_UNESCAPED_UNICODE),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return Collection<int, User> */
    public static function equipe(): Collection
    {
        $acesso = app(SupportAccessService::class);

        // SUPERADMIN: rotina de plataforma sem sessão; a empresa operadora vem do config, nunca do chamador.
        return User::query()->where('business_id', $acesso->operatorBusinessId())->where('status', 'active')->get()
            ->filter(fn (User $u) => trim((string) $u->username) !== '' && $acesso->isSuperadmin($u))->values()->toBase();
    }
}
