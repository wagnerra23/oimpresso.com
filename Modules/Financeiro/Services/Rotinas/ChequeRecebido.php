<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Cheque recebido, inclusive pré-datado: a conta segue em aberto até o depósito, com o vencimento na data do cheque (US-FIN-100). */
final class ChequeRecebido extends Rotina
{
    public function chave(): string
    {
        return 'cheques';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_receber.baixar'];
    }

    public function nome(): string
    {
        return 'Receber cheque';
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'titulo', 'rotulo' => 'Conta a receber', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeTitulos($biz, 'receber',
                fn ($q) => $q->whereNotIn('id', DB::table('fin_cheques')->where('business_id', $biz)->where('situacao', 'em_maos')->select('titulo_id')))],
            ['nome' => 'banco', 'rotulo' => 'Banco', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'numero', 'rotulo' => 'Número do cheque', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'emitente', 'rotulo' => 'Quem assinou', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'bom_para', 'rotulo' => 'Bom para', 'tipo' => 'data', 'obrigatorio' => true],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$t, $c] = $this->conta($biz, $d, $quem);

        return $this->quadro(['Conta', 'Cheque', 'Quem assinou', 'Bom para', 'Valor'], [[(string) $t->cliente_descricao, "{$c['banco']} {$c['numero']}", $c['emitente'], self::dia($c['bom_para']),
            self::reais(self::centavos($t->valor_aberto))]], [], ['A conta só é baixada no depósito.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$t, $c] = $this->conta($biz, $d, $quem);
        DB::table('fin_cheques')->insert($c + ['business_id' => $biz, 'titulo_id' => $t->id, 'valor' => $t->valor_aberto, 'situacao' => 'em_maos', 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
        $t->fill(['forma_pagamento' => 'cheque', 'vencimento' => $c['bom_para'], 'updated_by' => $quem->id])->save();

        return "Cheque {$c['numero']} guardado, bom para ".self::dia($c['bom_para']).'.';
    }

    /** @return array{0: \Modules\Financeiro\Models\Titulo, 1: array{banco: string, numero: string, emitente: string, bom_para: string}} */
    private function conta(int $biz, array $d, User $quem): array
    {
        $t = $this->abertos($biz, [$d['titulo'] ?? 0], 'receber')->first();
        $c = array_map(fn (string $campo) => mb_substr(trim((string) ($d[$campo] ?? '')), 0, 100), ['banco' => 'banco', 'numero' => 'numero', 'emitente' => 'emitente']);
        if (in_array('', $c, true)) {
            throw new \DomainException('Preencha banco, número e quem assinou.');
        }
        if (DB::table('fin_cheques')->where('business_id', $biz)->where('banco', $c['banco'])->where('numero', $c['numero'])->where('emitente', $c['emitente'])->exists()) {
            throw new \DomainException('Este cheque já está registrado.');
        }

        $bomPara = self::data($d, 'bom_para')->toDateString();
        self::semPerderAtraso([$t], $bomPara, $quem, 'Guardar um cheque para essa data');

        return [$t, $c + ['bom_para' => $bomPara]];
    }
}
