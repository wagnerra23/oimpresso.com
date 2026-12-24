<?php

declare(strict_types=1);

namespace Tests\Support;

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;

/**
 * Oficina fictícia (empresa 98) para os testes por caso de uso: usuário, cliente, veículo, peça com
 * saldo e OS na etapa pedida. Tudo anda pelas rotas; o que for direto no banco é só o cadastro de apoio.
 */
final class OficinaFixture
{
    public int $biz;

    public int $cliente;

    public int $loc;

    public User $gerente;

    /** @var object{productId:int} */
    public object $peca;

    public function __construct(private $t)
    {
        $empresa = $t->seededTenant();
        $this->biz = (int) $empresa->id;
        (new OficinaAutoFsmSeeder())->runForBusiness($this->biz);

        $modulos = \Mockery::mock(ModuleUtil::class)->makePartial();
        $modulos->shouldReceive('isSubscribed')->andReturn(true);
        $modulos->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'oficina_auto_module');
        app()->instance(ModuleUtil::class, $modulos);

        $this->gerente = $t->usuarioComPermissoes(['superadmin'], $empresa);
        $this->cliente = $this->contato('Cliente Exemplo '.uniqid());
        $this->loc = EstoqueFixture::locationId($this->biz, '-OFX');
        $this->peca = EstoqueFixture::singleProduct($this->biz);
        EstoqueFixture::setStock($this->peca, 0, $this->loc, 10);
        $this->como($this->gerente);
    }

    public static function pronto(): bool
    {
        return EstoqueFixture::schemaReady() && Schema::hasTable('oficina_agendamentos') && Schema::hasTable('oficina_os_assinaturas');
    }

    public function ligar(string ...$recursos): self
    {
        app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class)->definir($this->biz, array_values($recursos));

        return $this;
    }

    public function ajustar(array $valores): void
    {
        app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class)->ajustar($this->biz, $valores);
    }

    /** Rota de função nova: `$f->fazer('post', $os, 'desconto', [...])`. */
    public function fazer(string $metodo, int $os, string $rota, array $dados = [])
    {
        return $this->t->{$metodo.'Json'}("/oficina-auto/ordens-servico/{$os}/{$rota}", $dados);
    }

    public function ficha(int $item): ?object
    {
        return DB::table('oficina_os_item_fichas')->where('item_id', $item)->first();
    }

    /** OS orçada (R$ 480,00) e levada até a etapa. @return array{0:int,1:array{peca:int,mao_obra:int}} */
    public function osOrcada(string $etapa, ?int $veiculo = null, array $extra = []): array
    {
        $os = $this->os($veiculo, $extra);
        $itens = $this->orcar($os);
        $this->ate($os, $etapa);

        return [$os, $itens];
    }

    /** Recebe a venda inteira. */
    public function receber(int $venda): void
    {
        $t = DB::table('transactions')->where('id', $venda)->first();
        DB::table('transaction_payments')->insert(['transaction_id' => $venda, 'business_id' => $this->biz, 'amount' => $t->final_total, 'method' => 'cash',
            'paid_on' => now(), 'created_by' => $this->gerente->id, 'payment_for' => $t->contact_id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transactions')->where('id', $venda)->update(['payment_status' => 'paid']);
    }

    public function como(?User $user): void
    {
        session()->flush();
        app('auth')->forgetGuards();
        if ($user !== null) {
            $this->t->actingAs($user);
        }
    }

    public function usuario(array $permissoes): User
    {
        return $this->t->usuarioComPermissoes($permissoes, \App\Business::find($this->biz));
    }

    public function contato(string $nome, ?int $biz = null): int
    {
        return (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz ?? $this->biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48900000000',
            'contact_id' => 'OFX'.uniqid(), 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function veiculo(?int $contato = null, array $extra = []): int
    {
        return (int) DB::table('vehicles')->insertGetId($extra + [
            'business_id' => $this->biz, 'contact_id' => $contato ?? $this->cliente, 'plate' => 'OFX'.random_int(1000, 9999),
            'vehicle_type' => 'automovel', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Abre a OS pela rota da tela Nova OS. */
    public function os(?int $veiculo = null, array $extra = []): int
    {
        $veiculo ??= $this->veiculo();
        $this->t->post('/oficina-auto/ordens-servico', $extra + [
            'vehicle_id' => $veiculo, 'contact_id' => $this->cliente, 'order_type' => 'mecanica', 'status' => 'aberta', 'notes' => 'Barulho no freio',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return (int) DB::table('service_orders')->where('business_id', $this->biz)->where('vehicle_id', $veiculo)->max('id');
    }

    /** Peça com estoque: 2 × 150,00 = 300,00. Mão de obra: 1,5 × 120,00 = 180,00. Total 480,00. */
    public function orcar(int $os): array
    {
        $rota = "/oficina-auto/ordens-servico/{$os}/items";
        $peca = (int) $this->t->postJson($rota, ['tipo' => 'peca', 'descricao' => 'Pastilha de freio', 'quantidade' => 2,
            'valor_unitario' => 150, 'product_id' => $this->peca->productId])->assertCreated()->json('id');
        $mo = (int) $this->t->postJson($rota, ['tipo' => 'mao_obra', 'descricao' => 'Troca das pastilhas', 'quantidade' => 1.5,
            'valor_unitario' => 120])->assertCreated()->json('id');

        return ['peca' => $peca, 'mao_obra' => $mo];
    }

    public function acao(int $os, string $acao, bool $liberar = true)
    {
        return $this->t->postJson("/oficina-auto/service-orders/{$os}/fsm/execute", ['action_key' => $acao, 'override' => $liberar]);
    }

    /** Leva a OS até a etapa, com a liberação do gerente nas conferências. */
    public function ate(int $os, string $etapa): void
    {
        $caminho = ['em_diagnostico' => 'iniciar_diagnostico', 'aguardando_aprovacao' => 'enviar_orcamento', 'aguardando_pecas' => 'aprovar_pedir_pecas',
            'em_execucao' => 'pecas_chegaram', 'pronto_retirada' => 'concluir_servico', 'entregue' => 'entregar'];
        foreach ($caminho as $chegada => $acao) {
            $this->acao($os, $acao)->assertOk()->assertJsonPath('to_stage.key', $chegada);
            if ($chegada === $etapa) {
                return;
            }
        }
    }

    public function etapa(int $os): string
    {
        return (string) DB::table('service_orders as o')->join('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')->where('o.id', $os)->value('s.key');
    }

    public function linha(int $os): object
    {
        return DB::table('service_orders')->where('id', $os)->sole();
    }

    public function venda(int $os): ?object
    {
        return DB::table('transactions')->where('business_id', $this->biz)->where('os_ref', "SO-{$os}")->first();
    }

    public function saldo(): float
    {
        return EstoqueFixture::currentStock($this->peca, 0, $this->loc);
    }
}
