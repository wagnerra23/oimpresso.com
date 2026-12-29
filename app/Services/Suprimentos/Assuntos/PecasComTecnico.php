<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MercadoriaPresa;
use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\SeriesDaOs;
use Illuminate\Support\Facades\DB;

/**
 * As peças entregues ao técnico externo e o que falta ele explicar (US-ESTOQUE-062).
 *
 * É a mesma tabela de "Nosso, com terceiros", marcada com `tecnico`: a peça segue no saldo e presa até alguém dizer o que
 * houve. Voltou: solta. Aplicou sem OS, ou perdeu: sai por um ajuste, pelo custo do lote. Aplicou numa OS: solta, e quem
 * baixa é a venda da OS, uma vez só.
 */
final class PecasComTecnico extends Assunto
{
    /** O mesmo lançamento de novo, pela mesma pessoa, em menos segundos do que isto, é clique repetido. */
    private const REPETIDO = 5;

    public function __construct(private readonly MercadoriaPresa $presa, private readonly MovimentoInterno $movimento, private readonly SeriesDaOs $ordens) {}

    public function regra(): string
    {
        return MercadoriaPresa::COM_TECNICO;
    }

    public function titulo(): string
    {
        return 'Com o técnico externo';
    }

    public function explica(): string
    {
        return 'O que cada técnico levou, o que aplicou, o que devolveu e o que falta explicar. A peça continua no estoque, mas ninguém vende enquanto está com ele.';
    }

    public function botao(): string
    {
        return 'Entregar peças';
    }

