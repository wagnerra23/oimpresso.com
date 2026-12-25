<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Conta que emite o boleto quando a da vez recusa (US-FIN-102). A troca acontece em `EmissaoDeBoletoDoTitulo`. */
final class BancoDeReserva extends Regra
{
    public function chave(): string
    {
        return 'banco_reserva';
    }

    public function campos(int $biz): array
    {
        $prontas = DB::table('fin_contas_bancarias')->where('business_id', $biz)->where('ativo_para_boleto', true)->whereNull('deleted_at')->pluck('id')->flip();

        return [['nome' => 'conta', 'rotulo' => 'Conta de reserva', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => $this->atual($biz)['conta'] ?? null,
            'opcoes' => array_values(array_filter($this->opcoesDeContas($biz), fn (array $c) => $prontas->has($c['id']))),
            'dica' => 'Se o banco não responder, o boleto não troca de conta: ele pode ter saído, e o cliente ficaria com dois.']];
    }

    protected function regra(int $biz, array $d): array
    {
        $conta = $this->contaDaEmpresa($biz, $d['conta'] ?? 0);

        return DB::table('fin_contas_bancarias')->where('id', $conta)->where('ativo_para_boleto', true)->exists() ? ['conta' => $conta] : throw new \DomainException('Esta conta não está ativa para boleto.');
    }

    protected function dizer(array $r): array
    {
        return [['Conta de reserva', (string) DB::table('fin_contas_bancarias as c')->join('accounts as a', 'a.id', '=', 'c.account_id')->where('c.id', $r['conta'])->value('a.name')]];
    }
}
