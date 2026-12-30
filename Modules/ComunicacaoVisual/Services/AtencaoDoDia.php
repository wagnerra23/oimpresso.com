<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Instalacao;

/**
 * O que pede atenção na rua (US-COMVIS-077), com a função "atencao_do_dia" ligada: as instalações e visitas do dia, a
 * instalação que a produção ameaça, o que vence, o terceiro que atrasou e o lembrete da véspera com o texto pronto.
 *
 * Tudo sai do que já está gravado: sem dado, não há linha. Só leitura, sem IA, e nada é enviado a ninguém: o texto é para
 * a pessoa mandar. Cada assunto só aparece com a função dele ligada. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class AtencaoDoDia
{
    /** Quantos dias antes do vencimento o aviso aparece. */
    public const ANTES = ['documento' => 30, 'treinamento' => 30, 'parceiro' => 30, 'contrato' => 45, 'ponto' => 60];

    private const ETAPAS = ['arte' => 'na arte', 'producao' => 'em produção', 'finalizando' => 'no acabamento'];

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly EquipeDeRua $rua) {}

    /** @return array{dia: string, hoje: list<array<string, mixed>>, avisos: list<array{tipo: string, nivel: string, titulo: string, acao: string, link: ?string, texto: ?string, telefone: ?string}>, lembretes: list<array<string, mixed>>} */
    public function montar(int $businessId, ?Carbon $dia = null, bool $veValor = false): array
    {
        $hoje = ($dia ?? Carbon::today())->copy()->startOfDay();
        $avisos = [...$this->ameacadas($businessId, $hoje), ...$this->terceirosAtrasados($businessId, $hoje), ...$this->chamadosEstourados($businessId), ...$this->prontasSemDia($businessId), ...$this->comSaldo($businessId, $veValor), ...$this->canceladas($businessId, $veValor), ...$this->extrasEsperando($businessId), ...$this->danosAbertos($businessId), ...$this->instaladasAbertas($businessId, $hoje), ...$this->vencendo($businessId, $hoje)];
        usort($avisos, fn ($a, $b) => ($a['nivel'] === 'agora' ? 0 : 1) <=> ($b['nivel'] === 'agora' ? 0 : 1));

        return ['dia' => $hoje->toDateString(), 'hoje' => $this->rua->dia($businessId, null, $hoje->copy())['itens'], 'avisos' => $avisos, 'lembretes' => $this->lembretes($businessId, $hoje)];
    }

    /**
     * Instalação dos próximos 7 dias que alguma coisa ameaça, com a causa e o que fazer; e a que passou do dia.
     *
     * @return list<array<string, mixed>>
     */
    public function ameacadas(int $businessId, Carbon $hoje): array
    {
        $linhas = DB::table('cv_instalacoes as i')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'i.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->whereNull('i.deleted_at')->whereNull('o.deleted_at')->whereIn('i.status', ['agendada', 'em_execucao', Instalacao::A_REMARCAR])
            ->where('i.data_agendada', '<', $hoje->copy()->addDays(8))->orderBy('i.data_agendada')
            ->get(['i.id', 'i.os_id', 'i.ida', 'i.status', 'i.data_agendada', 'i.data_fim', 'i.exige_json', 'i.equipe_user_ids_json', 'o.numero', 'o.status_etapa', 'o.parada_desde']);
        $os = $linhas->pluck('os_id')->all();
        // Função desligada não ameaça: sem ela não há rota para dar baixa no serviço de terceiro.
        $terceiros = $this->recursos->ligado($businessId, 'terceiros')
            ? DB::table('comvis_terceiros')->where('business_id', $businessId)->whereIn('os_id', $os)->whereIn('situacao', ['enviado', 'com_defeito'])->get(['id', 'os_id', 'descricao', 'situacao', 'prometido_para', 'refaz_id'])->groupBy('os_id') : collect();
        $pendencias = $this->recursos->ligado($businessId, 'pendencias')
            ? DB::table('comvis_os_pendencias')->where('business_id', $businessId)->whereIn('os_id', $os)->whereNull('resolvida_em')->whereIn('tipo', ['local', 'documento'])->get(['os_id', 'descricao'])->groupBy('os_id') : collect();
        $faltou = DB::table('comvis_os_mudancas')->where('business_id', $businessId)->whereIn('instalacao_id', $linhas->pluck('id'))->whereIn('tipo', ['instalacao_incompleta', 'visita_improdutiva'])->orderBy('id')->get(['instalacao_id', 'tipo', 'motivo'])->keyBy('instalacao_id');
        $saida = [];
        foreach ($linhas as $i) {
            $inicio = Carbon::parse($i->data_agendada);
            $quando = $this->quando($inicio, $hoje);
            $link = "/comunicacao-visual/instalacoes/{$i->id}";
            if ($i->status === Instalacao::A_REMARCAR && ($f = $faltou->get($i->id)) !== null) {
                $saida[] = $this->aviso('instalacao_atrasada', 'agora', 'A instalação da '.NumeroDaOs::com($i->numero).($f->tipo === 'instalacao_incompleta' ? ' foi feita em parte. Falta: ' : ' não saiu: ').rtrim((string) $f->motivo, '.').'.', 'Marque o dia para terminar.', $link);

                continue;
            }
            if (Carbon::parse($i->data_fim ?? $i->data_agendada)->lt($hoje) || $i->status === Instalacao::A_REMARCAR) {
                $saida[] = $this->aviso('instalacao_atrasada', 'agora', "A instalação da ".NumeroDaOs::com($i->numero)." era {$quando} e não foi concluída.", 'Conclua ou marque outro dia.', $link);

                continue;
            }
            $causas = [];
            if ($i->ida === 'instalacao' && isset(self::ETAPAS[$i->status_etapa])) {
                $causas[] = $i->parada_desde !== null ? 'a OS está parada esperando o cliente' : 'a OS ainda está '.self::ETAPAS[$i->status_etapa];
            }
            foreach ($terceiros->get($i->os_id, collect()) as $t) {
                if ($t->situacao === 'com_defeito') {
                    $terceiros->get($i->os_id)->contains('refaz_id', $t->id) || $causas[] = "\"{$t->descricao}\" voltou do terceiro com defeito";
                } elseif ($t->prometido_para === null || $t->prometido_para >= $inicio->toDateString()) {
                    $causas[] = "\"{$t->descricao}\" ainda está no terceiro".($t->prometido_para ? ', prometido para '.Carbon::parse($t->prometido_para)->format('d/m') : ', sem data prometida');
                } elseif ($t->prometido_para < $hoje->toDateString()) {
                    $causas[] = "\"{$t->descricao}\" não voltou do terceiro no prazo";
                }
            }
            foreach ($pendencias->get($i->os_id, collect()) as $p) {
                $causas[] = "falta \"{$p->descricao}\"";
            }
            try {
                app(TreinamentosDaEquipe::class)->exigir($businessId, array_map('intval', json_decode((string) $i->equipe_user_ids_json, true) ?: []), json_decode((string) $i->exige_json, true) ?: [], Carbon::parse($i->data_fim ?? $i->data_agendada));
            } catch (\DomainException $e) {
                $causas[] = lcfirst(rtrim(explode('. Cadastre', $e->getMessage())[0], '.')); // onde cadastrar já é o link do aviso de treinamento
            }
            // Produção com folga não é ameaça: só avisa na véspera, ou até 3 dias antes quando ainda nem saiu da arte.
            $dias = (int) $hoje->diffInDays($inicio->copy()->startOfDay());
            if (count($causas) === 1 && $i->parada_desde === null && isset(self::ETAPAS[$i->status_etapa]) && str_starts_with($causas[0], 'a OS ainda') && $dias > ($i->status_etapa === 'arte' ? 3 : 1)) {
                continue;
            }
            if ($causas !== []) {
                $saida[] = $this->aviso('instalacao_ameacada', $dias <= 1 ? 'agora' : 'logo', "A instalação da ".NumeroDaOs::com($i->numero)." é {$quando}, mas ".implode('; ', $causas).'.', 'Resolva a causa ou remarque antes de a equipe sair.', $link);
            }
        }

        return $saida;
    }

    /** Terceiro que não devolveu no prazo, com o texto de cobrança pronto. Só com a função `terceiros` ligada (US-COMVIS-027). @return list<array<string, mixed>> */
    public function terceirosAtrasados(int $businessId, Carbon $hoje): array
    {
        return ! $this->recursos->ligado($businessId, 'terceiros') ? [] : DB::table('comvis_terceiros as t')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 't.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 't.os_id')->on('o.business_id', '=', 't.business_id'))
            ->leftJoin('contacts as f', fn ($j) => $j->on('f.id', '=', 't.fornecedor_id')->on('f.business_id', '=', 't.business_id'))
            ->where('t.business_id', $businessId)->where('t.situacao', 'enviado')->whereNotNull('t.prometido_para')->where('t.prometido_para', '<', $hoje->toDateString())->whereNull('o.deleted_at')->whereNotIn('o.status_etapa', ['concluida', 'cancelada'])
            ->orderBy('t.prometido_para')->get(['t.descricao', 't.prometido_para', 't.os_id', 'o.numero', 'f.name', 'f.mobile'])
            ->map(function ($t) use ($hoje) {
                $dias = (int) Carbon::parse($t->prometido_para)->diffInDays($hoje);
                $quem = $t->name ?: 'O terceiro';

                return $this->aviso('terceiro_atrasado', 'agora', "{$quem} não devolveu \"{$t->descricao}\" da ".NumeroDaOs::com($t->numero).": ".($dias === 1 ? '1 dia' : "{$dias} dias").' de atraso.', 'Cobre a entrega ou refaça em outro lugar.', "/comunicacao-visual/ordens/{$t->os_id}",
                    'Olá'.($t->name ? ', '.$t->name : '').". O serviço \"{$t->descricao}\" estava combinado para ".Carbon::parse($t->prometido_para)->format('d/m').'. Consegue me dizer que dia fica pronto?', $t->mobile);
            })->all();
    }

    /** Tudo instalado desde ontem ou antes, e a OS continua aberta: sem fechar, ela não vira venda nem conta garantia. @return list<array<string, mixed>> */
    public function instaladasAbertas(int $businessId, Carbon $hoje): array
    {
        return DB::table('comvis_os as o')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'o'))->where('o.business_id', $businessId)->whereNull('o.deleted_at')->where('o.status_etapa', 'instalacao')
            ->whereExists(fn ($q) => $q->from('cv_instalacoes as i')->whereColumn('i.os_id', 'o.id')->where('i.business_id', $businessId)->whereNull('i.deleted_at')->where('i.ida', 'instalacao')->where('i.status', 'concluida')->where('i.data_realizada', '<', $hoje))
            ->whereNotExists(fn ($q) => $q->from('cv_instalacoes as x')->whereColumn('x.os_id', 'o.id')->where('x.business_id', $businessId)->whereNull('x.deleted_at')->whereNotIn('x.status', ['concluida', 'cancelada']))
            ->orderBy('o.id')->limit(50)->get(['o.id', 'o.numero'])
            ->map(fn ($o) => $this->aviso('instalada_aberta', 'logo', "A ".NumeroDaOs::com($o->numero)." já foi instalada e continua aberta.", 'Confira e conclua a OS.', "/comunicacao-visual/ordens/{$o->id}"))->all();
    }

    /** Pedido instalado ou entregue e ainda com saldo: o melhor dia de cobrar é o da entrega (US-COMVIS-081). A tela é de toda a equipe: o valor só vai na linha de quem vê orçamento. @return list<array<string, mixed>> */
    public function comSaldo(int $businessId, bool $veValor = false): array
    {
        return ! $this->recursos->ligado($businessId, 'saldo_da_os') ? [] : array_map(fn (array $o) => $this->aviso('saldo_a_cobrar', 'logo', "A ".NumeroDaOs::com($o['numero']).($o['cliente'] ? ", de {$o['cliente']}," : '').($o['entregue'] ? ' já foi entregue' : ' já foi instalada').' e ainda tem '.($veValor ? self::reais($o['saldo']) : 'saldo').' a receber.', 'Cobre o saldo ou registre o pagamento na OS.', "/comunicacao-visual/ordens/{$o['os_id']}",
            'Olá'.($o['cliente'] ? ', '.$o['cliente'] : '').($o['entregue'] ? '. O pedido da ' : '. A instalação da ').NumeroDaOs::com($o['numero']).($o['entregue'] ? ' foi entregue' : ' foi concluída').". Podemos acertar o saldo?", $o['telefone']), app(SaldoDaOs::class)->aCobrar($businessId));
    }

    /** OS cancelada com sinal a devolver, ou com o combinado ainda a receber (US-COMVIS-081). @return list<array<string, mixed>> */
    public function canceladas(int $businessId, bool $veValor = false): array
    {
        return ! $this->recursos->ligado($businessId, 'saldo_da_os') ? [] : array_map(fn (array $o) => $this->aviso($o['devolver'] ? 'a_devolver' : 'saldo_a_cobrar', $o['devolver'] ? 'agora' : 'logo', "A ".NumeroDaOs::com($o['numero']).($o['cliente'] ? ", de {$o['cliente']}," : '').' foi cancelada e '.($o['devolver'] ? 'há '.($veValor ? self::reais($o['valor']).' do cliente' : 'dinheiro do cliente').' para devolver.' : 'falta receber '.($veValor ? self::reais($o['valor']).' do valor combinado.' : 'o valor combinado.')),
            $o['devolver'] ? 'Devolva e registre na OS.' : 'Cobre ou registre o pagamento na OS.', "/comunicacao-visual/ordens/{$o['os_id']}", null, $o['telefone']), app(SaldoDaOs::class)->canceladasAAcertar($businessId));
    }

    /** Licença, autorização, treinamento, documento do terceirizado, contrato e peça no fim da vida útil. @return list<array<string, mixed>> */
    public function vencendo(int $businessId, Carbon $hoje): array
    {
        $ate = fn (string $tipo) => $hoje->copy()->addDays(self::ANTES[$tipo])->toDateString();
        $saida = [];
        $junta = function (string $data, string $titulo, string $acao, string $link) use (&$saida, $hoje) {
            $d = Carbon::parse($data);
            $saida[$data.'|'.count($saida)] = $this->aviso('vencendo', $d->lte($hoje->copy()->addDays(7)) ? 'agora' : 'logo', $titulo.($d->lt($hoje) ? ' venceu em ' : ' vence em ').$d->format('d/m/Y').'.', $acao, $link);
        };
        if ($this->recursos->ligado($businessId, 'pendencias')) {
            foreach (DB::table('comvis_os_pendencias as p')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'p.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'p.os_id')->on('o.business_id', '=', 'p.business_id'))->where('p.business_id', $businessId)->where('p.tipo', 'documento')
                ->whereNotNull('p.validade')->where('p.validade', '<=', $ate('documento'))->whereNotIn('o.status_etapa', ['concluida', 'cancelada'])->whereNull('o.deleted_at')->get(['p.descricao', 'p.validade', 'p.os_id', 'o.numero']) as $p) {
                $junta((string) $p->validade, "\"{$p->descricao}\", da ".NumeroDaOs::com($p->numero).",", 'Renove antes da instalação.', "/comunicacao-visual/ordens/{$p->os_id}");
            }
        }
        if ($this->recursos->ligado($businessId, 'treinamentos')) {
            foreach (app(TreinamentosDaEquipe::class)->listar($businessId) as $t) {
                $t['validade'] <= $ate('treinamento') && $junta($t['validade'], 'O treinamento de '.TreinamentosDaEquipe::TIPOS[$t['tipo']]." de {$t['nome']}", 'Marque a reciclagem.', '/comunicacao-visual/dia');
            }
        }
        if ($this->recursos->ligado($businessId, 'terceirizados')) {
            foreach (DB::table('comvis_parceiros')->where('business_id', $businessId)->where('ativo', true)->get(['nome', 'documentos_json']) as $p) {
                foreach (json_decode((string) $p->documentos_json, true) ?: [] as $doc => $validade) { // nome => validade, como Terceirizados grava
                    $validade <= $ate('parceiro') && $junta((string) $validade, "O documento {$doc} de {$p->nome}", 'Peça o novo: vencido, não dá para escalar.', '/comunicacao-visual/terceirizados');
                }
            }
        }
        if ($this->recursos->ligado($businessId, 'manutencao')) {
            foreach (DB::table('comvis_contratos')->where('business_id', $businessId)->where('ativo', true)->whereNotNull('fim')->whereBetween('fim', [$hoje->copy()->subDays(30)->toDateString(), $ate('contrato')])->get(['nome', 'fim']) as $c) {
                $junta((string) $c->fim, "O contrato \"{$c->nome}\"", 'Converse sobre a renovação.', '/comunicacao-visual/manutencao');
            }
        }
        if ($this->recursos->ligado($businessId, 'pontos_instalados')) {
            $porLocal = DB::table('comvis_pontos as p')->join('comvis_locais as l', fn ($j) => $j->on('l.id', '=', 'p.local_id')->on('l.business_id', '=', 'p.business_id'))->where('p.business_id', $businessId)->where('p.situacao', 'instalado')
                ->whereNotNull('p.instalado_em')->whereNotNull('p.vida_util_meses')->whereRaw('DATE_ADD(p.instalado_em, INTERVAL p.vida_util_meses MONTH) <= ?', [$ate('ponto')])->groupBy('p.local_id', 'l.nome')
                ->get(['p.local_id', 'l.nome', DB::raw('COUNT(*) as n'), DB::raw('MIN(DATE_ADD(p.instalado_em, INTERVAL p.vida_util_meses MONTH)) as em')]);
            foreach ($porLocal as $l) {
                $junta(substr((string) $l->em, 0, 10), ((int) $l->n === 1 ? 'A vida útil de 1 placa' : "A vida útil de {$l->n} placas")." em {$l->nome}", 'Ofereça a troca.', "/comunicacao-visual/pontos?local={$l->local_id}");
            }
        }
        ksort($saida);

        return array_values($saida);
    }

    /** Visita e instalação de amanhã, com o texto pronto para a pessoa mandar. @return list<array{tipo: string, id: int, cliente: ?string, telefone: ?string, inicio: string, texto: string}> */
    public function lembretes(int $businessId, Carbon $hoje): array
    {
        $empresa = (string) DB::table('business')->where('id', $businessId)->value('name');
        $amanha = $hoje->copy()->addDay();
        $itens = array_filter($this->rua->dia($businessId, null, $amanha)['itens'], fn ($i) => $i['situacao'] === 'agendada' && ! empty($i['cliente']) && Carbon::parse($i['inicio'])->isSameDay($amanha));
        $combinado = DB::table('cv_instalacoes as i')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'i.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->where('i.business_id', $businessId)->whereIn('i.id', array_column(array_filter($itens, fn ($i) => $i['tipo'] !== 'visita'), 'id'))->pluck('q.por_conta_cliente', 'i.id');

        return array_values(array_map(function (array $i) use ($empresa, $combinado) {
            $visita = $i['tipo'] === 'visita';
            $inicio = Carbon::parse($i['inicio']);
            $texto = "Olá, {$i['cliente']}. Aqui é da {$empresa}. Amanhã, {$inicio->format('d/m')}, entre {$inicio->format('H:i')} e ".Carbon::parse($i['fim'])->format('H:i').', '
                .($visita ? 'vamos fazer a visita para tirar as medidas' : ['garantia' => 'nossa equipe vai fazer o reparo da garantia', 'manutencao' => 'nossa equipe vai fazer a manutenção'][$i['tipo']] ?? 'nossa equipe vai fazer a instalação').($i['endereco'] ? " em {$i['endereco']}" : '').'.'
                .(! $visita && trim((string) ($combinado[$i['id']] ?? '')) !== '' ? ' Combinado do seu lado: '.rtrim(trim((string) $combinado[$i['id']]), '.').'.' : ' Por favor, deixe o acesso liberado.')
                .' Se algo mudou, me avise por aqui.';

            return ['tipo' => $i['tipo'], 'id' => $i['id'], 'cliente' => $i['cliente'], 'telefone' => $i['telefone'], 'inicio' => $inicio->toIso8601String(), 'texto' => $texto];
        }, $itens));
    }

    /** Uma frase com o dia, para o sino. Sem nada a dizer, nulo. */
    public function frase(int $businessId): ?string
    {
        $d = $this->montar($businessId);
        $conta = fn (int $n, string $um, string $varios) => $n === 0 ? null : ($n === 1 ? "1 {$um}" : "{$n} {$varios}");
        $hoje = new Collection($d['hoje']);
        $partes = array_filter([$conta($hoje->where('tipo', '!=', 'visita')->count(), 'ida da equipe hoje', 'idas da equipe hoje'), $conta($hoje->where('tipo', 'visita')->count(), 'visita hoje', 'visitas hoje'),
            $conta(count(array_filter($d['avisos'], fn ($a) => $a['nivel'] === 'agora')), 'aviso urgente', 'avisos urgentes'), $conta(count(array_filter($d['avisos'], fn ($a) => $a['nivel'] !== 'agora')), 'aviso para os próximos dias', 'avisos para os próximos dias')]);

        return $partes === [] ? null : 'Comunicação visual: '.implode(', ', $partes).'.';
    }

    /**
     * Serviço a mais que o cliente ainda não respondeu: a equipe espera por ele (US-COMVIS-065). Só com `equipe_de_rua` e
     * `extras_no_local` ligadas: sem a segunda não há rota para pedir outro link nem para cancelar o pedido.
     *
     * @return list<array<string, mixed>>
     */
    private function extrasEsperando(int $businessId): array
    {
        return ! $this->recursos->ligado($businessId, 'equipe_de_rua') || ! $this->recursos->ligado($businessId, 'extras_no_local') ? [] : DB::table('comvis_extras as e')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'e.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'e.os_id')->on('o.business_id', '=', 'e.business_id'))
            ->where('e.business_id', $businessId)->where('e.situacao', 'esperando')->whereNull('o.deleted_at')->whereNotIn('o.status_etapa', ['concluida', 'cancelada'])->orderBy('e.id')->limit(50)->get(['e.descricao', 'e.expira_em', 'e.instalacao_id', 'o.id', 'o.numero'])
            ->map(function ($e) {
                $venceu = Carbon::parse($e->expira_em)->isPast();

                return $this->aviso('extra_esperando', 'logo', "O cliente ainda não respondeu ao serviço a mais \"{$e->descricao}\", da ".NumeroDaOs::com($e->numero).'.', $venceu ? 'O link venceu: peça de novo.' : 'Lembre o cliente de abrir o link.',
                    $e->instalacao_id === null ? "/comunicacao-visual/ordens/{$e->id}" : "/comunicacao-visual/instalacoes/{$e->instalacao_id}");
            })->all();
    }

    /** Dano na obra sem acerto. OS cancelada também conta: o dano continua lá. @return list<array<string, mixed>> */
    private function danosAbertos(int $businessId): array
    {
        return ! $this->recursos->ligado($businessId, 'equipe_de_rua') ? [] : DB::table('comvis_ocorrencias as d')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'd.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'd.os_id')->on('o.business_id', '=', 'd.business_id'))
            ->where('d.business_id', $businessId)->where('d.tipo', 'dano')->whereNull('d.resolvida_em')->whereNull('o.deleted_at')->orderBy('d.id')->limit(50)->get(['d.descricao', 'd.instalacao_id', 'o.id', 'o.numero'])
            ->map(fn ($d) => $this->aviso('dano_aberto', 'logo', 'Dano sem acerto na '.NumeroDaOs::com($d->numero).': "'.mb_strimwidth((string) $d->descricao, 0, 60, '...').'".', 'Combine o acerto e registre.',
                $d->instalacao_id === null ? "/comunicacao-visual/ordens/{$d->id}" : "/comunicacao-visual/instalacoes/{$d->instalacao_id}"))->all();
    }

    /** O chamado que passou do prazo, e o que vence até amanhã. @return list<array<string, mixed>> */
    private function chamadosEstourados(int $businessId): array
    {
        return ! $this->recursos->ligado($businessId, 'manutencao') ? [] : DB::table('comvis_chamados as c')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'c.os_id', $businessId))->leftJoin('contacts as k', fn ($j) => $j->on('k.id', '=', 'c.contato_id')->on('k.business_id', '=', 'c.business_id'))->where('c.business_id', $businessId)
            ->whereNull('c.resolvido_em')->whereNotIn('c.situacao', ['cancelado', 'resolvido', 'orcado'])->whereNotNull('c.prazo_em')->where('c.prazo_em', '<', Carbon::today()->addDays(2))->orderBy('c.prazo_em')->get(['c.id', 'c.descricao', 'c.prazo_em', 'k.name'])
            ->map(fn ($c) => $this->aviso('chamado_estourado', 'agora', 'O chamado "'.mb_strimwidth((string) $c->descricao, 0, 60, '...').'"'.($c->name ? " de {$c->name}" : '').(Carbon::parse($c->prazo_em)->isPast() ? ' passou do prazo em ' : ' vence em ').Carbon::parse($c->prazo_em)->format('d/m H:i').'.', 'Marque a ida ou resolva.', '/comunicacao-visual/manutencao'))->all();
    }

    /** @return list<array<string, mixed>> */
    private function prontasSemDia(int $businessId): array
    {
        return DB::table('comvis_os as o')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'o'))->where('o.business_id', $businessId)->whereNull('o.deleted_at')->where('o.status_etapa', 'instalacao')->whereNotExists(fn ($q) => $q->from('cv_instalacoes as i')->whereColumn('i.os_id', 'o.id')
            ->whereColumn('i.business_id', 'o.business_id')->whereNull('i.deleted_at')->where('i.status', '!=', 'cancelada'))->orderBy('o.data_prazo')->limit(50)->get(['o.id', 'o.numero', 'o.data_prazo'])
            ->map(fn ($o) => $this->aviso('sem_dia', $o->data_prazo !== null && $o->data_prazo <= Carbon::today()->addDays(2)->toDateString() ? 'agora' : 'logo', "A ".NumeroDaOs::com($o->numero)." está pronta e sem dia de instalação".($o->data_prazo ? ', com prazo em '.Carbon::parse($o->data_prazo)->format('d/m') : '').'.', 'Marque o dia.', "/comunicacao-visual/agenda?os={$o->id}"))->all();
    }

    /** @return array{tipo: string, nivel: string, titulo: string, acao: string, link: ?string, texto: ?string, telefone: ?string} */
    private function aviso(string $tipo, string $nivel, string $titulo, string $acao, ?string $link, ?string $texto = null, ?string $telefone = null): array
    {
        return compact('tipo', 'nivel', 'titulo', 'acao', 'link', 'texto', 'telefone');
    }

    private static function reais(string $v): string
    {
        return 'R$ '.number_format((float) $v, 2, ',', '.');
    }

    private function quando(CarbonInterface $d, Carbon $hoje): string
    {
        return match (true) {
            $d->isSameDay($hoje) => 'hoje às '.$d->format('H:i'), $d->isSameDay($hoje->copy()->addDay()) => 'amanhã às '.$d->format('H:i'), default => 'em '.$d->format('d/m').' às '.$d->format('H:i')
        };
    }
}
