<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Mockery;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\CobrancaStatus;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;

/**
 * Banco simulado: emite Pix e boleto sem sair da máquina e "paga" quando o teste manda. Só o banco é dublê: a cobrança,
 * a reconciliação do aviso e os listeners são os de verdade.
 */
final class BancoDePix
{
    /** @var array<int, true> cobranças que o cliente pagou no banco */
    public array $pagas = [];

    /** @var list<EmitirCobrancaInput> */
    public array $emitidas = [];

    /** Liga a conta de cobrança da empresa e põe o dublê no lugar do gateway. */
    public static function ligar(int $biz, int $userId): self
    {
        $cred = (int) DB::table('payment_gateway_credentials')->insertGetId(['business_id' => $biz, 'gateway_key' => 'inter', 'ambiente' => 'sandbox', 'ativo' => true,
            'nome_display' => 'Banco simulado', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $biz, 'name' => 'Conta simulada', 'account_number' => 'SIM-'.uniqid(), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fin_contas_bancarias')->insert(['business_id' => $biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112',
            'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
            'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $cred, 'created_at' => now(), 'updated_at' => now()]);
        $banco = new self;
        $m = Mockery::mock(PaymentGatewayContract::class);
        $m->shouldReceive('for')->andReturnSelf();
        $m->shouldReceive('emitirPix')->andReturnUsing(fn (EmitirCobrancaInput $i, string $tipo = 'cob') => $banco->emitir($i, 'pix_'.$tipo, $cred));
        $m->shouldReceive('emitirBoleto')->andReturnUsing(fn (EmitirCobrancaInput $i) => $banco->emitir($i, 'boleto', $cred));
        $m->shouldReceive('consultar')->andReturnUsing(fn (object $c) => isset($banco->pagas[(int) $c->id])
            ? new CobrancaStatus('paga', new \DateTimeImmutable, (int) $c->valor_centavos, 'pix') : new CobrancaStatus('emitida'));
        $m->shouldReceive('cancelar')->andReturnUsing(fn (object $c) => DB::table('cobrancas')->where('id', $c->id)->update(['status' => 'cancelada']));
        app()->instance(PaymentGatewayContract::class, $m);

        return $banco;
    }

    private function emitir(EmitirCobrancaInput $i, string $tipo, int $cred): CobrancaEmitidaResult
    {
        $this->emitidas[] = $i;
        $emv = '00020126-SIMULADO-'.$i->valorCentavos;
        $id = (int) DB::table('cobrancas')->insertGetId(['business_id' => $i->businessId, 'payment_gateway_credential_id' => $cred, 'gateway_external_id' => 'sim-'.uniqid(), 'tipo' => $tipo, 'status' => 'emitida',
            'valor_centavos' => $i->valorCentavos, 'vencimento' => $i->vencimento->format('Y-m-d'), 'contact_id' => $i->contactId ?: null, 'descricao' => $i->descricao, 'idempotency_key' => $i->idempotencyKey,
            'origem_type' => $i->origemType, 'origem_id' => $i->origemId, 'pix_emv' => $tipo === 'boleto' ? null : $emv, 'linha_digitavel' => $tipo === 'boleto' ? '00190.00009 01234.567890' : null,
            'created_at' => now(), 'updated_at' => now()]);

        return new CobrancaEmitidaResult($id, 'sim-'.$id, $tipo, new \DateTimeImmutable, linhaDigitavel: $tipo === 'boleto' ? '00190.00009 01234.567890' : null, pixEmv: $tipo === 'boleto' ? null : $emv);
    }

    /** O aviso do banco: a mesma reconciliação do webhook. */
    public static function avisar(int $biz, int $cobrancaId, ?int $centavos = null): bool
    {
        $c = Cobranca::withoutGlobalScopes()->where('business_id', $biz)->findOrFail($cobrancaId);

        return app(ReconciliarCobrancaService::class)->marcarPaga($c, $biz, $centavos ?? (int) $c->getAttribute('valor_centavos'), new \DateTimeImmutable);
    }
}
