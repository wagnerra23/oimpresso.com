<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * O bloco "quando o combinado muda" da ficha da OS (US-COMVIS-024..030). Só lê. Traz apenas o que a empresa ligou,
 * e o histórico do que já aconteceu (que aparece mesmo se a função for desligada depois).
 *
 * Valor a cobrar só para quem vê orçamento, custo de terceiro só para quem cuida do custo: quem não pode recebe
 * nulo, e não um valor escondido na página. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class MudancasDaFicha
{
    public function __construct(
        private readonly RecursosDaGrafica $recursos,
        private readonly EntregasDaOs $entregas,
    ) {}

    /** @return array<string, mixed> */
    public function montar(int $businessId, int $osId, bool $veValor, bool $veCusto): array
    {
        $ligado = $this->recursos->daEmpresa($businessId);
        $dia = fn ($v) => $v === null ? null : Carbon::parse($v)->toDateString();
        $da = fn (string $tabela) => DB::table($tabela)->where($tabela.'.business_id', $businessId)->where($tabela.'.os_id', $osId);

        $fotos = ! $ligado['envelopamento'] ? collect() : collect(app(FotosDeCampo::class)->listar($businessId, 'peca', $da('comvis_pecas_do_cliente')->pluck('id')->map(fn ($i) => (int) $i)->all()))->groupBy('dono_id');

        $naOs = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->first();

        return [
            'ligado' => $ligado,
            'historico' => $da('comvis_os_mudancas')->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'comvis_os_mudancas.user_id')->where('u.business_id', $businessId))
                ->orderByDesc('comvis_os_mudancas.id')->limit(50)
                ->get(['comvis_os_mudancas.id', 'comvis_os_mudancas.tipo', 'comvis_os_mudancas.motivo', 'comvis_os_mudancas.responsavel', 'comvis_os_mudancas.valor_cobrar', 'comvis_os_mudancas.created_at', 'comvis_os_mudancas.dados_json', 'u.first_name'])
                ->map(fn ($m) => ['id' => (int) $m->id, 'tipo' => (string) $m->tipo, 'rotulo' => MudancaDaOs::TIPOS[$m->tipo] ?? (string) $m->tipo, 'motivo' => (string) $m->motivo,
                    'detalhe' => self::detalhe(json_decode((string) $m->dados_json, true) ?: [], $veValor),
                    'responsavel' => $m->responsavel, 'valor_cobrar' => $veValor && (float) $m->valor_cobrar > 0 ? (float) $m->valor_cobrar : null,
                    'quando' => Carbon::parse($m->created_at)->toIso8601String(), 'quem' => $m->first_name])->all(),
            'versao_aberta' => $ligado['mudar_aceito'] && $veValor
                ? DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('os_alterada_id', $osId)->whereNull('deleted_at')
                    ->whereIn('status', AceiteDoOrcamento::ABERTOS)->first(['id', 'numero', 'versao'])
                : null,
            'terceiros' => ! $ligado['terceiros'] ? [] : $da('comvis_terceiros')
                ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'comvis_terceiros.fornecedor_id')->where('c.business_id', $businessId))
                ->orderBy('comvis_terceiros.id')->select('comvis_terceiros.*', 'c.name as fornecedor')->get()
                ->map(fn ($t) => ['id' => (int) $t->id, 'tipo' => (string) $t->tipo, 'descricao' => (string) $t->descricao, 'fornecedor' => $t->fornecedor,
                    'custo' => $veCusto ? (float) $t->custo : null, 'prometido_para' => $dia($t->prometido_para), 'situacao' => (string) $t->situacao, 'motivo' => $t->motivo,
                    'atrasado' => $t->tipo === 'servico' && $t->situacao === 'enviado' && $t->prometido_para !== null && $dia($t->prometido_para) < Carbon::today()->toDateString(),
                    'refaz_id' => $t->refaz_id !== null ? (int) $t->refaz_id : null])->all(),
            'fornecedores' => ! $ligado['terceiros'] ? [] : DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')
                ->orderBy('name')->limit(300)->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->all(),
            'saldo' => $ligado['entregas'] ? $this->saldo($businessId, $osId) : [],
            'entregas' => ! $ligado['entregas'] ? [] : $da('comvis_entregas')->orderByDesc('id')->limit(50)->get(['id', 'tipo', 'recebido_por', 'volumes', 'observacoes', 'created_at', 'transportadora', 'rastreio'])
                ->map(fn ($e) => ['id' => (int) $e->id, 'tipo' => (string) $e->tipo, 'pecas' => $this->pecasDaEntrega($businessId, (int) $e->id), 'recebido_por' => $e->recebido_por, 'volumes' => (int) $e->volumes, 'transportadora' => $e->transportadora, 'rastreio' => $e->rastreio,
                    'observacoes' => $e->observacoes, 'quando' => Carbon::parse($e->created_at)->toIso8601String()])->all(),
            'prateleira' => $ligado['entregas'] ? DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('prateleira') : null,
            // US-COMVIS-082 e 083: o que falta para produzir e o que saiu do estoque; nulo com a função desligada.
            'liberacao' => ($l = app(LiberacaoDaOs::class)->daOs($businessId, $osId)) === null || $veValor ? $l : ['sinal' => $l['sinal'] === null ? null : ['pct' => $l['sinal']['pct'], 'exigido' => null, 'pago' => null]] + $l,
            'segura_impressao' => $naOs === null ? null : (app(LiberacaoDaOs::class)->seguraImpressao($businessId, $naOs) ?? (in_array($naOs->status_etapa, ['concluida', 'cancelada'], true) ? null : app(ReservaDeMaterialDaOs::class)->segura($businessId, $osId))),
            // US-COMVIS-085 e 086: o material guardado para a OS e o metro real da bobina; nulo com a função desligada ou a OS encerrada.
            'reserva' => $naOs === null || in_array($naOs->status_etapa, ['concluida', 'cancelada'], true) || ! app(ReservaDeMaterialDaOs::class)->ligada($businessId) ? null : app(ReservaDeMaterialDaOs::class)->situacao($businessId, $osId),
            'bobina' => app(MetroDaBobina::class)->daOs($businessId, $osId, $veCusto),
            // US-COMVIS-084: entregue com a função ligada e sem venda; a ficha avisa e deixa tentar de novo.
            'venda_nao_nasceu' => $naOs !== null && app(OsViraVenda::class)->faltouNascer($businessId, $naOs),
            'consumo' => ! $ligado['baixa_estoque'] ? null : app(BaixaDeMaterial::class)->daOs($businessId, $osId, $veCusto),
            // Dia a dia (US-COMVIS-035..038)
            'parada' => $this->parada($businessId, $osId),
            'motivos_de_parada' => $ligado['espera_cliente'] ? EsperaDoCliente::MOTIVOS : [],
            // O que o orçamento deixou por conta do cliente (US-COMVIS-067): quem produz e instala confere aqui.
            'por_conta_cliente' => $this->porContaDoCliente($businessId, $osId),
            'arte' => ! $ligado['alteracao_arte'] ? null : ['feitas' => EsperaDoCliente::alteracoes($businessId, $osId),
                'limite' => ($a = RegrasDePreco::daEmpresa($businessId)?->alteracaoDeArte()) === null ? null : $a['limite'], 'valor' => $veValor ? ($a['valor'] ?? null) : null],
            'retalhos' => $ligado['retalhos'] ? app(RetalhosDaGrafica::class)->paraAOs($businessId, $osId) : [],
            'retalhos_usados' => $ligado['retalhos'] ? app(RetalhosDaGrafica::class)->usadosNaOs($businessId, $osId) : [],
            'materiais_da_os' => ! $ligado['retalhos'] ? [] : DB::table('comvis_os_itens as i')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
                ->where('i.business_id', $businessId)->where('i.os_id', $osId)->distinct()->orderBy('m.nome')->get(['m.id', 'm.nome'])->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome])->all(),
            'pecas_do_cliente' => ! $ligado['pecas_do_cliente'] ? [] : $da('comvis_pecas_do_cliente')->orderBy('id')->get()
                ->map(fn ($p) => ['id' => (int) $p->id, 'descricao' => (string) $p->descricao, 'placa' => $p->placa, 'estado' => (string) $p->estado, 'conferido_com' => (string) $p->conferido_com,
                    'dano' => $p->dano, 'devolvida_em' => $dia($p->devolvida_em), 'devolvida_a' => $p->devolvida_a, 'recebida_em' => $dia($p->created_at)]
                    + ($ligado['envelopamento'] ? $this->veiculo($p, $fotos) : []))->all(),
            'conferir_devolucao' => $ligado['envelopamento'] ? Envelopamento::CONFERIR : [],
            'cuidados' => $ligado['envelopamento'] ? Envelopamento::CUIDADOS : null,
            'garantia' => $ligado['garantia'] ? $this->garantia($businessId, $osId) : [],
            // US-COMVIS-060: o que a IA achou no texto de cada arte; nulo com a função desligada.
            'artes_revisadas' => $ligado['ia_arte'] ? (object) app(Automacao\LeituraComIa::class)->doArquivos($businessId, $osId) : null,
            'arquivos_conferidos' => $ligado['conferir_arquivo'] ? app(ArquivosDaOs::class)->conferidos($businessId, $osId) : [],
            // Gráfica média e grande (US-COMVIS-039..049)
            'urgente' => $ligado['painel_producao'] ? (bool) DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('urgente') : null,
            'motivos_de_refugo' => $ligado['painel_producao'] || $ligado['baixa_estoque'] ? NumerosDaProducao::MOTIVOS : [],
            'combinado' => $ligado['combinado_cliente'] ? $this->combinado($businessId, $osId, $veValor) : null,
            'laudos' => $ligado['laudo'] ? ['feitos' => app(LaudoDaOs::class)->daOs($businessId, $osId), 'sugeridas' => LaudoDaOs::SUGERIDAS] : null,
            'dados_variaveis' => ! $ligado['dado_variavel'] ? null : DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $osId)->orderBy('ordem')->orderBy('id')->get(['id', 'descricao'])
                ->map(fn ($i) => ['id' => (int) $i->id, 'descricao' => (string) $i->descricao] + app(DadoVariavel::class)->resumo($businessId, (int) $i->id))->all(),
            // Cobrar por entrega depende da venda da OS ligada: sem ela o botão só daria recusa.
            'cobra_entrega' => $ligado['faturar_partes'] && OsViraVenda::ligadoNaOs($businessId, $osId),
            'faturado' => $ligado['faturar_partes'] && $veValor ? DB::table('comvis_faturas_parciais')->where('business_id', $businessId)->where('os_id', $osId)->orderBy('id')->get(['entrega_id', 'transaction_id', 'valor'])
                ->map(fn ($f) => ['entrega_id' => (int) $f->entrega_id, 'venda_id' => (int) $f->transaction_id, 'valor' => (float) $f->valor])->all() : null,
            // US-COMVIS-054: onde a OS é produzida e as unidades da empresa.
            'unidades' => ! $ligado['outra_unidade'] ? null : ['atual' => ($u = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('producao_location_id')) === null ? null : (int) $u,
                'opcoes' => DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])->all()],
            'pendencias' => ! $ligado['pendencias'] ? [] : $da('comvis_os_pendencias')->orderBy('id')->get(['id', 'tipo', 'descricao', 'validade', 'resolvida_em', 'numero', 'responsavel', 'hora_de', 'hora_ate', 'resolvida_por'])
                ->map(fn ($p) => ['id' => (int) $p->id, 'tipo' => (string) $p->tipo, 'descricao' => (string) $p->descricao, 'validade' => $dia($p->validade), 'resolvida' => $p->resolvida_em !== null, 'numero' => $p->numero, 'responsavel' => $p->responsavel, 'horario' => $p->hora_de === null ? null : "{$p->hora_de} às {$p->hora_ate}", 'hora_de' => $p->hora_de, 'hora_ate' => $p->hora_ate,
                    'resolvida_por' => $p->resolvida_por === null ? null : (trim((string) DB::table('users')->where('business_id', $businessId)->where('id', $p->resolvida_por)->selectRaw("concat_ws(' ', first_name, last_name) as n")->value('n')) ?: null), 'resolvida_em' => $dia($p->resolvida_em),
                    'arquivo' => $p->tipo === 'documento' && DB::table('comvis_fotos')->where('business_id', $businessId)->where('dono', 'documento')->where('dono_id', $p->id)->exists()])->all(),
        ];
    }

    /** @return array<string, mixed> vistoria, vaga e devolução de um veículo (US-COMVIS-068) */
    private function veiculo(object $p, \Illuminate\Support\Collection $fotos): array
    {
        $iso = fn ($v) => $v === null ? null : Carbon::parse($v)->toIso8601String();

        return ['km' => $p->km === null ? null : (int) $p->km, 'vistoria_por' => $p->vistoria_por, 'vistoria_em' => $iso($p->vistoria_em), 'devolver_em' => $iso($p->devolver_em),
            'atrasado' => $p->devolvida_em === null && Envelopamento::atrasado($p->devolver_em), 'vaga' => $p->vaga, 'vaga_de' => $iso($p->vaga_de), 'vaga_ate' => $iso($p->vaga_ate),
            'cuidados' => json_decode((string) $p->devolucao_json, true)['cuidados'] ?? null,
            'fotos' => ($fotos[(int) $p->id] ?? collect())->where('momento', '!=', 'assinatura')->values()->all()];
    }

    /** @return list<string> uma linha por item */
    private function porContaDoCliente(int $businessId, int $osId): array
    {
        $texto = (string) DB::table('comvis_os as o')->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->where('o.id', $osId)->value('q.por_conta_cliente');

        return array_values(array_filter(array_map('trim', preg_split('/\R/', $texto) ?: []), fn (string $l) => $l !== ''));
    }

    /** O antes e o depois de uma mudança, em uma frase. Valor só para quem vê preço. @param array<string, mixed> $d */
    private static function detalhe(array $d, bool $veValor): ?string
    {
        $reais = fn (mixed $v) => 'R$ '.number_format(abs((float) $v), 2, ',', '.');
        if (isset($d['avisar']) && is_array($d['avisar']) && $d['avisar'] !== []) {
            return 'avisar '.implode(', ', array_map('strval', $d['avisar']));
        }
        if (isset($d['faltava']) || isset($d['desfeito'])) {
            return ! $veValor ? null : (isset($d['faltava']) ? 'faltavam '.$reais($d['faltava']) : $reais($d['desfeito']).' em '.($d['forma'] ?? 'outra forma'));
        }
        $quando = fn (mixed $v) => is_string($v) && $v !== '' ? Carbon::parse($v)->format('d/m/Y H:i') : null;
        $dia = fn (mixed $v) => is_string($v) && $v !== '' ? Carbon::parse($v)->format('d/m/Y') : null;
        $de = $quando($d['de']['inicio'] ?? null);
        $para = $quando($d['para']['inicio'] ?? null);
        $prazoDe = $dia($d['prazo_de'] ?? $d['de']['prazo'] ?? null);
        $prazoPara = $dia($d['prazo_para'] ?? $d['para']['prazo'] ?? null);

        return match (true) {
            $de !== null && $para !== null => "de {$de} para {$para}",
            $de !== null => "era {$de}",
            $prazoDe !== null && $prazoPara !== null && $prazoDe !== $prazoPara => "prazo de {$prazoDe} para {$prazoPara}",
            default => null,
        };
    }

    /** OS entregue de uma vez, sem registrar entrega: tudo saiu com ela, não "falta 1". @return list<array<string, mixed>> */
    private function saldo(int $businessId, int $osId): array
    {
        $pecas = array_values($this->entregas->saldo($businessId, $osId));
        $deUmaVez = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('status_etapa') === 'concluida'
            && ! DB::table('comvis_entregas')->where('business_id', $businessId)->where('os_id', $osId)->exists();

        return $deUmaVez ? array_map(fn (array $p) => ['entregue' => $p['quantidade'], 'falta' => 0] + $p, $pecas) : $pecas;
    }

    /** O que saiu (ou voltou) nesta entrega. @return list<array{descricao: string, quantidade: int}> */
    private function pecasDaEntrega(int $businessId, int $entregaId): array
    {
        return DB::table('comvis_entrega_itens as ei')->join('comvis_os_itens as i', fn ($j) => $j->on('i.id', '=', 'ei.os_item_id')->on('i.business_id', '=', 'ei.business_id'))
            ->where('ei.business_id', $businessId)->where('ei.entrega_id', $entregaId)->orderBy('i.ordem')->orderBy('i.id')->get(['i.descricao', 'ei.quantidade'])
            ->map(fn ($p) => ['descricao' => (string) $p->descricao, 'quantidade' => (int) $p->quantidade])->all();
    }

    /** O combinado com o cliente desta OS (US-COMVIS-043). A multa só para quem vê valor. @return array<string, mixed> */
    private function combinado(int $businessId, int $osId, bool $veValor): array
    {
        $o = DB::table('comvis_os as o')->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->where('o.id', $osId)->first(['q.contato_id', 'q.entregar_a', 'q.entregar_endereco', 'q.pedido_cliente', 'q.parcelas_dias']);
        $com = app(CombinadoComCliente::class);

        return ['parcelas' => $veValor ? array_values(array_map('intval', array_filter(explode(',', (string) $o?->parcelas_dias), fn (string $d) => trim($d) !== ''))) : [], 'entregar_a' => $o?->entregar_a, 'entregar_endereco' => $o?->entregar_endereco, 'pedido_cliente' => $o?->pedido_cliente,
            'padroes' => $com->padroes($businessId, $o?->contato_id === null ? null : (int) $o->contato_id), 'multa' => $veValor ? $com->multa($businessId, $osId) : null];
    }

    /** O motivo diz tudo o que falta: arte e sinal juntos, e não só o primeiro. @return array{desde: string, dias: int, motivo: string, passou_do_limite: bool}|null */
    private function parada(int $businessId, int $osId): ?array
    {
        $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->first(['parada_desde', 'parada_motivo', 'status_etapa']);
        if ($os?->parada_desde === null) {
            return null;
        }
        $dias = (int) Carbon::parse($os->parada_desde)->diffInDays(Carbon::today());
        $falta = in_array($os->parada_motivo, ['arte', 'sinal'], true) && $os->status_etapa === 'arte' ? app(LiberacaoDaOs::class)->daOs($businessId, $osId)['falta'] ?? [] : [];

        return ['desde' => Carbon::parse($os->parada_desde)->toDateString(), 'dias' => $dias, 'motivo' => count($falta) > 1 ? 'Falta aprovar a arte e pagar o sinal' : EsperaDoCliente::MOTIVOS[$os->parada_motivo] ?? EsperaDoCliente::MOTIVOS['outro'],
            'passou_do_limite' => $dias > EsperaDoCliente::DIAS_LIMITE];
    }

    /** Até quando vale a garantia de cada peça da OS entregue, pelo prazo do material. @return list<array{descricao: string, vale_ate: string, vencida: bool}> */
    private function garantia(int $businessId, int $osId): array
    {
        return DB::table('comvis_os_itens as i')->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))
            ->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->where('i.os_id', $osId)->where('o.status_etapa', 'concluida')->whereNotNull('o.data_conclusao')->where('m.garantia_meses', '>', 0)
            ->orderBy('i.ordem')->orderBy('i.id')->get(['i.descricao', 'o.data_conclusao', 'm.garantia_meses'])
            ->map(function ($i) {
                $ate = Carbon::parse($i->data_conclusao)->addMonthsNoOverflow((int) $i->garantia_meses);

                return ['descricao' => (string) $i->descricao, 'vale_ate' => $ate->toDateString(), 'vencida' => $ate->lt(Carbon::today())];
            })->all();
    }
}
