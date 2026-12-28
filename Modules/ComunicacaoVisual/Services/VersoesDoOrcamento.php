<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Contracts\Producao\CustoRealDaOs;
use App\Media;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Entities\OrcamentoItem;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Entities\OsItem;

/**
 * O orçamento que nasce de outro (US-COMVIS-030):
 *
 *  repetir     copia peças, acabamentos, cliente, instalação e entrega, com o PREÇO DE HOJE (calculadora). O desconto
 *              não vem: era do pedido antigo. Nasce rascunho e volta com o antes → depois.
 *  mudar       pedido já aceito que vai mudar: cópia IGUAL (mesmos valores, centavo a centavo) ligada à OS. A gráfica
 *              edita e manda ao cliente; a OS só muda quando esta versão é aprovada (`aplicarNaOs`).
 *  separar     o cliente aceitou parte: as peças de fora vão para um rascunho novo. O desconto é repartido na
 *              proporção das peças; total aceito + total do resto = total de antes, conferido antes de gravar.
 *  perder      encerra como recusado, com o motivo.
 *
 * REGRA MESTRE de valor (proibicoes.md): só `repetir` calcula preço, sempre pela calculadora; `mudar` e `separar`
 * copiam o que está gravado e conferem a soma em centavos, ou não gravam. Tier 0 (ADR 0093): filtra `$businessId`.
 */
final class VersoesDoOrcamento
{
    public const MOTIVOS_DE_PERDA = [
        'preco' => 'Preço', 'prazo' => 'Prazo', 'concorrente' => 'Fechou com outro', 'desistiu' => 'Desistiu do trabalho',
        'sem_resposta' => 'Parou de responder', 'outro' => 'Outro motivo',
    ];

    /** O motivo como a pessoa lê; o da opção não escolhida é o sistema que põe, por isso não está na lista para marcar. */
    public static function motivoDaPerda(?string $motivo): ?string
    {
        return $motivo === null ? null : (self::MOTIVOS_DE_PERDA + ['outra_opcao' => 'O cliente ficou com outra opção'])[$motivo] ?? ucfirst(str_replace('_', ' ', $motivo));
    }

    public function __construct(
        private readonly OrcamentoCalculator $calculadora,
        private readonly OrcamentoGravador $gravador,
    ) {}

    /** O que a lista de orçamentos salvos oferece nesta empresa. @return array{repetir: bool, perder: array<string, string>|null, combinado: bool, aprovar: list<string>, empenhos: list<array{id: int, numero: string, contato_id: int, vale_ate: string, saldo: float}>, preco_parecido: bool, ler_pedido: bool} */
    public static function funcoesDaLista(int $businessId): array
    {
        $ligado = app(RecursosDaGrafica::class)->daEmpresa($businessId);

        return ['repetir' => $ligado['repetir_orcamento'], 'opcoes' => $ligado['proposta_com_opcoes'], 'perder' => $ligado['perder_orcamento'] ? self::MOTIVOS_DE_PERDA : null,
            // US-COMVIS-043 e 044: o combinado do pedido e as aprovações que esta pessoa pode dar.
            'combinado' => $ligado['combinado_cliente'],
            'aprovar' => $ligado['aprovacao_dupla'] ? array_keys(array_filter(DuasAprovacoes::PAPEIS, fn (string $p) => auth()->user()?->can('superadmin') || auth()->user()?->can($p))) : [],
            // US-COMVIS-059 e 061: ajudas da calculadora.
            'preco_parecido' => $ligado['automacao'],
            'ler_pedido' => $ligado['ia_pedido'],
            'empenhos' => ! $ligado['empenho'] ? [] : array_map(fn (array $e) => ['id' => $e['id'], 'numero' => $e['numero'], 'contato_id' => $e['contato_id'], 'vale_ate' => $e['vale_ate'], 'saldo' => round((float) array_sum(array_column($e['itens'], 'saldo')), 3)],
                array_values(array_filter(app(EmpenhoDoGoverno::class)->listar($businessId), fn (array $e) => ! $e['vencido'])))];
    }

