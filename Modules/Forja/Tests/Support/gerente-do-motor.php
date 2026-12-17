<?php

declare(strict_types=1);

/**
 * Cenário compartilhado pelos testes do gerente do motor (US-FORJA-014, onda B):
 * `MotorGerenteTarefasTest` (tarefas do gerente) e `MotorGerenteRotinasTest` (lembretes,
 * rotinas e vigias). Os dois rodam na lane sqlite; `function_exists` porque numa rodada com os
 * dois arquivos o `require_once` de cada um passa pelo mesmo nome global.
 *
 * Duas empresas (1 e 2, nunca a 4, que é produção). Donos: usuário 7 na empresa 1 e 8 na 2
 * (dublê de DonoDaEmpresa: a lane sqlite não tem as tabelas de papéis). Tabelas do motor pelas
 * migrations do motor; tabelas de origem (títulos, contatos, produtos) sintéticas, só com as
 * colunas lidas. O canal de WhatsApp é falso: nenhuma mensagem sai.
 */

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;

if (! function_exists('gerenteMigrations')) {
    /** @return list<object> */
    function gerenteMigrations(): array
    {
        $dir = base_path('Modules/Forja/Database/Migrations/');

        return array_map(static fn (string $arq): object => require $dir.$arq, [
            '2026_12_12_100000_create_forja_motor_tables.php',
            '2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
            '2026_12_12_300000_motor_fase3_execucao.php',
            '2026_12_12_310000_motor_fase3_pesos_globais_e_relatorio.php',
            '2026_12_12_320000_motor_fase3_conversa.php',
            '2026_12_12_330000_motor_fase4_regras_do_dono.php',
            '2026_12_12_400000_motor_fase4_conferencia.php',
            '2026_12_12_510000_motor_fase4_aviso_dono_celular.php',
            '2026_12_12_600000_motor_avisos_whatsapp_do_dono.php',
            '2026_12_13_200000_create_forja_motor_gerente_tables.php',
            '2026_12_17_100000_create_forja_motor_artefato_versoes_table.php',
        ]);
    }

    /** Tabelas de origem que o gerente lê. */
    function gerenteTabelasDeOrigem(): array
    {
        return ['business', 'fin_titulo_baixas', 'fin_titulos', 'contacts', 'transactions', 'variation_location_details', 'variations', 'products'];
    }

    function gerenteDerrubar(): void
    {
        foreach (array_reverse(gerenteMigrations()) as $m) {
            $m->down();
        }
        foreach (gerenteTabelasDeOrigem() as $t) {
            Schema::dropIfExists($t);
        }
    }

    function gerenteMontar(): void
    {
        gerenteDerrubar();
        foreach (gerenteMigrations() as $m) {
            $m->up();
        }
        Schema::create('business', function ($t) {
            $t->increments('id');
            $t->string('name');
            $t->unsignedInteger('owner_id')->nullable();
            $t->string('time_zone')->nullable();
        });
        Schema::create('contacts', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('type')->default('customer');
            $t->string('name');
            $t->string('mobile')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
        Schema::create('fin_titulos', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('numero', 20)->nullable();
            $t->string('tipo');
            $t->string('status');
            $t->unsignedInteger('cliente_id')->nullable();
            $t->string('cliente_descricao')->nullable();
            $t->decimal('valor_total', 14, 2)->default(0);
            $t->decimal('valor_aberto', 14, 2)->default(0);
            $t->date('emissao')->nullable();
            $t->date('vencimento');
            $t->string('origem')->default('manual');
            $t->unsignedInteger('origem_id')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
        Schema::create('fin_titulo_baixas', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('titulo_id');
            $t->decimal('valor_baixa', 14, 2);
            $t->date('data_baixa');
            $t->unsignedBigInteger('estorno_de_id')->nullable();
        });
        Schema::create('transactions', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->dateTime('transaction_date');
        });
        Schema::create('products', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('business_id');
            $t->string('name');
            $t->boolean('enable_stock')->default(true);
            $t->boolean('is_inactive')->default(false);
            $t->decimal('alert_quantity', 14, 4)->nullable();
        });
        Schema::create('variations', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('product_id');
            $t->string('name')->default('DUMMY');
            $t->string('sub_sku')->nullable();
            $t->decimal('default_sell_price', 14, 2)->default(0);
        });
        Schema::create('variation_location_details', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('product_id');
            $t->unsignedInteger('variation_id');
            $t->unsignedInteger('location_id')->default(1);
            $t->decimal('qty_available', 14, 4)->default(0);
        });
        DB::table('business')->insert([
            ['id' => 1, 'name' => 'Empresa Um', 'owner_id' => 7, 'time_zone' => 'America/Sao_Paulo'],
            ['id' => 2, 'name' => 'Empresa Dois', 'owner_id' => 8, 'time_zone' => 'America/Sao_Paulo'],
        ]);

        app()->instance(DonoDaEmpresa::class, gerenteDonos());
        app()->instance(OsAtrasadaBloqueio::class, new class extends OsAtrasadaBloqueio {
            public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
            {
                return [];
            }
        });
    }

    /** Dono da empresa 1 = usuário 7; da empresa 2 = usuário 8. */
    function gerenteDonos(): DonoDaEmpresa
    {
        return new class extends DonoDaEmpresa {
            public function confere(int $businessId, int $userId): bool
            {
                return ([1 => 7, 2 => 8][$businessId] ?? null) === $userId;
            }

            public function doNegocio(int $businessId): ?int
            {
                return [1 => 7, 2 => 8][$businessId] ?? null;
            }
        };
    }

    /** Canal falso de WhatsApp: guarda o que seria mandado. */
    function gerenteCanal(): object
    {
        return new class implements AvisaUsuarioWhatsapp {
            /** @var list<array{business_id: int, user_id: int, texto: string}> */
            public array $chamadas = [];

            public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
            {
                $this->chamadas[] = ['business_id' => $businessId, 'user_id' => $userId, 'texto' => $texto];

                return ['enviado' => true, 'motivo' => null];
            }
        };
    }

    /** Cliente com celular (a conferência não segura a cobrança de quem tem celular). */
    function gerenteCliente(int $biz, string $nome): int
    {
        return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48988887777']);
    }

    /** Título a receber vencido há `$dias` dias, contados de `$hoje`. */
    function gerenteTitulo(int $biz, int $cliente, float $valor, int $dias, string $hoje): int
    {
        $venc = CarbonImmutable::parse($hoje)->subDays($dias)->toDateString();
        $id = (int) DB::table('fin_titulos')->insertGetId([
            'business_id' => $biz, 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => $cliente,
            'valor_total' => $valor, 'valor_aberto' => $valor,
            'emissao' => CarbonImmutable::parse($venc)->subDays(30)->toDateString(), 'vencimento' => $venc,
        ]);
        DB::table('fin_titulos')->where('id', $id)->update(['numero' => 'R-'.$id]);

        return $id;
    }

    /** Produto com estoque controlado e saldo num local. @return array{produto: int, vld: int} */
    function gerenteProduto(int $biz, string $nome, float $saldo, float $minimo = 0): array
    {
        $p = (int) DB::table('products')->insertGetId(['business_id' => $biz, 'name' => $nome, 'enable_stock' => 1, 'is_inactive' => 0, 'alert_quantity' => $minimo > 0 ? $minimo : null]);
        $v = (int) DB::table('variations')->insertGetId(['product_id' => $p, 'name' => 'DUMMY', 'default_sell_price' => 10]);
        $vld = (int) DB::table('variation_location_details')->insertGetId(['product_id' => $p, 'variation_id' => $v, 'location_id' => 1, 'qty_available' => $saldo]);

        return ['produto' => $p, 'vld' => $vld];
    }

    function gerenteSaldo(int $vld, float $saldo): void
    {
        DB::table('variation_location_details')->where('id', $vld)->update(['qty_available' => $saldo]);
    }

    /** @param  array<string, mixed>  $extra */
    function gerenteCartao(int $biz, string $acao, string $titulo, array $extra = []): Tarefa
    {
        return Tarefa::query()->create(array_merge([
            'business_id'  => $biz,
            'ciclo_data'   => '2026-12-14',
            'objetivo'     => $acao === 'repor_estoque' ? 'entrega' : 'caixa',
            'acao_tipo'    => $acao,
            'acao_chave'   => $acao,
            'chave'        => 'teste:'.md5($titulo),
            'titulo'       => $titulo,
            'explicacao'   => [],
            'rs_em_jogo'   => 100,
            'chance'       => 0.5,
            'urgencia'     => 1.0,
            'minutos_dono' => 3,
            'risco'        => 0.1,
            'pontuacao'    => 15.0,
            'grupo'        => Tarefa::GRUPO_TRATADO,
            'aviso'        => 'lista',
            'status'       => Tarefa::PROPOSTA,
        ], $extra));
    }

    /** Usuário falso para o controller: dono (papel Admin#) ou não. */
    function gerenteUsuario(int $id, bool $dono): object
    {
        return new class($id, $dono)
        {
            public function __construct(public int $id, private bool $dono) {}

            public function hasRole(string $papel): bool
            {
                return $this->dono && str_starts_with($papel, 'Admin#');
            }

            public function can(string $habilidade): bool
            {
                return false;
            }
        };
    }

    /** @param  array<string, mixed>  $dados */
    function gerenteRequest(int $biz, object $usuario, array $dados = []): Request
    {
        $req = Request::create('/forja/motor', 'POST', $dados);
        $sessao = app('session')->driver();
        $sessao->put('user.business_id', $biz);
        $req->setLaravelSession($sessao);
        $req->setUserResolver(fn () => $usuario);

        return $req;
    }
}
