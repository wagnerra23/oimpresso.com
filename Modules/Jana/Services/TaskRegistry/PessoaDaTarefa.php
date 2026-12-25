<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use App\User;
use Illuminate\Support\Facades\DB;

/** De quem é o nome escrito na tarefa. `owner`, autor e @menção são texto livre, não um id. */
final class PessoaDaTarefa
{
    /** @var array<string, int|null> */
    private array $achados = [];

    /**
     * Só gente da empresa que opera a plataforma: o primeiro nome se repete nas empresas clientes, e
     * o aviso iria para um usuário de outra empresa (Tier 0, ADR 0093).
     */
    public function id(?string $nome): ?int
    {
        $nome = mb_strtolower(trim((string) $nome));
        if ($nome === '') {
            return null;
        }
        if (array_key_exists($nome, $this->achados)) {
            return $this->achados[$nome];
        }
        $equipe = fn () => DB::table('users')->whereNull('deleted_at')
            ->where('business_id', (int) config('constants.operator_business_id'));

        $id = $equipe()->where(DB::raw('LOWER(username)'), $nome)->value('id');
        if ($id === null) {
            // Dois com o mesmo primeiro nome: avisar o errado é pior que não avisar.
            $iguais = $equipe()->where(DB::raw('LOWER(first_name)'), $nome)->limit(2)->pluck('id');
            $id = $iguais->count() === 1 ? $iguais->first() : null;
        }

        return $this->achados[$nome] = $id === null ? null : (int) $id;
    }

    /** O nome que a pessoa leva no histórico da tarefa. */
    public static function nome(User $quem): string
    {
        return mb_substr(mb_strtolower((string) ($quem->username ?: $quem->first_name ?: 'sem-nome')), 0, 60);
    }
}