    /**
     * @param  float  $desconto  o que o cliente já pagou e continua valendo (a taxa da visita, numa opção da mesma proposta);
     *                           nunca passa do total
     * @return array{orcamento: Orcamento, antes: string, depois: string}
     */
    public function repetir(int $businessId, int $id, ?int $userId = null, float $desconto = 0.0): array
    {
        $o = $this->orcamento($businessId, $id);
        $itens = $this->itens($businessId, $id)->map(function (OrcamentoItem $i) use ($businessId) {
            $temTabela = $i->material_id !== null && DB::table('comvis_materiais')->where('business_id', $businessId)
                ->where('id', $i->material_id)->whereNull('deleted_at')->where('preco_venda_m2', '>', 0)->exists();

            return array_filter([
                'material_id' => $temTabela ? (int) $i->material_id : null,
                // Sem material no catálogo não há preço de hoje: fica o que foi digitado.
                'preco_unitario_m2' => $temTabela ? null : (float) $i->preco_unitario_m2,
                'descricao' => (string) $i->descricao, 'largura_m' => (float) $i->largura_m, 'altura_m' => (float) $i->altura_m,
                'quantidade' => (int) $i->quantidade, 'observacoes' => $i->observacoes,
                'posto_id' => $i->posto_id, 'horas_maquina' => $i->horas_maquina_previstas,
                'preco_automatico' => $temTabela && $i->preco_origem !== null && $i->preco_origem !== 'manual' ? true : null,
                'material_do_cliente' => $i->material_do_cliente ? true : null,
                'regra_peca_id' => $i->regra_peca_id,
                'medida_estimada' => $i->medida_estimada ? true : null,
            ], fn ($v) => $v !== null) + ['acabamentos' => self::acabamentosEscolhidos($i), 'regras' => self::regrasEscolhidas($i)];
        })->all();
        try {
            $calcular = fn (float $desconto) => $this->calculadora->calcular([
                'desconto' => $desconto, 'data_emissao' => now()->toDateString(), 'contato_id' => $o->contato_id, 'vendedor_id' => $o->vendedor_id,
                'observacoes' => $o->observacoes, 'extras' => (float) $o->extras,
                'custo_instalacao' => (float) $o->custo_instalacao, 'custo_entrega' => (float) $o->custo_entrega, 'itens' => $itens,
                'regra_urgencia_id' => $o->regra_urgencia_id, 'instalacao' => $o->instalacao_json['entrada'] ?? null,
                'por_conta_cliente' => $o->por_conta_cliente,
            ], $businessId);
            $calculado = $calcular(0.0);
            if ($desconto > 0) {
                $calculado = $calcular(min($desconto, (float) $calculado['total']));
            }
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('Não deu para repetir: '.$e->getMessage());
        }

        return DB::transaction(function () use ($businessId, $o, $calculado) {
            $novo = $this->gravador->gravar($businessId, $calculado);
            $novo->forceFill(['origem_id' => $o->id, 'origem_tipo' => 'repeticao'])->save();

            return ['orcamento' => $novo, 'antes' => (string) $o->total, 'depois' => number_format((float) $calculado['total'], 2, '.', '')];
        });
    }

    /** Abre a versão nova do pedido desta OS (ou devolve a que já está aberta). */
    public function mudar(int $businessId, int $osId): Orcamento
    {
        return DB::transaction(function () use ($businessId, $osId) {
            $os = $this->osQuePodeMudar($businessId, $osId);
            $aberta = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->where('os_alterada_id', $osId)
                ->whereIn('status', AceiteDoOrcamento::ABERTOS)->first();
            if ($aberta !== null) {
                return $aberta;
            }
            if ($os->orcamento_id === null) {
                throw new \DomainException("A ".NumeroDaOs::com($os->numero)." não nasceu de um orçamento.");
            }
            $atual = $this->orcamento($businessId, (int) $os->orcamento_id);
            $novo = $this->copiar($businessId, $atual, $this->itens($businessId, (int) $atual->id), [
                'versao' => (int) $atual->versao + 1, 'origem_id' => $atual->id, 'origem_tipo' => 'mudanca', 'os_alterada_id' => $osId, 'empenho_id' => $atual->getAttribute('empenho_id'),
            ]);
            if (self::cent($novo->total) !== self::cent($atual->total)) {
                throw new \DomainException('Os valores gravados neste orçamento não fecham com o total: refaça o orçamento.');
            }
            // UC-CVVER-06: a versão nova já nasce com a arte da OS (mesma linha de `media`, mesmo arquivo em disco).
            foreach (Media::query()->where('business_id', $businessId)->where('model_type', Os::class)->where('model_id', $osId)->orderBy('id')->get() as $m) {
                $copia = $m->replicate();
                $copia->forceFill(['model_type' => Orcamento::class, 'model_id' => $novo->id])->save();
            }

            return $novo;
        });
    }