    public function campos(Contexto $c): array
    {
        return ['tecnico' => ['rotulo' => 'Técnico', 'tipo' => 'escolha', 'ajuda' => 'O técnico precisa estar nos contatos.', 'opcoes' => DB::table('contacts')->where('business_id', $c->empresa)->where('contact_status', 'active')->whereNull('deleted_at')
            ->whereIn('type', ['customer', 'supplier', 'both'])->orderBy('name')->limit(3000)->selectRaw("id, COALESCE(NULLIF(supplier_business_name, ''), name) as nome")->pluck('nome', 'id')->all()],
            'produto' => ['rotulo' => 'Peça ou aparelho', 'tipo' => 'produto'], 'local' => ['rotulo' => 'Saiu da filial', 'tipo' => 'local'], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001],
            'motivo' => ['rotulo' => 'Para quê', 'tipo' => 'texto', 'livre' => true], 'saiu' => ['rotulo' => 'Entregue em', 'tipo' => 'data', 'inicial' => now()->toDateString()], 'volta_ate' => ['rotulo' => 'Prestar contas até', 'tipo' => 'data']];
    }

    public function colunas(): array
    {
        return ['tecnico' => ['Técnico', 'texto'], 'produto' => ['Produto', 'texto'], 'filial' => ['Filial', 'texto'], 'saiu' => ['Entregue em', 'data'], 'prazo' => ['Até', 'data'], 'quantidade' => ['Entregue', 'qtd'], 'aplicada' => ['Aplicou', 'qtd'],
            'voltou' => ['Devolveu', 'qtd'], 'perdida' => ['Perdeu', 'qtd'], 'falta' => ['Falta explicar', 'qtd'], 'valor' => ['Valor que falta', 'custo'], 'explicacao' => ['Observação', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    /** O que tira do estoque pede a permissão de lançar ajuste, e desfazer, a de excluir. Sem elas a ação não existe na rota. */
    public function acoes(Contexto $c): array
    {
        $quanto = ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001];
        $lanca = (bool) $c->usuario->can('purchase.create');

        return ['voltou' => ['rotulo' => 'Devolveu', 'campos' => ['quantidade' => $quanto]]]
            + ($lanca ? ['aplicou' => ['rotulo' => 'Aplicou', 'campos' => ['quantidade' => $quanto, 'os' => ['rotulo' => 'Número da OS', 'tipo' => 'texto', 'livre' => true, 'ajuda' => 'Com a OS, a venda dela baixa a peça. Sem a OS, a peça sai do estoque agora.']]]] : [])
            + ['explicar' => ['rotulo' => 'Anotar explicação', 'campos' => ['explicacao' => ['rotulo' => 'O que o técnico disse', 'tipo' => 'texto']]]]
            + ($lanca ? ['perdeu' => ['rotulo' => 'Dar como perda', 'campos' => ['quantidade' => $quanto, 'motivo' => ['rotulo' => 'Motivo', 'tipo' => 'texto']], 'confirma' => 'A peça sai do estoque como perda.']] : [])
            + ($c->usuario->can('purchase.delete') ? ['desfazer' => ['rotulo' => 'Desfazer o último', 'confirma' => 'Desfaz o último lançamento desta entrega. A peça volta a constar com o técnico.']] : []);
    }

    public function numeros(Contexto $c): array
    {
        $x = DB::table('estoque_com_terceiros')->where('business_id', $c->empresa)->where('tecnico', 1)->whereColumn('quantidade', '>', 'voltou')->when($c->filiais !== null, fn ($q) => $q->whereIn('location_id', $c->filiais))
            ->selectRaw('SUM(quantidade - voltou) as pecas, COUNT(DISTINCT contact_id) as tecnicos, SUM(volta_ate < ?) as atrasadas', [now()->toDateString()])->first();

        return [['rotulo' => 'Peças com técnicos', 'valor' => (float) ($x->pecas ?? 0), 'tipo' => 'qtd'], ['rotulo' => 'Técnicos com peça', 'valor' => (int) ($x->tecnicos ?? 0), 'tipo' => 'qtd'], ['rotulo' => 'Entregas atrasadas', 'valor' => (int) ($x->atrasadas ?? 0), 'tipo' => 'qtd']];
    }

    public function linhas(Contexto $c): iterable
    {
        $pode = array_keys($this->acoes($c));
        $lancados = DB::table('assistencia_tecnico_movimentos')->where('business_id', $c->empresa)->whereNull('desfeito_em')->groupBy('remessa_id')->selectRaw('remessa_id, COUNT(*) as lancados');

        return Listas::comProduto(DB::table('estoque_com_terceiros as x'), $c->empresa, 'x.variation_id')->join('contacts as k', 'k.id', '=', 'x.contact_id')->join('business_locations as f', 'f.id', '=', 'x.location_id')->leftJoinSub($lancados, 'm', 'm.remessa_id', '=', 'x.id')
            ->where('x.business_id', $c->empresa)->where('x.tecnico', 1)->when($c->filiais !== null, fn ($q) => $q->whereIn('x.location_id', $c->filiais))->orderByRaw('(x.quantidade - x.voltou <= 0), x.volta_ate is null, x.volta_ate, x.id desc')->limit(2000)
            ->selectRaw("x.*, m.lancados, v.default_purchase_price as custo, f.name as filial, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as pessoa, ".Listas::produto().' as produto')->get()->map(function ($x) use ($pode) {
                $falta = round($x->quantidade - $x->voltou, 4);
                $vale = [...($falta > 0 ? ['voltou', 'aplicou', 'explicar', 'perdeu'] : []), ...((int) $x->lancados > 0 ? ['desfazer'] : [])];

                return ['id' => $x->id, 'tecnico' => $x->pessoa, 'produto' => $x->produto, 'filial' => $x->filial, 'saiu' => $x->saiu_em, 'prazo' => $x->volta_ate, 'quantidade' => (float) $x->quantidade, 'aplicada' => (float) $x->aplicada,
                    'voltou' => round($x->voltou - $x->aplicada - $x->perdida, 4), 'perdida' => (float) $x->perdida, 'falta' => $falta, 'valor' => round($falta * $x->custo, 2), 'explicacao' => trim($x->motivo.($x->explicacao === null ? '' : ' · '.$x->explicacao), ' ·'),
                    'situacao' => match (true) {
                        $falta <= 0 => ['Contas fechadas', 'neutral'], $x->volta_ate !== null && $x->volta_ate < now()->toDateString() => ['Atrasado', 'destructive'], default => ['Com o técnico', 'warning'],
                    },
                    'acoes' => array_values(array_intersect($pode, $vale)), 'valores' => ['voltou' => ['quantidade' => $falta], 'aplicou' => ['quantidade' => $falta], 'perdeu' => ['quantidade' => $falta]]];
            });
    }

    public function gravar(Contexto $c, array $d): string
    {
        if ($d['volta_ate'] < $d['saiu']) {
            $this->recusar('O prazo é antes da entrega.');
        }
        $this->travarSaldo((int) $d['local'], (int) $d['produto']);
        if (DB::table('estoque_com_terceiros')->where('business_id', $c->empresa)->where('tecnico', 1)->where('created_by', $c->usuario->id)->where('contact_id', $d['tecnico'])->where('variation_id', $d['produto'])->where('location_id', $d['local'])
            ->where('quantidade', $d['quantidade'])->where('created_at', '>=', now()->subSeconds(self::REPETIDO))->exists()) {
            $this->recusar('Esta entrega acabou de ser lançada. Confira na lista antes de lançar outra igual.');
        }
        $livre = $this->presa->livre($c->empresa, (int) $d['local'], (int) $d['produto']);
        if ($d['quantidade'] > $livre + 0.00005) {
            $this->recusar('Nesta filial só há '.Listas::br(max(0, $livre)).' livre deste produto.');
        }
        DB::table('estoque_com_terceiros')->insert(['business_id' => $c->empresa, 'tecnico' => 1, 'contact_id' => $d['tecnico'], 'location_id' => $d['local'], 'variation_id' => $d['produto'], 'quantidade' => $d['quantidade'], 'motivo' => $d['motivo'],
            'saiu_em' => $d['saiu'], 'volta_ate' => $d['volta_ate'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Entrega registrada. A peça não é vendida enquanto estiver com o técnico.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('estoque_com_terceiros', $c, $id);
        if (! $x->tecnico || ! $c->podeFilial((int) $x->location_id)) {
            $this->recusar('Esta entrega não existe mais ou é de outra filial. Atualize a tela.');
        }
        if ($acao === 'desfazer') {
            return $this->desfazer($c, $x);
        }
        $falta = round($x->quantidade - $x->voltou, 4);
        if ($falta <= 0) {
            $this->recusar('As contas desta entrega já fecharam. Atualize a tela.');
        }
        if ($acao === 'explicar') {
            DB::table('estoque_com_terceiros')->where('id', $x->id)->update(['explicacao' => $d['explicacao'], 'updated_at' => now()]);

            return 'Explicação anotada. A peça continua em falta até ser devolvida, aplicada ou dada como perda.';
        }
        $qtd = (float) $d['quantidade'];
        $qtd <= $falta + 0.00005 || $this->recusar('Só falta explicar '.Listas::br($falta).' desta entrega.');
        if ($this->movimentos($c, $x)->where('tipo', $acao)->where('quantidade', $qtd)->where('created_by', $c->usuario->id)->where('created_at', '>=', now()->subSeconds(self::REPETIDO))->exists()) {
            $this->recusar('Este lançamento acabou de ser feito. Confira na lista antes de repetir.');
        }
        $os = $acao === 'aplicou' && $d['os'] !== null ? $this->daOs($c, $x, $d['os'], $qtd) : null;
        $ajuste = null;
        $valor = null;
        if ($acao === 'perdeu' || ($acao === 'aplicou' && $os === null)) {
            $saida = $this->movimento->sair($c->empresa, (int) $x->location_id, [['variation_id' => (int) $x->variation_id, 'quantidade' => $qtd]],
                $acao === 'perdeu' ? 'Perda com técnico externo: '.$d['motivo'] : 'Peça aplicada por técnico externo', (int) $c->usuario->id);
            [$ajuste, $valor] = [$saida->id, $this->movimento->custoDaSaida($saida)];
        }
        $this->somar($x, $acao, $qtd);
        DB::table('assistencia_tecnico_movimentos')->insert(['business_id' => $c->empresa, 'remessa_id' => $x->id, 'tipo' => $acao, 'quantidade' => $qtd, 'valor' => $valor, 'job_sheet_id' => $os, 'ajuste_id' => $ajuste, 'motivo' => $d['motivo'] ?? null,
            'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return match (true) {
            $acao === 'voltou' => 'Devolução registrada. A peça está livre.', $acao === 'perdeu' => 'Perda registrada. A peça saiu do estoque.', $os !== null => 'Aplicação registrada. A venda da OS baixa a peça.', default => 'Aplicação registrada. A peça saiu do estoque.',
        };
    }

    /** Desfaz o último lançamento: o ajuste, se houve, volta ao lote, e a peça volta a constar com o técnico. */
    private function desfazer(Contexto $c, \stdClass $x): string
    {
        $m = $this->movimentos($c, $x)->orderByDesc('id')->lockForUpdate()->first() ?? $this->recusar('Não há lançamento para desfazer. Atualize a tela.');
        if ($m->ajuste_id !== null) {
            $this->movimento->desfazerSaida($c->empresa, (int) $m->ajuste_id) ?: $this->recusar('A saída do estoque já tinha sido excluída. Confira o saldo.');
        }
        $this->travarSaldo((int) $x->location_id, (int) $x->variation_id);
        if ($this->presa->livre($c->empresa, (int) $x->location_id, (int) $x->variation_id) + 0.00005 < (float) $m->quantidade) {
            $this->recusar('Esta peça já saiu do estoque depois disso. Não dá para voltar atrás.');
        }
        $this->somar($x, $m->tipo, -(float) $m->quantidade);
        DB::table('assistencia_tecnico_movimentos')->where('id', $m->id)->update(['desfeito_em' => now(), 'desfeito_por' => $c->usuario->id, 'updated_at' => now()]);

        return 'Desfeito. A peça consta de novo com o técnico.';
    }

    /** Em `voltou` entra tudo o que deixou de estar fora; aplicada e perdida são parte dele. */
    private function somar(\stdClass $x, string $tipo, float $qtd): void
    {
        $parte = ['aplicou' => 'aplicada', 'perdeu' => 'perdida'][$tipo] ?? null;
        DB::table('estoque_com_terceiros')->where('id', $x->id)->update(['voltou' => round($x->voltou + $qtd, 4), 'updated_at' => now()] + ($parte === null ? [] : [$parte => round($x->{$parte} + $qtd, 4)]));
    }

    /** A OS que usou a peça: desta empresa e filial, com a peça lançada e quantidade que ainda cabe. */
    private function daOs(Contexto $c, \stdClass $x, string $numero, float $qtd): int
    {
        $os = DB::table('repair_job_sheets')->where('business_id', $c->empresa)->where('job_sheet_no', $numero)->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', $x->location_id))->orderByDesc('id')->value('id')
            ?? $this->recusar("Não achei a OS {$numero} nesta filial.");
        $naOs = $this->ordens->quantidade($c->empresa, (int) $os, (int) $x->variation_id);
        $ja = (float) DB::table('assistencia_tecnico_movimentos as m')->join('estoque_com_terceiros as r', 'r.id', '=', 'm.remessa_id')->where('m.business_id', $c->empresa)->where('m.job_sheet_id', $os)->where('r.variation_id', $x->variation_id)->whereNull('m.desfeito_em')->sum('m.quantidade');
        if ($ja + $qtd > $naOs + 0.00005) {
            $this->recusar($naOs <= 0 ? "A OS {$numero} não tem esta peça. Lance a peça na OS primeiro." : "A OS {$numero} usa ".Listas::br($naOs).' desta peça, e '.Listas::br($ja).' já constam como aplicadas pelo técnico.');
        }

        return (int) $os;
    }

    private function movimentos(Contexto $c, \stdClass $x): \Illuminate\Database\Query\Builder
    {
        return DB::table('assistencia_tecnico_movimentos')->where('business_id', $c->empresa)->where('remessa_id', $x->id)->whereNull('desfeito_em');
    }

    private function travarSaldo(int $local, int $variacao): void
    {
        DB::table('variation_location_details')->where('location_id', $local)->where('variation_id', $variacao)->lockForUpdate()->pluck('id');
    }
}
