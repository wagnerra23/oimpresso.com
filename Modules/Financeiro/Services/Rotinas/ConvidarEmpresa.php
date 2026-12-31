<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Convida outra empresa do mesmo dono para somar o resultado (US-FIN-101). Sem o aceite dela, nada dela é lido. */
final class ConvidarEmpresa extends Rotina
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
        return 'Convidar empresa do grupo';
    }

    public function permissoes(): array
    {
        return ['business_settings.access'];
    }

    /** O grupo da empresa, só se ela já aceitou estar nele. */
    public static function grupoDe(int $biz): ?object
    {
        return DB::table('fin_grupo_empresas as e')->join('fin_grupos as g', 'g.id', '=', 'e.grupo_id')->where('e.business_id', $biz)->whereNotNull('e.aceita_por')->first(['g.id', 'g.nome']);
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'nome', 'rotulo' => 'Nome do grupo', 'tipo' => 'texto', 'obrigatorio' => true, 'padrao' => self::grupoDe($biz)?->nome]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $nome = $this->conta($d);

        return $this->quadro(['Grupo', 'O que acontece'], [[$nome, 'Sai um código que vale por 7 dias, para uma empresa']], [], ['Quem entrar vê o resultado do mês das empresas do grupo, e elas veem o de quem entrou. Passe o código só a quem é dono.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $nome = $this->conta($d);
        $codigo = Str::upper(Str::random(12));
        $grupo = self::grupoDe($biz)?->id;
        if ($grupo === null) {
            $grupo = DB::table('fin_grupos')->insertGetId(['business_id' => $biz, 'nome' => $nome, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('fin_grupo_empresas')->insert(['business_id' => $biz, 'grupo_id' => $grupo, 'aceita_por' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        // O convite ainda não tem empresa: a que digitar o código entra no lugar.
        DB::table('fin_grupo_empresas')->insert(['business_id' => 0, 'grupo_id' => $grupo, 'convite' => hash('sha256', $codigo), 'vale_ate' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now()]);

        session()->flash('segredo', $codigo);

        return 'Convite criado. O código vale por 7 dias.';
    }

    private function conta(array $d): string
    {
        $nome = mb_substr(trim((string) ($d['nome'] ?? '')), 0, 120);

        return $nome !== '' ? $nome : throw new \DomainException('Dê um nome ao grupo.');
    }
}