    /**
     * A versão foi aprovada (cliente pelo link, ou a gráfica): a MESMA OS passa a ter as peças, o valor e o prazo dela.
     * Chamado por `OrcamentoViraOs::aprovar`, já dentro da transação e com o orçamento travado.
     */
    public function aplicarNaOs(int $businessId, Orcamento $nova, ?int $userId): Os
    {
        $os = $this->osQuePodeMudar($businessId, (int) $nova->os_alterada_id);
        $itens = $this->itens($businessId, (int) $nova->id);
        $impresso = $this->m2Impresso($businessId, (int) $os->id);
        $area = $itens->sum(fn (OrcamentoItem $i) => (float) $i->area_m2);
        if (round($area, 3) < round($impresso, 3)) {
            throw new \DomainException(sprintf('Já foram impressos %s m² desta OS e a versão nova tem %s m². Inclua o que já foi impresso ou cancele a OS cobrando o que foi feito.',
                number_format($impresso, 2, ',', '.'), number_format($area, 2, ',', '.')));
        }
        $antes = ['orcamento_id' => $os->orcamento_id, 'valor' => (string) $os->valor_total, 'prazo' => self::dia($os->data_prazo), 'etapa' => $os->status_etapa];
        $pecasNovas = $this->trocarPecas($businessId, $os, $itens);

        Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($os->orcamento_id)->update(['status' => 'substituido']);
        // Peça nova ou maior volta a OS para a produção; o que já estava lá na frente não some do histórico.
        $volta = $pecasNovas && in_array($os->status_etapa, ['finalizando', 'entrega', 'instalacao'], true);
        $os->forceFill(['orcamento_id' => $nova->id, 'valor_total' => $nova->total, 'data_prazo' => $nova->data_prazo ?? $os->data_prazo]
            + ($volta ? ['status_etapa' => 'producao', 'pronta_em' => null] : []))->save();

        MudancaDaOs::create([
            'business_id' => $businessId, 'os_id' => $os->id, 'orcamento_id' => $nova->id, 'tipo' => 'pedido_alterado', 'responsavel' => 'cliente',
            'motivo' => "Versão {$nova->versao} do orçamento aprovada ({$nova->numero})", 'user_id' => $userId,
            'dados_json' => ['de' => $antes, 'para' => ['orcamento_id' => $nova->id, 'valor' => (string) $nova->total,
                'prazo' => self::dia($os->data_prazo), 'etapa' => $os->status_etapa]],
        ]);

        return $os;
    }

    /**
     * O cliente aceitou só estas peças. Devolve o orçamento do que ficou de fora. Quem chama já travou o orçamento.
     *
     * @param  list<int>  $aceitos  ids dos itens aceitos
     */
    public function separar(int $businessId, int $id, array $aceitos): Orcamento
    {
        $o = $this->orcamento($businessId, $id);
        $itens = $this->itens($businessId, $id);
        [$dentro, $fora] = $itens->partition(fn (OrcamentoItem $i) => in_array((int) $i->id, $aceitos, true));
        if ($dentro->isEmpty() || $fora->isEmpty() || $dentro->count() !== count(array_unique($aceitos))) {
            throw new \DomainException('Escolha ao menos uma peça deste orçamento.');
        }
        $parte = self::totaisDaParte($o, $itens, $dentro);
        $descontoFora = self::cent($o->desconto) - $parte['desconto'];
        $resto = $this->copiar($businessId, $o, $fora, ['origem_id' => $o->id, 'origem_tipo' => 'parte', 'empenho_id' => $o->getAttribute('empenho_id')], [
            'subtotal' => self::cent($o->subtotal) - $parte['subtotal'], 'acabamentos' => self::cent($o->acabamentos) - $parte['acabamentos'],
            'desconto' => $descontoFora, 'extras' => 0, 'custo_instalacao' => 0, 'custo_entrega' => 0,
        ]);
        // Prova: o que o cliente aceitou mais o que ficou é o orçamento que ele viu.
        if ($parte['total'] + self::cent($resto->total) !== self::cent($o->total)) {
            throw new \DomainException('As partes não somam o total do orçamento: refaça o orçamento.');
        }
        OrcamentoItem::query()->where('comvis_orcamento_itens.business_id', $businessId)->whereIn('id', $fora->pluck('id')->all())->delete();
        $o->forceFill(['subtotal' => self::reais($parte['subtotal']), 'acabamentos' => self::reais($parte['acabamentos']),
            'desconto' => self::reais($parte['desconto']), 'total' => self::reais($parte['total'])])->save();

        return $resto;
    }

