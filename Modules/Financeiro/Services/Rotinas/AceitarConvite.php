<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** A outra empresa aceita entrar no grupo, com o código, ou sai dele (US-FIN-101). */
final class AceitarConvite extends Rotina
{
    public function chave(): string
    {
        return 'grupo';
    }

    public function paraFazer(): array
    {
        return ['business_settings.access'];
    }

    public function nome(): string
    {
        return 'Entrar em um grupo ou sair';
    }

    public function permissoes(): array
    {
        return ['business_settings.access'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'codigo', 'rotulo' => 'Código do convite', 'tipo' => 'texto', 'obrigatorio' => true, 'dica' => 'Para sair do grupo, escreva SAIR.']];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$acao, $grupo] = $this->conta($biz, $d);

        return $this->quadro(['Grupo', 'O que acontece'], [[(string) $grupo->nome, $acao === 'sair' ? 'A empresa sai e ninguém do grupo vê mais o resultado dela' : 'A empresa entra']], [],
            $acao === 'sair' ? [] : ['As empresas do grupo passam a ver o resultado do mês desta empresa, somado e por empresa.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$acao, $grupo, $convite] = $this->conta($biz, $d);
        if ($acao === 'sair') {
            DB::table('fin_grupo_empresas')->where('business_id', $biz)->delete();

            return "A empresa saiu do grupo {$grupo->nome}.";
        }
        DB::table('fin_grupo_empresas')->where('id', $convite)->update(['business_id' => $biz, 'aceita_por' => $quem->id, 'convite' => null, 'vale_ate' => null, 'updated_at' => now()]);

        return "A empresa entrou no grupo {$grupo->nome}.";
    }

    /** @return array{0: string, 1: object, 2: int|null} */
    private function conta(int $biz, array $d): array
    {
        $codigo = mb_strtoupper(trim((string) ($d['codigo'] ?? '')));
        $meu = ConvidarEmpresa::grupoDe($biz);
        if ($codigo === 'SAIR') {
            return ['sair', $meu ?? throw new \DomainException('Esta empresa não está em um grupo.'), null];
        }
        if ($meu !== null) {
            throw new \DomainException("Esta empresa já está no grupo {$meu->nome}. Saia dele antes.");
        }
        $c = DB::table('fin_grupo_empresas as e')->join('fin_grupos as g', 'g.id', '=', 'e.grupo_id')->where('e.convite', hash('sha256', $codigo))->whereNull('e.aceita_por')->where('e.vale_ate', '>', now())->lockForUpdate()->first(['e.id', 'g.nome'])
            ?? throw new \DomainException('Código inválido ou vencido. Peça outro.');

        return ['entrar', $c, (int) $c->id];
    }
}
