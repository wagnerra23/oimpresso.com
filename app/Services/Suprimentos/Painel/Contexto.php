<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Painel;

use App\User;
use Illuminate\Support\Facades\DB;

/** Quem está olhando: a empresa sempre explícita (Tier 0), as filiais que a pessoa pode ver e os filtros da tela. */
final class Contexto
{
    /** @var array<int, bool> */
    private array $daEmpresa = [];

    /**
     * @param  list<int>|null  $filiais nulo = todas
     * @param  array<string, string>  $filtros  data (AAAA-MM-DD) de cada filtro do assunto, já conferida
     */
    public function __construct(
        public readonly int $empresa,
        public readonly User $usuario,
        public readonly ?array $filiais = null,
        public readonly string $busca = '',
        public readonly array $filtros = [],
    ) {}

    /** Ver todas as filiais é ver todas as da empresa: o número que vem da tela pode ser de outra. */
    public function podeFilial(int $local): bool
    {
        return ($this->filiais === null || in_array($local, $this->filiais, true)) && ($this->daEmpresa[$local] ??= DB::table('business_locations')->where('business_id', $this->empresa)->where('id', $local)->exists());
    }
}