    /**
     * Totais em centavos do orçamento só com estas peças. A página do cliente faz a MESMA conta para mostrar o valor
     * enquanto ele escolhe (`_components/parteDoOrcamento.ts`); o servidor confere com o que ele viu.
     * Desconto na proporção de material + acabamento; adicionais, instalação e entrega ficam inteiros com o aceito.
     *
     * @return array{subtotal: int, acabamentos: int, desconto: int, total: int}
     */
    public static function totaisDaParte(Orcamento $o, \Illuminate\Support\Collection $todos, \Illuminate\Support\Collection $dentro): array
    {
        $soma = fn ($itens, string $c) => (int) $itens->sum(fn ($i) => self::cent($i->{$c}));
        $sub = $soma($dentro, 'subtotal');
        $acab = $soma($dentro, 'valor_acabamentos');
        $base = $soma($todos, 'subtotal') + $soma($todos, 'valor_acabamentos');
        $desconto = $base > 0 ? intdiv(2 * self::cent($o->desconto) * ($sub + $acab) + $base, 2 * $base) : 0;

        return ['subtotal' => $sub, 'acabamentos' => $acab, 'desconto' => $desconto,
            'total' => $sub + $acab - $desconto + self::cent($o->extras) + self::cent($o->custo_instalacao) + self::cent($o->custo_entrega)];
    }

    public function perder(int $businessId, int $id, string $motivo): Orcamento
    {
        if (! isset(self::MOTIVOS_DE_PERDA[$motivo])) {
            throw new \DomainException('Escolha o motivo.');
        }

        return DB::transaction(function () use ($businessId, $id, $motivo) {
            $o = $this->orcamento($businessId, $id, true);
            if (! in_array($o->status, AceiteDoOrcamento::ABERTOS, true)) {
                throw new \DomainException("O orçamento {$o->numero} está {$o->status} e não muda mais.");
            }
            app(AceiteDoOrcamento::class)->fecharLinksAbertos($businessId, $id);
            $o->forceFill(['status' => 'recusado', 'motivo_perda' => $motivo])->save();

            return $o;
        });
    }

    /**
     * Diferença entre dois orçamentos, peça a peça (mesma descrição e material), para a tela.
     *
     * @return array{total: array{de: string, para: string}, linhas: list<array{descricao: string, situacao: string, de: array<string, mixed>|null, para: array<string, mixed>|null}>}
     */
    public function comparar(int $businessId, int $deId, int $paraId): array
    {
        $de = $this->orcamento($businessId, $deId);
        $para = $this->orcamento($businessId, $paraId);
        $r = fn (?OrcamentoItem $i) => $i === null ? null : ['largura_m' => (float) $i->largura_m, 'altura_m' => (float) $i->altura_m,
            'quantidade' => (int) $i->quantidade, 'valor' => self::reais(self::cent($i->subtotal) + self::cent($i->valor_acabamentos))];
        $antigas = $this->itens($businessId, $deId)->values();
        $linhas = [];
        foreach ($this->itens($businessId, $paraId) as $n) {
            $k = $antigas->search(fn (OrcamentoItem $a) => self::chave($a) === self::chave($n));
            $a = $k === false ? null : $antigas->pull($k);
            $linhas[] = ['descricao' => (string) $n->descricao, 'situacao' => $a === null ? 'nova' : ($r($a) == $r($n) ? 'igual' : 'mudou'), 'de' => $r($a), 'para' => $r($n)];
        }
        foreach ($antigas as $a) {
            $linhas[] = ['descricao' => (string) $a->descricao, 'situacao' => 'saiu', 'de' => $r($a), 'para' => null];
        }

        return ['total' => ['de' => (string) $de->total, 'para' => (string) $para->total], 'linhas' => $linhas];
    }

