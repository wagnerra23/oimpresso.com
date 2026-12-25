<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;

/** Sinais que pedem uma segunda olhada antes de pagar (US-FIN-101). Sinal não é acusação: a tela diz o que viu e a pessoa decide. */
final class IndiciosDeFraude extends Consulta
{
    public function chave(): string
    {
        return 'indicios';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'dias', 'rotulo' => 'Contas a pagar que vencem nos próximos dias', 'tipo' => 'numero', 'padrao' => 15, 'obrigatorio' => true]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $dias = (int) ($d['dias'] ?? 0);
        if ($dias < 0 || $dias > 366) {
            throw new \DomainException('Use de 0 a 366 dias.');
        }
        $limite = self::centavos(app(RecursosDoFinanceiro::class)->opcoes($biz, 'alcada')['limite'] ?? 0);
        $abertas = DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', 'pagar')->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at')->where('vencimento', '<=', now()->addDays($dias)->toDateString())
            ->orderByDesc('valor_aberto')->limit(500)->get(['id', 'numero', 'cliente_id', 'cliente_descricao', 'valor_aberto', 'valor_total', 'vencimento', 'origem', 'created_at']);
        $linhas = [];
        foreach ($abertas as $t) {
            $valor = self::centavos($t->valor_aberto);
            $mesma = fn () => DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', 'pagar')->where('id', '!=', $t->id)->whereNull('deleted_at')
                ->where(fn ($q) => $t->cliente_id ? $q->where('cliente_id', $t->cliente_id) : $q->where('cliente_descricao', $t->cliente_descricao));
            $criada = \Carbon\CarbonImmutable::parse($t->created_at);
            $sinais = array_filter([
                ! $mesma()->where('status', 'quitado')->exists() ? 'primeiro pagamento a esta pessoa' : null,
                $mesma()->where('status', '!=', 'cancelado')->whereRaw('ROUND(valor_total * 100) = ?', [self::centavos($t->valor_total)])->whereBetween('vencimento', [\Carbon\CarbonImmutable::parse($t->vencimento)->subDays(10)->toDateString(),
                    \Carbon\CarbonImmutable::parse($t->vencimento)->addDays(10)->toDateString()])->exists() ? 'outra conta igual em datas próximas' : null,
                $t->origem === 'manual' && $valor >= 100000 && $valor % 10000 === 0 ? 'valor redondo lançado à mão' : null,
                $criada->isWeekend() || $criada->hour < 6 || $criada->hour >= 22 ? 'lançada fora de hora' : null,
                $limite > 0 && $valor < $limite && $valor >= $limite * 0.95 ? 'logo abaixo do limite de aprovação' : null,
                DB::table('fin_dados_bancarios')->where('business_id', $biz)->where('contato_id', (int) $t->cliente_id)->where('updated_at', '>=', now()->subDays(15))->exists() ? 'dados bancários trocados há pouco' : null,
            ]);
            if ($sinais !== []) {
                $linhas[] = [(string) $t->cliente_descricao, (string) $t->numero, self::dia($t->vencimento), self::reais($valor), ucfirst(implode('; ', $sinais)), (string) count($sinais)];
            }
        }
        usort($linhas, fn (array $a, array $b) => (int) $b[5] <=> (int) $a[5]);

        return $this->quadro(['Pessoa', 'Conta', 'Vence em', 'Valor', 'O que conferir', 'Sinais'], $linhas, [['Contas olhadas', (string) $abertas->count()], ['Com algum sinal', (string) count($linhas)]],
            ['São sinais para conferir, não prova de erro. Confirme pelo telefone que você já tem, não pelo que veio no boleto.']);
    }
}
