<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contracts\Fiscal\RascunhosDeNota;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * As notas da condicional (caso P33, chave `nota_da_condicional`, UC-VLOJ-650 a 657), sempre em rascunho:
 *  - saída: remessa para demonstração (5.912/6.912);
 *  - acerto, o que voltou: entrada de retorno (1.913/2.913), que a loja emite porque a cliente não é contribuinte;
 *  - acerto, o que ficou: entrada simbólica (1.913/2.913), sem a peça voltar; a nota da venda sai pela venda, como sempre.
 * Cliente contribuinte do ICMS emite a nota de retorno dele: aqui a loja não prepara nenhuma.
 *
 * As regras fiscais e as fontes estão em `Modules\NfeBrasil\Services\Rascunho\MontadorDeRascunho`.
 *
 * Lê o que está gravado e deixa os rascunhos de acordo: chamar duas vezes dá no mesmo. Tier 0: empresa sempre explícita.
 */
final class NotaDaCondicional
{
    public const CHAVE = 'nota_da_condicional';

    private const SAIDA = 'condicional_saida';

    private const VOLTA = 'condicional_volta';

    private const SIMBOLICA = 'condicional_simbolica';

    /** ICMS suspenso por 60 dias da saída (Ajuste SINIEF 2/18). */
    private const PRAZO_DO_ICMS = 60;

    /** Quantos dias antes a tela avisa. */
    private const AVISAR_ANTES = 10;