    /**
     * Copia cabeçalho e itens sem recalcular. `$totais` (centavos) troca os valores do cabeçalho.
     *
     * @param  \Illuminate\Support\Collection<int, OrcamentoItem>  $itens
     * @param  array<string, mixed>  $marcas
     * @param  array<string, int>|null  $totais
     */
    private function copiar(int $businessId, Orcamento $o, \Illuminate\Support\Collection $itens, array $marcas, ?array $totais = null): Orcamento
    {
        // Mesma trava do gravador (UC-CVNUM-01): o número é lido com a empresa travada.
        DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
        $v = $totais ?? ['subtotal' => self::cent($o->subtotal), 'acabamentos' => self::cent($o->acabamentos), 'desconto' => self::cent($o->desconto),
            'extras' => self::cent($o->extras), 'custo_instalacao' => self::cent($o->custo_instalacao), 'custo_entrega' => self::cent($o->custo_entrega)];
        $v['total'] = $v['subtotal'] + $v['acabamentos'] - $v['desconto'] + $v['extras'] + $v['custo_instalacao'] + $v['custo_entrega'];
        $novo = new Orcamento;
        $novo->forceFill(array_map([self::class, 'reais'], $v) + $marcas + [
            'business_id' => $businessId, 'numero' => $this->gravador->proximoNumero($businessId), 'contato_id' => $o->contato_id,
            'vendedor_id' => $o->vendedor_id, 'data_emissao' => now()->toDateString(), 'data_prazo' => $o->data_prazo,
            'status' => 'rascunho', 'observacoes' => $o->observacoes, 'por_conta_cliente' => $o->por_conta_cliente,
        ] + ($totais === null ? ['regra_urgencia_id' => $o->regra_urgencia_id, 'instalacao_json' => $o->instalacao_json] : []))->save();
        foreach ($itens->values() as $k => $item) {
            $copia = $item->replicate();
            $copia->forceFill(['orcamento_id' => $novo->id, 'business_id' => $businessId, 'ordem' => $k + 1])->save();
        }

        return $novo;
    }

    /** Atualiza as peças da OS para as da versão nova. @return bool se há peça nova ou maior */
    private function trocarPecas(int $businessId, Os $os, \Illuminate\Support\Collection $itens): bool
    {
        $antigas = OsItem::query()->where('comvis_os_itens.business_id', $businessId)->where('os_id', $os->id)->orderBy('ordem')->orderBy('id')->lockForUpdate()->get()->values();
        $saldo = app(EntregasDaOs::class)->saldo($businessId, (int) $os->id);
        $cresceu = false;
        foreach ($itens->values() as $k => $novo) {
            $achou = $antigas->search(fn (OsItem $a) => self::chave($a) === self::chave($novo));
            $peca = $achou === false ? null : $antigas->pull($achou);
            if ($peca !== null && $novo->quantidade < ($saldo[$peca->id]['entregue'] ?? 0)) {
                throw new \DomainException("Já foram entregues {$saldo[$peca->id]['entregue']} de \"{$novo->descricao}\": a versão nova não pode ter menos.");
            }
            $cresceu = $cresceu || $peca === null || (float) $novo->area_m2 > (float) $peca->area_m2 || $novo->quantidade > $peca->quantidade;
            ($peca ?? new OsItem)->forceFill([
                'business_id' => $businessId, 'os_id' => $os->id, 'orcamento_item_id' => $novo->id, 'material_id' => $novo->material_id,
                'descricao' => $novo->descricao, 'largura_m' => $novo->largura_m, 'altura_m' => $novo->altura_m, 'quantidade' => $novo->quantidade,
                'area_m2' => $novo->area_m2, 'observacoes' => $novo->observacoes, 'ordem' => $k + 1,
            ])->save();
        }
        foreach ($antigas as $sobra) {
            if (($saldo[$sobra->id]['entregue'] ?? 0) > 0) {
                throw new \DomainException("\"{$sobra->descricao}\" já foi entregue e não pode sair do pedido.");
            }
            $sobra->delete();
        }

        return $cresceu;
    }

