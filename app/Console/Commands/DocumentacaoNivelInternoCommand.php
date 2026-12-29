<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Http\Controllers\DocumentacaoController;
use App\User;
use Illuminate\Console\Command;
use Spatie\Permission\PermissionRegistrar;

/**
 * Dá ou tira o nível Interno (abre `/documentacao`), pessoa por pessoa.
 *
 * Só aceita gente da empresa que opera o sistema (`constants.operator_business_id`): se um id for de
 * outra empresa ou não existir, nada é gravado para ninguém. Sem `--aplicar`, só mostra.
 *
 *   php artisan documentacao:nivel-interno --usuarios=3,12            # simula
 *   php artisan documentacao:nivel-interno --usuarios=3,12 --aplicar  # grava (produção = sim do [W])
 *   php artisan documentacao:nivel-interno --usuarios=12 --retirar --aplicar
 */
class DocumentacaoNivelInternoCommand extends Command
{
    protected $signature = 'documentacao:nivel-interno
        {--usuarios= : ids separados por vírgula}
        {--retirar : tira o nível em vez de dar}
        {--aplicar : grava; sem isto, só mostra}';

    protected $description = 'Dá ou tira o nível Interno, que abre a documentação do sistema (simula sem --aplicar).';

    public function handle(): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $this->option('usuarios'))))));
        if ($ids === []) {
            $this->error('Informe --usuarios=ID,ID.');

            return self::INVALID;
        }

        $operadora = (int) config('constants.operator_business_id');
        $pessoas = User::query()->whereIn('id', $ids)->where('business_id', $operadora)->orderBy('id')->get();
        $recusados = array_diff($ids, $pessoas->pluck('id')->map(fn ($id) => (int) $id)->all());
        if ($recusados !== []) {
            $this->error('Fora da empresa que opera o sistema ou inexistentes: '.implode(', ', $recusados).'. Nada foi gravado.');

            return self::FAILURE;
        }

        $retirar = (bool) $this->option('retirar');
        $aplicar = (bool) $this->option('aplicar');
        $permissao = DocumentacaoController::PERMISSAO_INTERNO;
        $linhas = [];
        foreach ($pessoas as $pessoa) {
            $antes = $pessoa->hasDirectPermission($permissao);
            if ($aplicar && $antes === $retirar) {
                $retirar ? $pessoa->revokePermissionTo($permissao) : $pessoa->givePermissionTo($permissao);
            }
            $linhas[] = [$pessoa->id, $pessoa->username, $antes ? 'sim' : 'não', $retirar ? 'não' : 'sim'];
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->table(['id', 'login', 'Interno antes', 'Interno depois'], $linhas);
        $this->line($aplicar ? 'Gravado.' : 'Simulação: nada foi gravado. Use --aplicar.');

        return self::SUCCESS;
    }
}
