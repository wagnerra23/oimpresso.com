<?php

use App\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissão do nível Interno da base de conhecimento: abre `/documentacao`.
 *
 * Cria a permissão e a dá às quatro pessoas que o [W] aprovou em 2026-12-29, junto da publicação,
 * para que a trava não deixe nenhuma delas de fora. Confere id, login e empresa operadora: se UMA
 * não bater (outro ambiente, login trocado), ninguém recebe, e a concessão fica para o comando
 * `documentacao:nivel-interno`. Não entra no catálogo do editor de papéis.
 */
return new class extends Migration
{
    private const NOME = 'documentacao.interno.ver';

    /** @var array<int, string> id => login */
    private array $pessoas = [3 => 'Eliana-01', 12 => 'felipe-01', 138 => 'willian-01', 635 => 'Wagner-01'];

    public function up(): void
    {
        Permission::firstOrCreate(['name' => self::NOME, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $achadas = User::query()
            ->whereIn('id', array_keys($this->pessoas))
            ->where('business_id', (int) config('constants.operator_business_id'))
            ->get()
            ->filter(fn (User $u): bool => $this->pessoas[(int) $u->id] === $u->username);

        if ($achadas->count() !== count($this->pessoas)) {
            Log::warning('documentacao.interno.ver: as pessoas aprovadas não conferem; ninguém recebeu.', ['conferem' => $achadas->pluck('id')->all()]);

            return;
        }

        $achadas->each(fn (User $u) => $u->givePermissionTo(self::NOME));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::NOME)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
