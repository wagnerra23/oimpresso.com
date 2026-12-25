<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Http\Middleware\ConfereLeitura;
use App\Services\Acesso\ProtecaoDeConta;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Só lê. Conta, por empresa, quem mudaria com cada regra de `config/acesso.php`, para decidir antes
 * de ligar. "usou" vem das chamadas registradas da API nos últimos dias; a tela não tem registro.
 */
final class AcessoConferirCommand extends Command
{
    protected $signature = 'acesso:conferir {--business= : Só esta empresa} {--dias=30 : Janela do uso da API} {--quem : Lista cada pessoa afetada, por número e função}';

    protected $description = 'Conta quem seria afetado pelas regras de acesso desligadas (só leitura)';

    /** Trecho do endereço da API de cada leitura. */
    private const NA_API = [
        'lucro' => ['profit-loss-report'],
        'contas' => ['payment-accounts'],
        'despesas' => ['expense', 'expense-refund'],
        'caixa' => ['cash-register'],
        'estoque' => ['product-stock-report'],
        'produtos' => ['product', 'variation'],
    ];

    /** @var array<int, bool> dono de chave de integração => usou na janela */
    private array $chaves = [];

    /** @var array<string, array{0: string, 1: int, 2: int, 3: int}> */
    private array $linhas = [];

    /** @var array<int, array{0: string, 1: int, 2: int, 3: string, 4: string}> */
    private array $quem = [];

    public function handle(ProtecaoDeConta $protecao): int
    {
        $uso = $this->usoDaApi((int) $this->option('dias'));
        $centrais = array_map('intval', (array) config('connector.delphi_master_user_ids', []));

        if (Schema::hasTable('mcp_tokens')) {
            $desde = now()->subDays((int) $this->option('dias'));
            foreach (DB::table('mcp_tokens')->whereNull('revoked_at')->get(['user_id', 'last_used_at']) as $c) {
                $this->chaves[(int) $c->user_id] = ($this->chaves[(int) $c->user_id] ?? false) || ($c->last_used_at !== null && $c->last_used_at >= $desde);
            }
        }

        // SUPERADMIN: varre todas as empresas de propósito; é a conferência da plataforma e não grava.
        $empresas = DB::table('business')
            ->when($this->option('business'), fn ($q, $id) => $q->where('id', (int) $id))
            ->orderBy('id')->get(['id', 'is_active']);

        foreach ($empresas as $empresa) {
            $biz = (int) $empresa->id;
            User::query()->where('business_id', $biz)->where('user_type', 'user')->whereNotIn('id', $centrais)
                ->with(['roles.permissions', 'permissions'])
                ->chunkById(200, function ($pessoas) use ($biz, $empresa, $uso, $protecao): void {
                    foreach ($pessoas as $pessoa) {
                        $this->conferir($pessoa, $biz, (bool) $empresa->is_active, $uso[(int) $pessoa->id] ?? [], $protecao);
                    }
                });
        }

        ksort($this->linhas);
        $this->table(['regra', 'empresa', 'pessoas', 'usou'], array_values($this->linhas));
        if ($this->option('quem')) {
            $this->table(['regra', 'empresa', 'pessoa', 'função', 'usou'], $this->quem);
        }
        $this->line('Nada foi alterado.');

        return self::SUCCESS;
    }

    /** @param  array<int, string>  $uso */
    private function conferir(User $pessoa, int $biz, bool $empresaAtiva, array $uso, ProtecaoDeConta $protecao): void
    {
        $emDia = $pessoa->status === 'active' && $pessoa->allow_login;
        if (! $emDia) {
            // Já vale: o login recusa essas contas. Só interessa a que seguia usando a API.
            if ($uso !== []) {
                $this->soma('já vale: conta desligada', $pessoa, $biz, true);
            }
            if (isset($this->chaves[(int) $pessoa->id])) {
                $this->soma('já vale: chave de integração de conta desligada', $pessoa, $biz, $this->chaves[(int) $pessoa->id]);
            }

            return;
        }
        if (! $empresaAtiva) {
            $this->soma('encerrar_empresa_desativada', $pessoa, $biz, $uso !== []);

            return;
        }
        if ($protecao->administra($pessoa, $biz)) {
            return;
        }
        if ($pessoa->canAny(['user.create', 'user.update', 'roles.create', 'roles.update'])) {
            $this->soma('conferir_funcao_de_terceiros', $pessoa, $biz, false);
        }
        $pode = fn (string ...$p): bool => $pessoa->canAny($p);
        $venda = $pode('sell.payments', 'edit_sell_payment', 'delete_sell_payment');
        $compra = $pode('purchase.payments', 'edit_purchase_payment', 'delete_purchase_payment');
        if (! $venda && ! $compra && $pode('all_expense.access', 'view_own_expense')) {
            $this->soma('já vale: despesa não mexe em adiantamento', $pessoa, $biz, false);
        }
        foreach (ConfereLeitura::LEITURAS as $leitura => $permissoes) {
            if (! $pessoa->canAny($permissoes)) {
                $usou = array_filter($uso, fn ($e) => in_array($e, self::NA_API[$leitura] ?? [], true));
                $this->soma('conferir_leituras: '.$leitura, $pessoa, $biz, $usou !== []);
            }
        }
    }

    private function soma(string $regra, User $pessoa, int $biz, bool $usou): void
    {
        $this->quem[] = [$regra, $biz, (int) $pessoa->id, (string) preg_replace('/#\d+$/', '', (string) $pessoa->roles->first()?->name), $usou ? 'sim' : ''];
        $chave = sprintf('%s|%08d', $regra, $biz);
        $this->linhas[$chave] ??= [$regra, $biz, 0, 0];
        $this->linhas[$chave][2]++;
        $this->linhas[$chave][3] += $usou ? 1 : 0;
    }

    /** @return array<int, array<int, string>> usuário => recursos da API que chamou */
    private function usoDaApi(int $dias): array
    {
        if (! Schema::hasTable('licenca_log')) {
            return [];
        }

        $uso = [];
        $chamadas = DB::table('licenca_log')
            ->where('created_at', '>=', now()->subDays($dias))
            ->whereNotNull('user_id')
            ->distinct()->get(['user_id', 'endpoint']);
        foreach ($chamadas as $c) {
            $recurso = preg_match('~connector/api/([a-z_-]+)~', (string) $c->endpoint, $m) ? $m[1] : 'outro';
            $uso[(int) $c->user_id][$recurso] = $recurso;
        }

        return array_map('array_values', $uso);
    }
}
