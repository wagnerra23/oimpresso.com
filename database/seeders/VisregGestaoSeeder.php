<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Support\GestaoFixture as G;

/**
 * Empresa fictícia 92 com a gestão ligada, para e2e/gestao-telas.spec.ts: duas lojas, dois setores, equipe,
 * vendas, metas, comissão, ponto, férias, horas e custos. Empresa própria, para não mudar a lista de venda
 * nem a de pessoas que os outros testes conferem.
 *
 * Só na lane e2e-gate, nunca em produção. Nomes e valores inventados. Idempotente pela empresa.
 */
class VisregGestaoSeeder extends Seeder
{
    public const BIZ = 92;

    public const USER = 92001;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class . ': seeder de fixture NAO roda em producao.');
        }
        $dona = DB::table('business')->where('id', self::BIZ)->value('name');
        if (! Schema::hasTable('gestao_metas') || $dona === 'Empresa Modelo de Software (fictícia)') {
            return;
        }
        if ($dona !== null) { // calado, o teste de tela abriria a empresa de outro
            throw new RuntimeException(static::class.': a empresa '.self::BIZ.' já é de outro seeder.');
        }
        $this->empresa();
        G::ligar(self::BIZ, 'comissao', 'comissao_por_regra', 'metas', 'pessoas', 'folha', 'lucro_cliente', 'painel', 'dados');

        $hoje = now()->toDateString();
        $antes = now()->subMonthNoOverflow()->toDateString();
        $mes = now()->startOfMonth()->toDateString();
        $carimbo = ['created_at' => now(), 'updated_at' => now()];
        $suporte = G::categoria(self::BIZ, 'Suporte e implantação');
        $vendas = G::categoria(self::BIZ, 'Comercial');
        $cargo = G::categoria(self::BIZ, 'Analista de suporte', 'hrm_designation');
        $equipe = [];
        foreach ([['Ana', $suporte, 2800], ['Beto', $suporte, 3100], ['Carla', $vendas, 2500], ['Davi Augusto de Albuquerque', $vendas, 2650]] as [$nome, $setor, $salario]) {
            $p = G::pessoa(self::BIZ, $nome, $setor, $salario, '2024-02-05', ['cmmsn_percent' => 5, 'contact_number' => '0000-0000']);
            DB::table('users')->where('id', $p->id)->update(['essentials_designation_id' => $cargo, 'dob' => '1992-0' . (count($equipe) + 1) . '-15']);
            $equipe[] = (int) $p->id;
        }
        G::responsavel(self::BIZ, $suporte, $equipe[0]);
        G::responsavel(self::BIZ, $vendas, self::USER);

        foreach (['Gráfica Modelo Fictícia Comunicação Visual Ltda', 'Loja Exemplo', 'Oficina Amostra'] as $i => $nome) {
            $cliente = G::cliente(self::BIZ, $nome);
            foreach ([$hoje, $antes] as $dia) {
                G::venda(self::BIZ, 1250.5 * ($i + 1), $dia, $equipe[2 + $i % 2], ['contact_id' => $cliente, 'payment_status' => 'due', 'invoice_no' => 'G-' . $i . substr($dia, 5, 2)]);
            }
            DB::table('gestao_horas')->insert($carimbo + ['business_id' => self::BIZ, 'contact_id' => $cliente, 'user_id' => $equipe[0], 'data' => $hoje, 'minutos' => 95 + $i * 400, 'descricao' => 'Atendimento', 'criado_por' => $equipe[0]]);
        }
        DB::table('gestao_custos_cliente')->insert($carimbo + ['business_id' => self::BIZ, 'contact_id' => DB::table('contacts')->where('business_id', self::BIZ)->where('name', 'Loja Exemplo')->value('id'), 'data' => $hoje, 'descricao' => 'Servidor', 'valor' => 3200, 'repete' => 0, 'criado_por' => self::USER]);

        $empresa = DB::table('gestao_metas')->insertGetId($carimbo + ['business_id' => self::BIZ, 'titulo' => 'Vender mais no mês', 'indicador' => 'venda', 'escopo' => 'empresa', 'mes' => $mes, 'alvo' => 9000, 'criado_por' => self::USER]);
        DB::table('gestao_metas')->insert($carimbo + ['business_id' => self::BIZ, 'pai_id' => $empresa, 'titulo' => 'Meta da Carla', 'indicador' => 'venda', 'escopo' => 'pessoa', 'escopo_id' => $equipe[2], 'mes' => $mes, 'alvo' => 5000, 'responsavel_id' => $equipe[2], 'criado_por' => self::USER]);

        foreach ([['documento', 'Certificado do curso de altura', now()->addDays(12)->toDateString()], ['treinamento', 'Atendimento ao cliente', null]] as [$tipo, $titulo, $vence]) {
            DB::table('gestao_pessoa_registros')->insert($carimbo + ['business_id' => self::BIZ, 'user_id' => $equipe[0], 'tipo' => $tipo, 'titulo' => $titulo, 'data' => $hoje, 'vence_em' => $vence, 'situacao' => 'aberto', 'dados' => Crypt::encryptString('{}'), 'criado_por' => self::USER]);
        }
        G::licenca(self::BIZ, $equipe[1], now()->addDays(20)->toDateString(), now()->addDays(29)->toDateString(), true, 'pending');
        foreach ($equipe as $i => $id) {
            G::dia(self::BIZ, $id, $mes, ['realizada_trabalhada_minutos' => 480 + $i * 25, 'he_diurna_minutos' => $i * 25, 'atraso_minutos' => $i === 1 ? 14 : 0]);
        }
    }

    /** Empresa, dono e duas lojas; a trava de FK sai só porque empresa e dono apontam um para o outro. */
    private function empresa(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            DB::table('business')->insert(['id' => self::BIZ, 'name' => 'Empresa Modelo de Software (fictícia)', 'currency_id' => DB::table('currencies')->min('id') ?: 1, 'owner_id' => self::USER, 'time_zone' => 'America/Sao_Paulo']);
            DB::table('users')->insert(['id' => self::USER, 'user_type' => 'user', 'surname' => '', 'first_name' => 'Dono', 'last_name' => 'Modelo', 'username' => 'visreg_gestao', 'email' => 'visreg-gestao@example.test',
                'password' => Hash::make(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => self::BIZ, 'status' => 'active', 'allow_login' => 1]);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        \Tests\Support\EstoqueFixture::locationId(self::BIZ);
        \Tests\Support\EstoqueFixture::locationId(self::BIZ, ' 2');
        $papel = Role::firstOrCreate(['name' => 'Admin#' . self::BIZ, 'guard_name' => 'web'], ['business_id' => self::BIZ]);
        \App\User::findOrFail(self::USER)->assignRole($papel);
    }
}
