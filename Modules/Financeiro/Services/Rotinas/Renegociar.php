<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Collection;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\AgrupamentoDeTitulos;

/**
 * Renegociação: as contas em aberto de um cliente viram parcelas novas (US-FIN-100). Usa o agrupamento que já existe, então
 * a venda de cada conta é paga conforme as parcelas entram, e desfazer o agrupamento desfaz a renegociação. O acréscimo é
 * uma conta própria, que aparece no resultado como receita.
 */
final class Renegociar extends Rotina
{
    public function chave(): string
    {
        return 'renegociar';
    }

    public function paraFazer(): array
    {
        return ['financeiro.titulo.agrupar', 'financeiro.contas_receber.baixar'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'titulos', 'rotulo' => 'Contas em aberto', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeTitulos($biz, 'receber', fn ($q) => $q->whereNotNull('cliente_id'))],
            ['nome' => 'acrescimo', 'rotulo' => 'Juros e multa', 'tipo' => 'valor', 'padrao' => 0],
            ['nome' => 'parcelas', 'rotulo' => 'Parcelas', 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => 2],
            ['nome' => 'primeiro', 'rotulo' => 'Primeiro vencimento', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'plano', 'rotulo' => 'Onde entram os juros no resultado', 'tipo' => 'escolha', 'opcoes' => $this->opcoesDePlanos($biz, ['receita'])],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$titulos, $acrescimo, $valores, $datas] = $this->conta($biz, $d, $quem);
        $divida = $titulos->sum(fn (Titulo $t) => self::centavos($t->valor_aberto));

        return $this->quadro(['Parcela', 'Vencimento', 'Valor'],
            array_map(fn (int $i) => [($i + 1).' de '.count($valores), $datas[$i]->format('d/m/Y'), self::reais($valores[$i])], array_keys($valores)),
            [['Dívida de hoje', self::reais($divida)], ['Juros e multa', self::reais($acrescimo)], ['Novo total', self::reais($divida + $acrescimo)]],
            ['As '.$titulos->count().' conta(s) escolhida(s) dão lugar às parcelas. Boleto ou Pix já emitido delas precisa ser cancelado em Cobrança.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$titulos, $acrescimo, $valores, $datas] = $this->conta($biz, $d, $quem);
        $cliente = (int) $titulos->first()->cliente_id;
        $pessoa = (string) $titulos->first()->cliente_descricao;
        $ids = $titulos->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($acrescimo > 0) {
            $ids[] = (int) $this->lancar($biz, 'receber', $acrescimo, $pessoa, $datas[0]->toDateString(), $quem, ['cliente_id' => $cliente, 'competencia_mes' => now()->format('Y-m'),
                'plano_conta_id' => $this->planoDaEmpresa($biz, $d['plano'] ?? null), 'observacoes' => 'Juros e multa da renegociação',
                'origem_chave' => AgrupamentoDeTitulos::CHAVE_DO_ACRESCIMO.\Illuminate\Support\Str::uuid()])->id;
        }
        $grupo = app(AgrupamentoDeTitulos::class)->agrupar($biz, $ids, (int) $quem->id, $datas[0]->toDateString(), 1);
        $primeira = Titulo::query()->where('business_id', $biz)->findOrFail((int) $grupo['titulo_id']);
        $n = count($valores);
        $primeira->fill(['valor_total' => $valores[0] / 100, 'valor_aberto' => $valores[0] / 100, 'parcela_numero' => 1, 'parcela_total' => $n])->save();
        for ($i = 1; $i < $n; $i++) {
            $this->lancar($biz, 'receber', $valores[$i], $pessoa, $datas[$i]->toDateString(), $quem, ['cliente_id' => $cliente, 'titulo_pai_id' => $primeira->id,
                'origem_chave' => AgrupamentoDeTitulos::PREFIXO_CHAVE.$grupo['agrupamento_id'].':'.($i + 1), 'parcela_numero' => $i + 1, 'parcela_total' => $n,
                'plano_conta_id' => $primeira->plano_conta_id, 'categoria_id' => $primeira->categoria_id, 'observacoes' => "Renegociação {$grupo['numero']}"]);
        }

        return "Renegociação {$grupo['numero']} de {$pessoa}: {$n} parcela(s), ".self::reais(array_sum($valores)).'.';
    }

    /** @return array{0: Collection<int, Titulo>, 1: int, 2: list<int>, 3: list<\Carbon\CarbonImmutable>} */
    private function conta(int $biz, array $d, User $quem): array
    {
        $titulos = $this->abertos($biz, $d['titulos'] ?? [], 'receber');
        if ($titulos->pluck('cliente_id')->unique()->count() !== 1 || ! $titulos->first()->cliente_id) {
            throw new \DomainException('Escolha contas de um cliente só.');
        }
        $n = (int) ($d['parcelas'] ?? 0);
        if ($n < 1 || $n > 60) {
            throw new \DomainException('Escolha de 1 a 60 parcelas.');
        }
        $acrescimo = self::centavos($d['acrescimo'] ?? 0);
        if ($acrescimo < 0) {
            throw new \DomainException('O acréscimo não pode ser negativo.');
        }
        $primeiro = self::data($d, 'primeiro');
        if ($primeiro->lt(now()->startOfDay())) {
            throw new \DomainException('O primeiro vencimento precisa ser de hoje em diante.');
        }
        self::semPerderAtraso($titulos, $primeiro->toDateString(), $quem, 'Esta renegociação', $acrescimo);
        $total = $titulos->sum(fn (Titulo $t) => self::centavos($t->valor_aberto)) + $acrescimo;
        if ($total < $n) {
            throw new \DomainException('Parcelas demais para este valor.');
        }

        return [$titulos, $acrescimo, self::dividir($total, $n), array_map(fn (int $i) => $primeiro->addMonthsNoOverflow($i), range(0, $n - 1))];
    }
}
