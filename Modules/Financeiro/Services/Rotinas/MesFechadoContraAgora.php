<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/**
 * O que o mês fechado guardou contra o que ele mostra agora (US-FIN-105). Aviso do banco e rotina da noite passam pela
 * trava, porque dinheiro que entrou nunca é recusado: aqui o que chegou depois aparece marcado, e o guardado não muda.
 */
final class MesFechadoContraAgora extends ConsultaDoResultado
{
    public function chave(): string
    {
        return 'fechar_mes';
    }

    public function nome(): string
    {
        return 'Mês fechado: guardado e agora';
    }

    public function descricao(): string
    {
        return 'Os números de quando o mês foi fechado, e o que entrou nele depois.';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Mês fechado', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->subMonthNoOverflow()->format('Y-m')]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$mes] = self::mesInteiro($d);
        $f = DB::table('fin_meses_fechados')->where('business_id', $biz)->where('mes', $mes)->whereNotNull('numeros')->orderByDesc('id')->first(['numeros', 'created_at', 'reaberto_em']);
        if ($f === null) {
            throw new \DomainException('Este mês não tem números guardados. Eles são guardados quando o mês é fechado em Rotinas.');
        }
        $guardado = (array) json_decode((string) $f->numeros, true);
        $agora = self::linhas($biz, $mes);
        $linhas = [];
        foreach (array_keys($guardado + $agora) as $chave) {
            [$g, $a] = [(int) ($guardado[$chave]['centavos'] ?? 0), $agora[$chave]['centavos'] ?? 0];
            $linhas[] = [(string) ($guardado[$chave]['rotulo'] ?? $agora[$chave]['rotulo']), self::reais($g), self::reais($a), $g === $a ? '' : self::reais($a - $g)];
        }
        $depois = DB::table('fin_titulos')->where('business_id', $biz)->where('competencia_mes', $mes)->where('status', '!=', 'cancelado')->whereNull('deleted_at')->whereNull('titulo_pai_id')
            ->where('created_at', '>', $f->created_at)->orderBy('id')->limit(200)->get(['numero', 'tipo', 'cliente_descricao', 'valor_total', 'created_at']);
        foreach ($depois as $t) {
            $linhas[] = ["Entrou depois de fechado: {$t->numero} ".($t->cliente_descricao ?: ''), '', self::reais(self::centavos($t->valor_total) * ($t->tipo === 'receber' ? 1 : -1)), 'em '.self::dia($t->created_at)];
        }

        return $this->quadro(['Linha', 'Quando fechou', 'Agora', 'Diferença'], $linhas, [['Fechado em', self::dia($f->created_at)], ['Lançamentos depois de fechado', (string) $depois->count()]],
            $f->reaberto_em === null ? [] : ['Este mês foi reaberto em '.self::dia($f->reaberto_em).'.']);
    }
}
