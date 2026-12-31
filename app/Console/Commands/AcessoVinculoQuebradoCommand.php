<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Providers\AuthServiceProvider;
use App\Services\Acesso\RegistroDeAcesso;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Função e permissão gravadas com o tipo `AppUser`, sem a barra de `App\User`: o sistema não as enxerga, e a pessoa fica sem
 * o acesso. Trabalha numa empresa por vez e, sem `--aplicar`, só mostra o que faria (US-USER-007).
 *
 * - Repetida (a pessoa já tem a mesma, gravada certo): a linha quebrada sai, e o acesso não muda.
 * - Pedida em `--devolver=pessoa:permissao`: é gravada certo e a linha quebrada sai. A pessoa passa a ter o acesso.
 * - As outras ficam como estão e aparecem na lista: devolver acesso é decisão de quem administra, uma a uma. Permissão da
 *   plataforma, que abre dado de todas as empresas (ADR 0415), nunca é devolvida por aqui.
 *
 *   php artisan acesso:vinculo-quebrado 98
 *   php artisan acesso:vinculo-quebrado 98 --devolver=123:access_all_locations --aplicar
 */
final class AcessoVinculoQuebradoCommand extends Command
{
    private const QUEBRADO = 'AppUser';

    protected $signature = 'acesso:vinculo-quebrado
        {empresa : ID da empresa}
        {--devolver=* : pessoa:permissao que volta a valer, como 123:access_all_locations}
        {--aplicar : Grava. Sem isto, só mostra}';

    protected $description = 'Limpa função e permissão gravadas com o tipo de usuário errado (simulação por padrão).';

    public function handle(RegistroDeAcesso $registro): int
    {
        $empresa = (int) $this->argument('empresa');
        if (! DB::table('business')->where('id', $empresa)->exists()) {
            $this->error("Empresa {$empresa} não existe.");

            return self::FAILURE;
        }
        $devolver = array_values(array_unique(array_map('strval', (array) $this->option('devolver'))));
        if ($erro = $this->pedidoInvalido($empresa, $devolver)) {
            $this->error($erro.' Nada foi gravado.');

            return self::FAILURE;
        }

        $aplicar = (bool) $this->option('aplicar');
        $linhas = DB::transaction(function () use ($empresa, $devolver, $aplicar, $registro): Collection {
            $linhas = $this->linhas($empresa, $devolver, $aplicar);
            if ($aplicar) {
                $this->gravar($linhas->where('acao', '!=', 'fica'), $empresa, $registro);
            }

            return $linhas;
        });
        if ($aplicar) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        if ($linhas->isEmpty()) {
            $this->info("Empresa {$empresa}: nenhum vínculo quebrado.");

            return self::SUCCESS;
        }
        $texto = ['repetida' => 'sai (já tem a certa)', 'devolver' => 'volta a valer', 'fica' => 'fica como está'];
        $this->table(['Pessoa', 'O quê', 'Nome', 'O que acontece'], $linhas->map(fn (object $l) => [$l->pessoa, $l->tipo, $l->nome, $texto[$l->acao]])->all());
        $n = $linhas->countBy('acao');
        $this->line(sprintf('Repetidas que saem: %d. Devolvidas: %d. Ficam como estão: %d.', $n['repetida'] ?? 0, $n['devolver'] ?? 0, $n['fica'] ?? 0));
        $aplicar ? $this->info('Gravado.') : $this->warn('Simulação: nada foi gravado. Use --aplicar.');

        return self::SUCCESS;
    }

    /** @param list<string> $devolver */
    private function pedidoInvalido(int $empresa, array $devolver): ?string
    {
        foreach ($devolver as $pedido) {
            [$pessoa, $permissao] = explode(':', $pedido, 2) + [1 => ''];
            if (! ctype_digit($pessoa) || $permissao === '') {
                return "\"{$pedido}\" não é pessoa:permissao.";
            }
            if (in_array($permissao, AuthServiceProvider::permissoesDePlataforma(), true)) {
                return "\"{$permissao}\" é permissão da plataforma e não volta por aqui.";
            }
            // Já devolvida numa rodada anterior também serve: rodar de novo não é erro.
            $existe = DB::table('model_has_permissions as m')->join('users as u', 'u.id', '=', 'm.model_id')->join('permissions as p', 'p.id', '=', 'm.permission_id')
                ->where('u.business_id', $empresa)->where('u.id', (int) $pessoa)->where('p.name', $permissao)
                ->whereIn('m.model_type', [self::QUEBRADO, User::class])->exists();
            if (! $existe) {
                return "A pessoa {$pessoa} da empresa {$empresa} não tem \"{$permissao}\" para devolver.";
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $devolver
     * @return Collection<int, object>
     */
    private function linhas(int $empresa, array $devolver, bool $travar): Collection
    {
        $todas = collect();
        foreach (['função' => ['model_has_roles', 'role_id', 'roles'], 'permissão' => ['model_has_permissions', 'permission_id', 'permissions']] as $tipo => [$tabela, $chave, $nomes]) {
            $achadas = DB::table("{$tabela} as m")->join('users as u', 'u.id', '=', 'm.model_id')->join("{$nomes} as n", 'n.id', '=', "m.{$chave}")
                ->where('m.model_type', self::QUEBRADO)->where('u.business_id', $empresa)
                ->when($travar, fn ($q) => $q->lockForUpdate())
                ->orderBy('u.id')->orderBy('n.name')->get(['u.id as pessoa', 'n.id as alvo', 'n.name as nome']);
            foreach ($achadas as $l) {
                $certa = DB::table($tabela)->where('model_type', User::class)->where('model_id', $l->pessoa)->where($chave, $l->alvo)->exists();
                $pedida = $tipo === 'permissão' && in_array($l->pessoa.':'.$l->nome, $devolver, true);
                $todas->push((object) ['pessoa' => (int) $l->pessoa, 'tipo' => $tipo, 'nome' => (string) $l->nome, 'tabela' => $tabela, 'chave' => $chave,
                    'alvo' => (int) $l->alvo, 'acao' => $certa ? 'repetida' : ($pedida ? 'devolver' : 'fica')]);
            }
        }

        return $todas;
    }

    /** @param Collection<int, object> $linhas */
    private function gravar(Collection $linhas, int $empresa, RegistroDeAcesso $registro): void
    {
        foreach ($linhas->groupBy('pessoa') as $id => $daPessoa) {
            foreach ($daPessoa as $l) {
                if ($l->acao === 'devolver') {
                    DB::table($l->tabela)->insert([$l->chave => $l->alvo, 'model_type' => User::class, 'model_id' => $l->pessoa]);
                }
                DB::table($l->tabela)->where('model_type', self::QUEBRADO)->where('model_id', $l->pessoa)->where($l->chave, $l->alvo)->delete();
            }
            $registro->aconteceu(User::query()->where('business_id', $empresa)->findOrFail($id), 'vinculo_de_acesso_corrigido', $empresa, [
                'devolvidas' => $daPessoa->where('acao', 'devolver')->pluck('nome')->values()->all(),
                'repetidas_retiradas' => $daPessoa->where('acao', 'repetida')->pluck('nome')->values()->all(),
            ]);
        }
    }
}