    private function osQuePodeMudar(int $businessId, int $osId): Os
    {
        $os = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->lockForUpdate()->first()
            ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        if (in_array($os->status_etapa, ['concluida', 'cancelada'], true) || $os->transaction_id !== null
            || DB::table('comvis_faturas_parciais')->where('business_id', $os->business_id)->where('os_id', $os->id)->exists()) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." está encerrada: faça um pedido novo.");
        }

        return $os;
    }

    /** m² já impresso da OS: o maior entre o apontado nas etapas e o do spool (somar contaria duas vezes). */
    private function m2Impresso(int $businessId, int $osId): float
    {
        $pcp = app()->bound(CustoRealDaOs::class) ? (float) app(CustoRealDaOs::class)->m2Impresso($businessId, PosCalculoDaOs::OS_TIPO, $osId) : 0.0;
        $spool = (float) DB::table('comvis_apontamentos')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('finalizado_em')->sum('m2_produzido');

        return max($pcp, $spool);
    }

    private function orcamento(int $businessId, int $id, bool $travar = false): Orcamento
    {
        $q = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($id);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(Orcamento::class, [$id]);
    }

    /** @return \Illuminate\Support\Collection<int, OrcamentoItem> */
    private function itens(int $businessId, int $id): \Illuminate\Support\Collection
    {
        return OrcamentoItem::query()->where('comvis_orcamento_itens.business_id', $businessId)->where('orcamento_id', $id)->orderBy('ordem')->orderBy('id')->get();
    }

    /** O que foi escolhido, sem a emenda (que a calculadora refaz). @return list<array<string, mixed>> */
    public static function acabamentosEscolhidos(OrcamentoItem $i): array
    {
        return array_map(fn (array $a) => array_filter([
            'acabamento_id' => (int) $a['acabamento_id'],
            'metros' => $a['tipo'] === 'm_linear' ? (float) $a['base'] : null,
            'quantidade' => $a['tipo'] === 'unitario' ? (float) $a['base'] : null,
        ], fn ($v) => $v !== null), array_values(array_filter($i->acabamentos_json ?? [], fn (array $a) => ! empty($a['acabamento_id']))));
    }

    /**
     * Os mesmos acabamentos numa medida nova (UC-CVACB-08). O número que era o sugerido da medida gravada acompanha a
     * peça: a volta (metro linear), um por peça, ou o ilhós a cada 50 cm, na empresa que ligou. Número que alguém digitou fica como está.
     * É a regra da calculadora (`_components/acabamentoDaPeca.ts`).
     *
     * @return list<array<string, mixed>>
     */
    public static function acabamentosNaMedida(OrcamentoItem $i, float $largura, float $altura, int $quantidade): array
    {
        [$l, $a, $q] = [(float) $i->largura_m, (float) $i->altura_m, (int) $i->quantidade];
        if ($l === $largura && $a === $altura && $q === $quantidade) {
            return self::acabamentosEscolhidos($i);
        }
        $nomes = array_column($i->acabamentos_json ?? [], 'nome', 'acabamento_id');
        $recursos = app(RecursosDaGrafica::class);
        $ilhoses = fn (float $l, float $a, int $q) => (int) ceil(round(2 * ($l + $a) / 0.5, 6)) * $q;

        return array_map(function (array $e) use ($i, $recursos, $nomes, $ilhoses, $l, $a, $q, $largura, $altura, $quantidade) {
            if (isset($e['metros']) && abs($e['metros'] - round(2 * ($l + $a) * $q, 3)) < 0.0005) {
                unset($e['metros']); // a calculadora usa a volta da peça nova
            } elseif (isset($e['quantidade'])) {
                $n = (float) $e['quantidade'];
                $ehIlhos = $recursos->ilhosAutomatico((int) $i->business_id, (string) ($nomes[$e['acabamento_id']] ?? ''));
                $e['quantidade'] = $ehIlhos && $n === (float) $ilhoses($l, $a, $q) ? (float) $ilhoses($largura, $altura, $quantidade) : ($n === (float) $q ? (float) $quantidade : $n);
            }

            return $e;
        }, self::acabamentosEscolhidos($i));
    }

    /** Opções de preço marcadas na peça (dificuldade, tipo de impressão). @return list<int> */
    public static function regrasEscolhidas(OrcamentoItem $i): array
    {
        return array_values(array_unique(array_map(fn (array $a) => (int) $a['regra_id'], array_filter($i->acabamentos_json ?? [],
            fn (array $a) => in_array($a['tipo'] ?? '', ['regra_dificuldade', 'regra_impressao', 'regra_estrutura', 'regra_led'], true)))));
    }

    private static function dia(mixed $v): ?string
    {
        return $v === null ? null : Carbon::parse($v)->toDateString();
    }

    private static function chave(object $i): string
    {
        return $i->material_id.'|'.mb_strtolower(trim((string) $i->descricao));
    }

    private static function cent(mixed $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    private static function reais(int $c): string
    {
        return ($c < 0 ? '-' : '').sprintf('%d.%02d', intdiv(abs($c), 100), abs($c) % 100);
    }
}
