<?php

namespace Database\Seeders;

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Desenvolvimento\Ciclos;
use Modules\Forja\Services\Desenvolvimento\Contratos;
use Modules\Forja\Services\Desenvolvimento\Defeitos;
use Modules\Forja\Services\Desenvolvimento\Horas;
use Modules\Forja\Services\Desenvolvimento\Novidades;
use Modules\Forja\Services\Desenvolvimento\PessoasDaEquipe;
use Modules\Forja\Services\Desenvolvimento\TarefasDaEquipe;
use Modules\Forja\Services\Desenvolvimento\Versoes;
use Modules\VozDoCliente\Services\TriarChamado;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * O trabalho da equipe de desenvolvimento para e2e/desenvolvimento-telas.spec.ts: tarefas em várias situações,
 * um ciclo, duas versões, novidade, horas, defeito e um chamado da empresa fictícia 89, com prazo e plano.
 *
 * Só na lane e2e-gate, nunca em produção. A equipe entra na empresa que opera o sistema; as funções do cliente
 * ligam só para a 89 e nenhuma regra é ligada, para não mudar os outros testes. Nomes e valores inventados.
 */
class VisregDesenvolvimentoSeeder extends Seeder
{
    /** A empresa que relata. */
    public const CLIENTE = 89;

    /** Dona da equipe; a seguinte é quem faz; a terceira é quem relata, na 89. */
    public const USER = 89001;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture NAO roda em producao.');
        }
        $dona = DB::table('business')->where('id', self::CLIENTE)->value('name');
        if (! Schema::hasTable('forja_dev_versoes') || $dona === 'Papelaria Exemplo (fictícia)') {
            return;
        }
        if ($dona !== null) { // calado, o teste de tela abriria a empresa de outro
            throw new RuntimeException(static::class.': a empresa '.self::CLIENTE.' já é de outro seeder.');
        }
        DB::transaction($this->tudo(...)); // parou no meio, não fica nada
    }

    private function tudo(): void
    {
        foreach (Recursos::CATALOGO as $recurso => $r) {
            if ($r['grupo'] !== 'regra' && $recurso !== 'ia') { // a IA gasta: fica desligada
                Recursos::gravar($recurso, $r['grupo'] === 'cliente' ? [self::CLIENTE] : true);
            }
        }
        [$dona, $faz, $cliente] = $this->pessoas();
        $t = $this->tarefas($dona, $faz, $cliente);
        $this->cicloEVersoes($t, $dona);
        $this->horasEDefeito($t, $dona, $faz);
    }

    /** @return array{User, User, User} */
    private function pessoas(): array
    {
        $equipe = PessoasDaEquipe::empresa();
        DB::statement('SET FOREIGN_KEY_CHECKS = 0'); // empresa e dono apontam um para o outro
        try {
            DB::table('business')->insert(['id' => self::CLIENTE, 'name' => 'Papelaria Exemplo (fictícia)', 'currency_id' => DB::table('currencies')->min('id') ?: 1, 'owner_id' => self::USER + 2, 'time_zone' => 'America/Sao_Paulo']);
            foreach ([['Dora', $equipe], ['Beto', $equipe], ['Clara', self::CLIENTE]] as $k => [$nome, $empresa]) {
                DB::table('users')->insert(['id' => self::USER + $k, 'user_type' => 'user', 'surname' => '', 'first_name' => $nome, 'last_name' => 'Modelo', 'username' => 'visreg_dev_'.strtolower($nome), 'email' => "visreg-dev-{$k}@example.test",
                    'password' => Hash::make(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => $empresa, 'status' => 'active', 'allow_login' => 1]);
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        \Tests\Support\EstoqueFixture::locationId(self::CLIENTE);
        foreach (['superadmin', 'jana.mcp.usage.all'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $papel = static fn (string $nome, int $empresa): Role => Role::firstOrCreate(['name' => "{$nome}#{$empresa}", 'guard_name' => 'web'], ['business_id' => $empresa]);
        [$dona, $faz, $cliente] = array_map(User::findOrFail(...), [self::USER, self::USER + 1, self::USER + 2]);
        $dona->assignRole($papel('Dona do desenvolvimento', $equipe)->givePermissionTo('superadmin', 'jana.mcp.usage.all'));
        $faz->assignRole($papel('Desenvolvimento', $equipe)->givePermissionTo('jana.mcp.usage.all'));
        $cliente->assignRole($papel('Admin', self::CLIENTE));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PessoasDaEquipe::class)->gravar($dona->id, ['papeis' => ['fazer', 'decidir', 'publicar'], 'horas_semana' => 20]);
        app(PessoasDaEquipe::class)->gravar($faz->id, ['papeis' => ['fazer'], 'horas_semana' => 40, 'custo_hora' => 45]);

        return [$dona, $faz, $cliente];
    }

    /** @return array<int, string> */
    private function tarefas(User $dona, User $faz, User $cliente): array
    {
        $s = app(TarefasDaEquipe::class);
        $t = [];
        foreach ([
            ['Etiqueta com o peso do rolo', 'task', 'p1', 6, 'doing'], ['Cálculo do frete por região', 'task', 'p2', 10, 'review'],
            ['Trocar a biblioteca que gera o PDF', 'task', 'p3', 8, 'todo'], ['Lista de produtos com nome muito comprido quebrada em duas linhas no celular', 'bug', 'p1', 3, 'todo'],
        ] as $k => [$titulo, $tipo, $prioridade, $horas, $situacao]) {
            $t[$k] = $s->criar(['titulo' => $titulo, 'tipo' => $tipo, 'prioridade' => $prioridade, 'horas' => $horas, 'quem' => $k === 2 ? null : $faz->username, 'prazo' => today()->addDays(4 + $k)->toDateString()], $dona);
            foreach (['todo' => [], 'doing' => ['doing'], 'review' => ['doing', 'review']][$situacao] as $passo) {
                $s->mudar($t[$k], ['status' => $passo, 'como_testado' => 'Teste novo e uma venda de ponta a ponta.'], $dona);
            }
        }
        $s->mudar($t[0], ['titulo_publico' => 'Etiqueta mostra o peso', 'impacto' => 2, 'prazo_cliente' => today()->addDays(9)->toDateString()], $dona);
        $s->comentar($t[0], 'Falta conferir com a balança da loja.', $faz);

        $chamado = (int) DB::table('voz_sinais')->insertGetId(['business_id' => self::CLIENTE, 'user_id' => $cliente->id, 'autor_nome' => 'Clara Modelo', 'canal' => 'sistema', 'tipo' => 'problema',
            'texto' => 'O estoque da caixa de papel ficou errado depois da troca.', 'severidade' => 2, 'tela' => 'Estoque', 'status' => 'pending', 'hash_origem' => hash('sha256', 'visreg-dev'), 'created_at' => now()->subDays(2)]);
        $t[] = $pedido = app(TriarChamado::class)->aceitar($chamado, 'Acertar o estoque na troca', $dona);
        $s->mudar($pedido, ['gravidade' => 2, 'impacto' => 3, 'prazo_cliente' => today()->addDays(6)->toDateString(), 'titulo_publico' => 'Troca acerta o estoque'], $dona);

        return $t;
    }

    /** @param  array<int, string>  $t */
    private function cicloEVersoes(array $t, User $dona): void
    {
        $c = app(Ciclos::class);
        $c->escolher($c->abrir(['nome' => 'Trocas e etiquetas', 'de' => today()->subDays(4)->toDateString(), 'ate' => today()->addDays(10)->toDateString(), 'meta' => 'A loja troca e etiqueta sem ligar para o suporte', 'metas' => ['Troca acerta o estoque sozinha']], $dona), [$t[0], $t[1], $t[4]], true, $dona);

        $v = app(Versoes::class);
        $no_ar = $v->planejar(['produto' => 'online', 'numero' => '9.1'], $dona);
        $v->incluir($no_ar, [$t[1]], $dona);
        foreach (array_keys(Versoes::CONFERENCIA) as $i) {
            $v->conferir($no_ar, $i, true, $dona);
        }
        $v->publicar($no_ar, $dona);
        $proxima = $v->planejar(['produto' => 'online', 'numero' => '9.2', 'para' => today()->addDays(8)->toDateString()], $dona);
        $v->incluir($proxima, [$t[0], $t[4]], $dona);
        $v->conferir($proxima, 0, true, $dona);

        $n = app(Novidades::class);
        $n->publicar($n->salvar(null, ['titulo' => 'Frete por região', 'texto' => 'O orçamento já soma o frete da região do cliente.', 'versao_id' => $no_ar], $dona), $dona);
        $n->salvar(null, ['tipo' => 'manutencao', 'titulo' => 'Parada curta no domingo', 'texto' => 'O sistema para por alguns minutos.', 'inicio' => now()->addDays(3)->setTime(6, 0)->toDateTimeString(), 'fim' => now()->addDays(3)->setTime(6, 30)->toDateTimeString()], $dona);
    }

    /** @param  array<int, string>  $t */
    private function horasEDefeito(array $t, User $dona, User $faz): void
    {
        app(Contratos::class)->gravar(self::CLIENTE, ['minutos_mes' => 600, 'valor_mes' => 300], $dona);
        foreach ([[$t[4], 150, true], [$t[0], 95, false]] as [$tarefa, $minutos, $cobra]) {
            app(Horas::class)->lancar(['tarefa' => $tarefa, 'cliente' => self::CLIENTE, 'dia' => today()->toDateString(), 'minutos' => $minutos, 'cobra' => $cobra], $faz);
        }
        $amostra = ['exception' => 'App\\Exceptions\\EtiquetaSemMedida', 'local' => 'app/Etiquetas/Medida.php:42'];
        foreach ([['a', 'S1', 7, $amostra], ['b', 'S2', 3, ['exception' => 'ErrorException', 'local' => 'app/Frete/Regiao.php:18']]] as [$chave, $gravidade, $vezes, $a]) {
            DB::table('error_groups')->insert(['dedup_key' => "visreg-dev-{$chave}", 'severity' => $gravidade, 'audience' => 'construtor', 'count' => $vezes, 'status' => 'open', 'first_seen' => now()->subDays(3), 'last_seen' => now()->subHour(), 'sample_payload' => json_encode($a), 'created_at' => now(), 'updated_at' => now()]);
        }
        app(Defeitos::class)->virarTarefa(Defeitos::assinatura($amostra, ''), $faz->username, $dona);
    }
}
