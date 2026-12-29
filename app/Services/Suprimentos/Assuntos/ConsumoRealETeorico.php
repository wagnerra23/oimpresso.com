<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Estoque\ConsumoDaReceita;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Para onde foi a carne: o que saiu entre duas contagens contra o que as fichas e as ordens pediam (US-ESTOQUE-051). */
final class ConsumoRealETeorico extends Assunto
{
    private const SITUACOES = [
        'falta' => ['Falta explicar', 'destructive'],
        'sobra' => ['Sobrou', 'warning'],
        'bate' => ['Bate', 'success'],
        'sem_ficha' => ['Falta ficha de prato', 'warning'],
        'datas' => ['Confira as datas', 'warning'],
        'sem_contagem' => ['Faltam contagens', 'warning'],
    ];

    /** @var array{insumos: \Illuminate\Support\Collection<int, array<string, mixed>>, pratos: \Illuminate\Support\Collection<int, \stdClass>}|null lista e números usam a mesma leitura */
    private ?array $lido = null;

    public function __construct(private readonly ConsumoDaReceita $consumo) {}

    public function regra(): string
    {
        return 'consumo_da_receita';
    }

    public function titulo(): string
    {
        return 'Consumo da receita';
    }

    public function explica(): string
    {
        return 'O que saiu entre a primeira e a última contagem do período contra o que as fichas e as ordens pediam. Antes de cobrar a falta, revise a ficha do prato: ficha antiga acusa falta que não existe.';
    }

    public function permissaoDeVer(): string
    {
        return 'stock_report.view';
    }

    public function permissaoDeMudar(): string
    {
        return 'product.update';
    }

    public function filtros(): array
    {
        return ['de' => ['rotulo' => 'De', 'inicial' => now()->subDays(30)->toDateString()], 'ate' => ['rotulo' => 'Até', 'inicial' => now()->toDateString()]];
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'local' => ['Filial', 'texto'], 'situacao' => ['Situação', 'selo'], 'abertura' => ['Contado no começo', 'qtd'], 'entrou' => ['Entrou', 'qtd'], 'fechamento' => ['Contado no fim', 'qtd'],
            'saiu' => ['Saiu de fato', 'qtd'], 'ficha' => ['Vendido pela ficha', 'qtd'], 'ordens' => ['Usado nas ordens', 'qtd'], 'perda' => ['Perda lançada', 'qtd'], 'sem_explicacao' => ['Sem explicação', 'qtd'], 'valor' => ['Valor', 'custo']];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'dispensar' => ['rotulo' => 'Não leva insumo', 'confirma' => 'Use para taxa, serviço ou adicional que não gasta nada do estoque. O relatório para de pedir a ficha dele.'],
            'pedir_ficha' => ['rotulo' => 'Leva insumo', 'confirma' => 'O relatório volta a pedir a ficha dele.'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        ['insumos' => $insumos, 'pratos' => $pratos] = $this->ler($c);
        $locais = DB::table('business_locations')->where('business_id', $c->empresa)->pluck('name', 'id');
        $ordem = array_flip(['falta', 'sem_ficha', 'datas', 'sem_contagem', 'sobra', 'bate']);
        $semFicha = fn (bool $dispensado) => $pratos->where('dispensado', $dispensado)->map(fn (\stdClass $p) => ['id' => "ficha-{$p->location_id}-{$p->variation_id}", 'produto' => $p->produto.' ('.Listas::br($p->vendidos).' vendidos)',
            'local' => $locais[$p->location_id] ?? '', 'situacao' => $dispensado ? ['Não leva insumo', 'neutral'] : ['Sem ficha', 'warning'], 'acoes' => [$dispensado ? 'pedir_ficha' : 'dispensar']])->values();

        return $semFicha(false)
            ->concat($insumos->sort(fn ($a, $b) => [$ordem[$a['situacao']], 0 - (float) $a['valor'], $a['produto']] <=> [$ordem[$b['situacao']], 0 - (float) $b['valor'], $b['produto']])
                ->map(fn (array $i) => ['id' => "{$i['location_id']}-{$i['variation_id']}", 'local' => $locais[$i['location_id']] ?? '', 'situacao' => self::SITUACOES[$i['situacao']],
                    'produto' => $i['produto'].($i['unidade'] ? " ({$i['unidade']})" : '')] + $i)->values())
            ->concat($semFicha(true));
    }

    public function numeros(Contexto $c): array
    {
        ['insumos' => $insumos, 'pratos' => $pratos] = $this->ler($c);
        $falta = $insumos->where('situacao', 'falta');
        $pendentes = $pratos->where('dispensado', false)->pluck('variation_id')->unique()->count();
        $semContagem = $insumos->where('situacao', 'sem_contagem')->count();

        return [
            ['rotulo' => 'Valor sem explicação', 'valor' => round((float) $falta->sum('valor'), 2), 'tipo' => 'custo', 'nota' => 'Pelo custo de compra do cadastro'],
            ['rotulo' => 'Produtos com falta', 'valor' => $falta->count(), 'tipo' => 'qtd'],
            ['rotulo' => 'Vendidos sem ficha', 'valor' => $pendentes, 'tipo' => 'qtd'] + ($pendentes > 0 ? ['nota' => 'Monte a ficha ou marque que não leva insumo. Até lá, a falta da filial não é acusada.'] : []),
            ['rotulo' => 'Sem as duas contagens', 'valor' => $semContagem, 'tipo' => 'qtd'] + ($semContagem > 0 ? ['nota' => 'Conte na abertura e no fechamento do período'] : []),
        ];
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $variacao = preg_match('/^ficha-\d+-(\d+)$/', $id, $m) === 1 ? (int) $m[1] : 0;
        if (! DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $c->empresa)->where('p.enable_stock', 0)->where('v.id', $variacao)->exists()) {
            $this->recusar('Este produto não existe mais. Atualize a tela.');
        }
        if ($acao === 'dispensar') {
            DB::table('estoque_sem_insumo')->insertOrIgnore(['business_id' => $c->empresa, 'variation_id' => $variacao, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

            return 'Marcado: não leva insumo.';
        }
        DB::table('estoque_sem_insumo')->where('business_id', $c->empresa)->where('variation_id', $variacao)->delete();

        return 'O relatório volta a pedir a ficha dele.';
    }

    /** @return array{insumos: \Illuminate\Support\Collection<int, array<string, mixed>>, pratos: \Illuminate\Support\Collection<int, \stdClass>} */
    private function ler(Contexto $c): array
    {
        $periodo = [$c->filtros['de'], $c->filtros['ate']];

        return $this->lido ??= ['insumos' => $this->consumo->insumos($c->empresa, $c->filiais, ...$periodo), 'pratos' => $this->consumo->semFicha($c->empresa, $c->filiais, ...$periodo)];
    }
}