    public function __construct(private readonly RegrasDaLoja $regras, private readonly NotasDaLoja $notas) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, self::CHAVE);
    }

    /** Deixa os rascunhos da condicional como ela está agora. */
    public function acompanhar(int $biz, int $remessaId, ?int $userId): void
    {
        $r = $this->ligada($biz) ? DB::table('consignacao_remessas')->where('business_id', $biz)->where('tipo', ConsignacaoRemessa::TIPO_CONDICIONAL)->where('id', $remessaId)->first() : null;
        if ($r === null) {
            return;
        }
        if ($r->estado === ConsignacaoRemessa::ESTADO_CANCELADA) {
            $this->notas->descartar($biz, self::SAIDA, $remessaId);
        } else {
            $this->notas->preparar($biz, $this->pedido($r, self::SAIDA, $remessaId, RascunhosDeNota::DEMONSTRACAO, "Condicional {$r->numero}, saída", $userId,
                $this->pecas($biz, $remessaId)));
        }
        foreach ($this->acertos($biz, $remessaId) as $a) {
            $this->doAcerto($biz, $r, $a, $userId);
        }
    }

    private function doAcerto(int $biz, object $r, object $a, ?int $userId): void
    {
        $partes = [self::VOLTA => ['quantidade', RascunhosDeNota::RETORNO, 'volta'], self::SIMBOLICA => ['quantidade_vendida', RascunhosDeNota::RETORNO_SIMBOLICO, 'o que ficou']];
        foreach ($partes as $origem => [$coluna, $tipo, $nome]) {
            $pecas = $a->estado === DevolucaoOcorrencia::ESTADO_CANCELADA ? [] : $this->pecas($biz, (int) $r->id, (int) $a->id, $coluna);
            if ($pecas === []) {
                $this->notas->descartar($biz, $origem, (int) $a->id);
            } elseif ($this->contribuinte($biz, (int) $r->contact_id)) {
                $this->notas->fora($biz, $origem, (int) $a->id, 'O cliente é contribuinte do ICMS: quem emite a nota de retorno (5.913 ou 6.913) é ele. Peça a nota e dê entrada nela.');
            } else {
                $this->notas->preparar($biz, $this->pedido($r, $origem, (int) $a->id, $tipo, "Condicional {$r->numero}, {$nome} ({$a->numero})", $userId, $pecas)
                    + ['referencia' => ['origem' => self::SAIDA, 'origem_id' => (int) $r->id], 'saiu_em' => substr((string) $a->efetivada_em, 0, 10)]);
            }
        }
    }

    /** Cancelar a saída com nota transmitida deixaria a nota sem peça. */
    public function travaDaSaida(int $biz, int $remessaId): ?string
    {
        return $this->ligada($biz) ? $this->notas->trava($biz, self::SAIDA, $remessaId, 'da saída') : null;
    }

    public function travaDoAcerto(int $biz, int $acertoId): ?string
    {
        return ! $this->ligada($biz) ? null : $this->notas->trava($biz, self::VOLTA, $acertoId, 'de volta') ?? $this->notas->trava($biz, self::SIMBOLICA, $acertoId, 'de volta');
    }

    /**
     * As notas de uma condicional, na ordem em que se transmitem.
     *
     * @return array{notas: list<array<string, mixed>>, prazo: ?array{ate: string, dias: int, texto: string}}
     */
    public function daCondicional(int $biz, int $remessaId): array
    {
        $acertos = $this->acertos($biz, $remessaId);
        $ids = array_map(fn (object $a) => (int) $a->id, $acertos);
        $saida = $this->notas->ver($biz, self::SAIDA, [$remessaId])[$remessaId] ?? null;
        $linhas = [['nome' => 'Nota da saída'] + ($saida ?? self::nenhuma())];
        $porOrigem = [self::VOLTA => $this->notas->ver($biz, self::VOLTA, $ids), self::SIMBOLICA => $this->notas->ver($biz, self::SIMBOLICA, $ids)];
        foreach ($acertos as $a) {
            foreach ([self::VOLTA => 'do que voltou', self::SIMBOLICA => 'do que ficou'] as $origem => $nome) {
                $n = $porOrigem[$origem][(int) $a->id] ?? null;
                if ($n !== null && $n['situacao'] !== 'descartada') {
                    $linhas[] = ['nome' => "Nota {$nome} ({$a->numero})"] + $n;
                }
            }
        }
        $prazo = $this->prazos($biz, fn ($q) => $q->where('r.id', $remessaId))[0] ?? null;

        return ['notas' => $linhas, 'prazo' => $prazo === null ? null : ['ate' => $prazo['ate'], 'dias' => $prazo['dias'], 'texto' => $prazo['texto']]];
    }

    /**
     * As condicionais com peça fora e o prazo do ICMS perto do fim ou passado, a mais urgente primeiro.
     *
     * @param  list<int>|null  $lojas  nulo = todas
     * @return list<array{id: int, numero: string, cliente: string, ate: string, dias: int, texto: string}>
     */
    public function vencendo(int $biz, ?array $lojas): array
    {
        return array_values(array_filter($this->prazos($biz, fn ($q) => $lojas === null ? $q : $q->whereIn('r.location_id', $lojas)), fn (array $p) => $p['dias'] <= self::AVISAR_ANTES));
    }

    /** @return list<array{id: int, numero: string, cliente: string, ate: string, dias: int, texto: string}> */
    private function prazos(int $biz, callable $filtro): array
    {
        $abertas = $filtro(DB::table('consignacao_remessas as r')->leftJoin('contacts as c', 'c.id', '=', 'r.contact_id')->where('r.business_id', $biz)
            ->where('r.tipo', ConsignacaoRemessa::TIPO_CONDICIONAL)->where('r.estado', ConsignacaoRemessa::ESTADO_ABERTA))->get(['r.id', 'r.numero', 'r.saida_em', 'c.name']);
        $notas = $this->notas->ver($biz, self::SAIDA, $abertas->map(fn (object $r) => (int) $r->id)->values()->all());
        $saida = [];
        foreach ($abertas as $r) {
            $n = $notas[(int) $r->id] ?? null;
            if ($n === null || $n['situacao'] === 'descartada') {
                continue; // saiu antes de a loja ligar a chave: sem nota, não há prazo de nota
            }
            $ate = Carbon::parse($n['emitida_em'] ?? $r->saida_em)->addDays(self::PRAZO_DO_ICMS);
            $dias = (int) round(Carbon::today()->diffInDays($ate, false));
            $saida[] = ['id' => (int) $r->id, 'numero' => (string) $r->numero, 'cliente' => (string) $r->name, 'ate' => $ate->toDateString(), 'dias' => $dias, 'texto' => match (true) {
                $dias < 0 => 'Passou dos 60 dias: o ICMS deixou de estar suspenso. Fale com o contador sobre a nota com imposto.',
                $dias === 0 => 'O ICMS fica suspenso só até hoje. Receba a peça ou registre a venda.',
                default => "O ICMS fica suspenso até {$ate->format('d/m/Y')} ({$dias} ".($dias === 1 ? 'dia' : 'dias').').',
            }];
        }
        usort($saida, fn (array $a, array $b) => $a['dias'] <=> $b['dias']);

        return $saida;
    }

    /** @return list<object{id: int, numero: string, estado: string, efetivada_em: ?string}> */
    private function acertos(int $biz, int $remessaId): array
    {
        return DB::table('devolucao_ocorrencias')->where('business_id', $biz)->where('area', DevolucaoOcorrencia::AREA_CONSIGNACAO)->where('consignacao_remessa_id', $remessaId)
            ->orderBy('id')->get(['id', 'numero', 'estado', 'efetivada_em'])->all(); // @phpstan-ignore return.type (stdClass do Query Builder)
    }

    /** @return list<array{product_id: int, variation_id: int, quantidade: float, valor_unitario: float}> todas as que saíram, ou a parte de um acerto */
    private function pecas(int $biz, int $remessaId, ?int $acertoId = null, string $coluna = 'quantidade'): array
    {
        $q = DB::table('consignacao_remessa_itens as i')->where('i.business_id', $biz)->where('i.remessa_id', $remessaId)->orderBy('i.id');
        $acertoId === null
            ? $q->select('i.product_id', 'i.variation_id', 'i.preco_unitario', 'i.quantidade as q')
            : $q->join('devolucao_ocorrencia_itens as o', 'o.consignacao_item_id', '=', 'i.id')->where('o.business_id', $biz)->where('o.ocorrencia_id', $acertoId)
                ->select('i.product_id', 'i.variation_id', 'i.preco_unitario', "o.{$coluna} as q");

        return $q->get()->filter(fn (object $i) => (float) $i->q > 0)->map(fn (object $i) => ['product_id' => (int) $i->product_id, 'variation_id' => (int) $i->variation_id,
            'quantidade' => (float) $i->q, 'valor_unitario' => (float) $i->preco_unitario])->values()->all();
    }

    private function contribuinte(int $biz, int $contato): bool
    {
        $c = DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->first(['ind_ie_dest', 'indicador_ie', 'inscricao_estadual', 'ie']);
        $ind = (string) ($c->ind_ie_dest ?? $c->indicador_ie ?? '');

        // A mesma ordem de `NfeService::destinatarioDoContato`: o indicador do cadastro; sem ele, ter inscrição estadual.
        return in_array($ind, ['1', '2', '9'], true) ? $ind === '1' : preg_replace('/\D/', '', (string) (($c->inscricao_estadual ?? '') ?: ($c->ie ?? ''))) !== '';
    }

    /**
     * @param  list<array{product_id: int, variation_id: int, quantidade: float, valor_unitario: float}>  $pecas
     * @return array<string, mixed>
     */
    private function pedido(object $r, string $origem, int $id, string $tipo, string $titulo, ?int $userId, array $pecas): array
    {
        return ['origem' => $origem, 'origem_id' => $id, 'tipo' => $tipo, 'titulo' => $titulo, 'location_id' => (int) $r->location_id, 'contact_id' => (int) $r->contact_id, 'user_id' => $userId, 'itens' => $pecas];
    }

    /** @return array<string, mixed> */
    private static function nenhuma(): array
    {
        return ['situacao' => 'nenhuma', 'texto' => 'Esta condicional saiu sem nota preparada.', 'numero' => null, 'emitida_em' => null, 'valor' => null, 'cfop' => null, 'pendencias' => [], 'avisos' => [], 'conferencia' => null];
    }
}
