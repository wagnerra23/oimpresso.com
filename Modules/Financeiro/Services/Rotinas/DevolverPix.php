<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Jobs\DevolverPixJob;

/** Devolve um Pix recebido, inteiro ou em parte (US-FIN-102). O pedido vai ao banco em fila; só depois do sim dele a conta reabre. */
final class DevolverPix extends Rotina
{
    public function chave(): string
    {
        return 'devolver_pix';
    }

    public function paraFazer(): array
    {
        return ['financeiro.titulo.aprovar'];
    }

    public function permissoes(): array
    {
        return ['financeiro.titulo.aprovar'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'cobranca', 'rotulo' => 'Pix recebido', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->pagos($biz)->orderByDesc('c.paga_em')->limit(300)->get()
                ->map(fn ($c) => ['id' => (int) $c->id, 'texto' => ($c->payer_name ?: $c->descricao ?: 'Sem nome').' · '.self::dia($c->paga_em).' · '.self::reais((int) $c->recebido)])->all()],
            ['nome' => 'valor', 'rotulo' => 'Valor a devolver', 'tipo' => 'valor', 'obrigatorio' => true],
            ['nome' => 'motivo', 'rotulo' => 'Motivo', 'tipo' => 'texto', 'obrigatorio' => true],
        ];
    }

    private function pagos(int $biz): \Illuminate\Database\Query\Builder
    {
        return DB::table('cobrancas as c')->where('c.business_id', $biz)->whereIn('c.tipo', ['pix_cob', 'pix_cobv', 'pix_recv'])->where('c.status', 'paga')->where('c.paga_em', '>=', now()->subDays(90))
            ->select('c.id', 'c.payer_name', 'c.descricao', 'c.paga_em')->selectRaw('COALESCE(c.valor_pago_centavos, c.valor_centavos) AS recebido');
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$c, $valor, $motivo, $ja] = $this->conta($biz, $d);

        return $this->quadro(['Quem pagou', 'Dia', 'Recebido', 'Já devolvido', 'Vai devolver', 'Motivo'], [[(string) ($c->payer_name ?: $c->descricao), self::dia($c->paga_em), self::reais((int) $c->recebido), self::reais($ja), self::reais($valor), $motivo]], [],
            ['O dinheiro sai da conta da empresa e volta para quem pagou. Não dá para desfazer.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$c, $valor, $motivo] = $this->conta($biz, $d);
        $id = DB::table('fin_devolucoes_pix')->insertGetId(['business_id' => $biz, 'cobranca_id' => $c->id, 'centavos' => $valor, 'motivo' => $motivo, 'situacao' => 'pedida', 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
        DevolverPixJob::dispatch($biz, (int) $id)->afterCommit();

        return 'Devolução de '.self::reais($valor).' pedida ao banco.';
    }

    /** @return array{0: object, 1: int, 2: string, 3: int} */
    private function conta(int $biz, array $d): array
    {
        $c = $this->pagos($biz)->where('c.id', (int) ($d['cobranca'] ?? 0))->lockForUpdate()->first() ?? throw new \DomainException('Escolha o Pix. Só os dos últimos 90 dias podem ser devolvidos.');
        $ja = (int) DB::table('fin_devolucoes_pix')->where('business_id', $biz)->where('cobranca_id', $c->id)->where('situacao', '!=', 'recusada')->sum('centavos');
        $valor = self::centavos($d['valor'] ?? 0);
        $motivo = mb_substr(trim((string) ($d['motivo'] ?? '')), 0, 140);
        if ($valor < 1 || $valor > (int) $c->recebido - $ja || $motivo === '') {
            throw new \DomainException('Escreva o motivo e um valor até '.self::reais((int) $c->recebido - $ja).'.');
        }

        return [$c, $valor, $motivo, $ja];
    }
}
