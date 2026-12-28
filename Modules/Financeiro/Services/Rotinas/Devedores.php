<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Quem deve, quanto e há quantos dias, com o índice de atraso, por pessoa, loja, vendedor ou cobrador (US-FIN-101). */
final class Devedores extends Consulta
{
    private const POR = ['pessoa' => 'Pessoa', 'loja' => 'Loja', 'vendedor' => 'Vendedor', 'cobrador' => 'Cobrador'];

    public function chave(): string
    {
        return 'devedores';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'por', 'rotulo' => 'Agrupar por', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 'pessoa',
            'opcoes' => collect(self::POR)->map(fn ($t, $id) => ['id' => $id, 'texto' => $t])->values()->all()]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $por = (string) ($d['por'] ?? '');
        isset(self::POR[$por]) || throw new \DomainException('Escolha como agrupar.');
        $hoje = now()->toDateString();
        $grupo = match ($por) {
            'pessoa' => "COALESCE(CONCAT('c', t.cliente_id), t.cliente_descricao, 'Sem nome')",
            'loja' => 'COALESCE(l.id, 0)',
            'vendedor' => 'COALESCE(u.id, 0)',
            'cobrador' => 'COALESCE(cu.id, 0)',
        };
        $pessoa = fn (string $u, string $sem) => "MAX(COALESCE(NULLIF(TRIM(CONCAT(COALESCE({$u}.first_name, ''), ' ', COALESCE({$u}.last_name, ''))), ''), '{$sem}'))";
        $rotulo = match ($por) {
            'pessoa' => "MAX(COALESCE(t.cliente_descricao, 'Sem nome'))",
            'loja' => "MAX(COALESCE(l.name, 'Sem loja'))",
            'vendedor' => $pessoa('u', 'Sem vendedor'),
            'cobrador' => $pessoa('cu', 'Sem cobrador'),
        };
        $linhas = DB::table('fin_titulos as t')
            // A parcela e o pedaço pago em partes guardam a venda no pai.
            ->leftJoin('fin_titulos as pai', fn ($j) => $j->on('pai.id', '=', 't.titulo_pai_id')->on('pai.business_id', '=', 't.business_id'))
            ->leftJoin('transactions as v', fn ($j) => $j->on('v.id', '=', DB::raw("IF(t.origem = 'venda', t.origem_id, IF(pai.origem = 'venda', pai.origem_id, NULL))"))->on('v.business_id', '=', 't.business_id'))
            ->leftJoin('business_locations as l', 'l.id', '=', 'v.location_id')->leftJoin('users as u', 'u.id', '=', 'v.commission_agent')
            ->leftJoin('fin_cobradores as k', fn ($j) => $j->on('k.cliente_id', '=', 't.cliente_id')->on('k.business_id', '=', 't.business_id'))->leftJoin('users as cu', 'cu.id', '=', 'k.user_id')
            ->where('t.business_id', $biz)->where('t.tipo', 'receber')->whereIn('t.status', ['aberto', 'parcial'])->whereNull('t.deleted_at')->where('t.valor_aberto', '>=', 0.01)
            ->groupByRaw($grupo)
            ->selectRaw("{$grupo} AS quem, {$rotulo} AS nome, SUM(t.valor_aberto) AS aberto, SUM(IF(t.vencimento < ?, t.valor_aberto, 0)) AS vencido, SUM(t.vencimento < ?) AS contas, MAX(DATEDIFF(?, t.vencimento)) AS dias", [$hoje, $hoje, $hoje])
            ->get()->sortByDesc(fn ($l) => (float) $l->vencido)->values();
        $aberto = $linhas->sum(fn ($l) => self::centavos($l->aberto));
        $vencido = $linhas->sum(fn ($l) => self::centavos($l->vencido));
        $pct = fn (int $v, int $a) => ($a > 0 ? number_format($v / $a * 100, 1, ',', '.') : '0,0').'%';
        $extra = $por === 'cobrador' ? $this->metas($biz) : null;

        return $this->quadro([self::POR[$por], 'Vencido', 'Contas vencidas', 'Maior atraso', 'Em aberto', 'Índice de atraso', ...($extra === null ? [] : ['Recebido no mês', 'Meta'])],
            $linhas->map(fn ($l) => [(string) $l->nome, self::reais(self::centavos($l->vencido)), (string) $l->contas, $l->dias > 0 ? $l->dias.($l->dias == 1 ? ' dia' : ' dias') : 'Em dia',
                self::reais(self::centavos($l->aberto)), $pct(self::centavos($l->vencido), self::centavos($l->aberto)), ...($extra === null ? [] : ($extra[(int) $l->quem] ?? ['R$ 0,00', 'Sem meta']))])->all(),
            [['Total vencido', self::reais($vencido)], ['Total em aberto', self::reais($aberto)], ['Índice de atraso', $pct($vencido, $aberto)]]);
    }

    /** @return array<int, array{0: string, 1: string}> cobrador => recebido no mês dos clientes dele, e a meta */
    private function metas(int $biz): array
    {
        $recebido = $this->dinheiro($biz, now()->startOfMonth()->toDateString(), now()->toDateString())->where('t.tipo', 'receber')
            ->join('fin_cobradores as k', fn ($j) => $j->on('k.cliente_id', '=', 't.cliente_id')->on('k.business_id', '=', 't.business_id'))
            ->groupBy('k.user_id')->selectRaw('k.user_id, '.self::DINHEIRO.' AS soma')->pluck('soma', 'user_id');

        return DB::table('fin_cobradores as k')->where('k.business_id', $biz)->groupBy('k.user_id')->selectRaw('k.user_id, MAX(k.meta) AS meta')->get()
            ->mapWithKeys(function ($k) use ($recebido) {
                $r = self::centavos($recebido[$k->user_id] ?? 0);
                $m = self::centavos($k->meta);

                return [(int) $k->user_id => [self::reais($r), $m > 0 ? self::reais($m).' ('.number_format($r / $m * 100, 0, ',', '.').'%)' : 'Sem meta']];
            })->all();
    }
}
