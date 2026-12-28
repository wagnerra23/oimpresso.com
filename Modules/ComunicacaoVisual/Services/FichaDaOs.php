<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Media;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController;

/**
 * Ficha da OS da gráfica (UC-CVOSF-01..07): tudo o que a produção precisa para fazer o trabalho, numa leitura.
 *
 *   - cabeçalho: número, etapa e próximos passos, prazo prometido, cliente, orçamento de origem, venda gerada;
 *   - peças: descrição, material, medidas, quantidade, área e acabamentos (copiadas do orçamento aprovado, sem preço);
 *   - arquivos: arte e foto do local, os mesmos do orçamento (copiados para a OS ao aprovar, UC-FLX-01);
 *   - instalações agendadas para a OS (a tela leva para a ficha de cada uma);
 *   - apontamentos de produção (início, fim, máquina, m² produzidos) e o que está aberto agora para quem olha.
 *
 * Só LÊ. Avançar etapa, apontar e agendar continuam nas rotas da API, que são quem decide o que pode.
 * Sem preço: a ficha vai para a produção; o valor fica no orçamento (link para quem vê orçamento).
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta, inclusive nos joins; OS de outra empresa = null.
 * `transactions`, `contacts`, `users` e `media` são tabelas do núcleo (leitura permitida).
 */
class FichaDaOs
{
    /** @return array<string, mixed>|null null = OS não existe nesta empresa */
    public function montar(int $businessId, int $osId, int $usuarioId): ?array
    {
        $os = DB::table('comvis_os as os')
            ->leftJoin('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'os.orcamento_id')
                ->where('orc.business_id', $businessId))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')
                ->where('c.business_id', $businessId))
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'os.transaction_id')
                ->where('t.business_id', $businessId))
            ->where('os.business_id', $businessId)
            ->whereNull('os.deleted_at')
            ->where('os.id', $osId)
            ->first(['os.id', 'os.numero', 'os.status_etapa', 'os.data_inicio', 'os.data_prazo', 'os.data_conclusao',
                'os.observacoes', 'orc.id as orcamento_id', 'orc.numero as orcamento_numero', 'orc.custo_instalacao', 'c.id as cliente_id', 'c.name as cliente',
                't.id as venda_id', 't.invoice_no as venda_numero']);
        if ($os === null) {
            return null;
        }

        $data = fn ($v) => $v ? Carbon::parse($v)->toDateString() : null;
        $hora = fn ($v) => $v ? Carbon::parse($v)->toIso8601String() : null;

        return [
            'os' => [
                'id' => (int) $os->id,
                'numero' => (string) $os->numero,
                'etapa' => (string) $os->status_etapa,
                'proximas' => OrdemController::proximas((string) $os->status_etapa),
                'inicio' => $data($os->data_inicio),
                'prazo' => $data($os->data_prazo),
                'concluida_em' => $data($os->data_conclusao),
                'observacoes' => $os->observacoes,
                'cliente' => $os->cliente,
                'cliente_id' => $os->cliente_id !== null ? (int) $os->cliente_id : null,
                // Vendeu instalação: o caminho de quem está pronta é instalar, não entregar no balcão.
                'vai_instalar' => (float) $os->custo_instalacao > 0,
            ],
            'orcamento' => $os->orcamento_id !== null
                ? ['id' => (int) $os->orcamento_id, 'numero' => (string) $os->orcamento_numero]
                : null,
            'venda' => $os->venda_id !== null
                ? ['id' => (int) $os->venda_id, 'numero' => (string) ($os->venda_numero ?: $os->venda_id)]
                : null,
            'itens' => $this->itens($businessId, $osId),
            'arquivos' => $this->arquivos($businessId, $osId),
            'instalacoes' => $this->instalacoes($businessId, $osId, $hora),
            'apontamentos' => $this->apontamentos($businessId, $osId, $hora),
            'meuApontamento' => $this->meuApontamento($businessId, $usuarioId, $hora),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function itens(int $businessId, int $osId): array
    {
        return DB::table('comvis_os_itens as i')
            ->leftJoin('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')
                ->where('m.business_id', $businessId))
            ->leftJoin('comvis_orcamento_itens as oi', fn ($j) => $j->on('oi.id', '=', 'i.orcamento_item_id')
                ->where('oi.business_id', $businessId))
            ->where('i.business_id', $businessId)
            ->where('i.os_id', $osId)
            ->orderBy('i.ordem')->orderBy('i.id')
            ->get(['i.id', 'i.orcamento_item_id', 'i.descricao', 'm.nome as material', 'i.largura_m', 'i.altura_m',
                'i.quantidade', 'i.area_m2', 'i.observacoes', 'oi.acabamentos_json', 'm.categoria', 'm.largura_bobina_m', 'm.chapa_largura_m'])
            ->map(fn ($i) => [
                'id' => (int) $i->id,
                'orcamento_item_id' => $i->orcamento_item_id !== null ? (int) $i->orcamento_item_id : null,
                'descricao' => (string) $i->descricao,
                'material' => $i->material,
                'largura_m' => $i->largura_m !== null ? (float) $i->largura_m : null,
                'altura_m' => $i->altura_m !== null ? (float) $i->altura_m : null,
                'quantidade' => (int) $i->quantidade,
                'area_m2' => $i->area_m2 !== null ? (float) $i->area_m2 : null,
                'observacoes' => $i->observacoes,
                'acabamentos' => self::nomesDosAcabamentos($i->acabamentos_json),
                'de_bobina' => self::deBobina($i),
            ])->values()->all();
    }

    /** Lona e vinil saem da bobina; chapa, letra e serviço, não. */
    private static function deBobina(object $i): bool
    {
        return (float) $i->largura_bobina_m > 0 || ((float) $i->chapa_largura_m <= 0 && preg_match('/lona|vinil|adesiv|tecido|papel|filme/i', (string) $i->categoria) === 1);
    }

    /** Linhas que só mudam o preço: quem produz não faz nada com elas (UC-CVOSF-11). */
    private const SO_PRECO = ['regra_preparo', 'regra_urgencia', 'regra_pedido_minimo'];

    /**
     * Nome de cada acabamento com a quantidade que a produção precisa ("Ilhós: 32 un.", "Bainha: 16 m").
     * Preço e valor ficam no orçamento. Item sem quantidade gravada, ou de tipo fixo, sai só com o nome.
     *
     * @return list<string>
     */
    public static function nomesDosAcabamentos(mixed $json): array
    {
        $lista = is_string($json) ? json_decode($json, true) : $json;
        if (! is_array($lista)) {
            return [];
        }

        return array_values(array_map(
            fn (array $a) => (string) ($a['nome'] ?? 'Acabamento').self::quantidadeDoAcabamento($a),
            array_filter($lista, fn ($a) => is_array($a) && ! in_array($a['tipo'] ?? '', self::SO_PRECO, true)),
        ));
    }

    /** @param array<string, mixed> $acabamento */
    private static function quantidadeDoAcabamento(array $acabamento): string
    {
        $unidade = ['unitario' => 'un.', 'm_linear' => 'm', 'emenda' => 'm', 'm2' => 'm²'][$acabamento['tipo'] ?? ''] ?? null;
        $base = (float) ($acabamento['base'] ?? 0);
        if ($unidade === null || $base <= 0) {
            return '';
        }

        return ': '.rtrim(rtrim(number_format($base, 3, ',', '.'), '0'), ',').' '.$unidade;
    }

    /** @return list<array{id: int, nome: string, url: string}> */
    public function arquivos(int $businessId, int $osId): array
    {
        // `media` não tem global scope: business_id explícito.
        return Media::query()->where('business_id', $businessId)
            ->where('model_type', Os::class)->where('model_id', $osId)
            ->orderBy('id')->get()
            ->map(fn (Media $m) => ['id' => (int) $m->id, 'nome' => (string) $m->display_name, 'url' => (string) $m->display_url])
            ->values()->all();
    }

    /** Quem vai (equipe ou terceirizado) e, na que espera nova data, o que ficou faltando. @return list<array<string, mixed>> */
    private function instalacoes(int $businessId, int $osId, \Closure $hora): array
    {
        $linhas = DB::table('cv_instalacoes as i')
            ->leftJoin('comvis_parceiros as p', fn ($j) => $j->on('p.id', '=', 'i.parceiro_id')->on('p.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)
            ->where('i.os_id', $osId)
            ->whereNull('i.deleted_at')
            ->orderBy('i.data_agendada')
            ->get(['i.id', 'i.data_agendada', 'i.data_fim', 'i.veiculo', 'i.status', 'i.equipe_user_ids_json', 'p.nome as terceirizado']);
        $equipe = fn (object $i): array => array_map('intval', json_decode((string) $i->equipe_user_ids_json, true) ?: []);
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $linhas->flatMap($equipe)->unique())->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $faltou = DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $osId)->whereIn('tipo', ['instalacao_incompleta', 'visita_improdutiva'])->orderBy('id')->get(['instalacao_id', 'tipo', 'motivo'])->keyBy('instalacao_id');

        return $linhas->map(function ($i) use ($hora, $equipe, $nomes, $faltou) {
            $f = $i->status === \Modules\ComunicacaoVisual\Entities\Instalacao::A_REMARCAR ? $faltou->get($i->id) : null;

            return [
                'id' => (int) $i->id,
                'inicio' => $hora($i->data_agendada),
                'fim' => $hora($i->data_fim),
                'veiculo' => $i->veiculo,
                'status' => (string) $i->status,
                'quem' => $i->terceirizado !== null ? "{$i->terceirizado} (terceirizado)" : (implode(', ', array_filter(array_map(fn (int $u) => $nomes[$u] ?? null, $equipe($i)))) ?: null),
                'faltou' => $f === null ? null : ($f->tipo === 'instalacao_incompleta' ? 'Uma parte já foi instalada. Falta: ' : 'A equipe foi e não instalou: ').$f->motivo,
            ];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function apontamentos(int $businessId, int $osId, \Closure $hora): array
    {
        $linhas = DB::table('comvis_apontamentos as a')
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'a.operador_id')->where('u.business_id', $businessId))
            ->leftJoin('comvis_orcamento_itens as i', fn ($j) => $j->on('i.id', '=', 'a.orcamento_item_id')->where('i.business_id', $businessId))
            ->where('a.business_id', $businessId)
            ->where('a.os_id', $osId)
            ->orderByDesc('a.iniciado_em')->orderByDesc('a.id')
            ->limit(50)
            // Do operador só o nome: `users` guarda documento e dados bancários (mesma regra do UC-CVAPT-01).
            ->get(['a.id', 'a.maquina', 'a.iniciado_em', 'a.finalizado_em', 'a.duracao_segundos', 'a.m2_produzido',
                'a.m2_orcado', 'a.m2_refugo', 'a.refugo_motivo', 'a.lote', 'a.observacoes', 'i.descricao as peca', 'u.first_name', 'u.last_name']);

        return $linhas->map(function ($a) use ($hora) {
            $obs = (string) ($a->observacoes ?? '');
            $cancelado = str_starts_with($obs, '[CANCELADO]');

            return [
                'id' => (int) $a->id,
                'operador' => trim(($a->first_name ?? '').' '.($a->last_name ?? '')) ?: null,
                'maquina' => $a->maquina,
                'iniciado_em' => $hora($a->iniciado_em),
                'finalizado_em' => $hora($a->finalizado_em),
                'duracao_segundos' => $a->duracao_segundos !== null ? (int) $a->duracao_segundos : null,
                'm2_produzido' => $a->m2_produzido !== null ? (float) $a->m2_produzido : null,
                'm2_orcado' => $a->m2_orcado !== null ? (float) $a->m2_orcado : null,
                'm2_refugo' => (float) $a->m2_refugo,
                'refugo_motivo' => $a->refugo_motivo,
                'lote' => $a->lote,
                'peca' => $a->peca,
                'situacao' => $a->finalizado_em === null ? 'em_andamento' : ($cancelado ? 'cancelado' : 'finalizado'),
                'observacoes' => $obs !== '' ? $obs : null,
            ];
        })->values()->all();
    }

    /** m² da peça (ou da OS inteira) menos o que já foi feito: a tela sugere, a pessoa confirma. */
    private function m2QueFalta(int $businessId, int $osId, ?int $peca): ?float
    {
        $area = (float) DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $osId)->when($peca !== null, fn ($q) => $q->where('orcamento_item_id', $peca))->sum('area_m2');
        $feito = (float) DB::table('comvis_apontamentos')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('finalizado_em')->when($peca !== null, fn ($q) => $q->where('orcamento_item_id', $peca))->sum('m2_produzido');
        $falta = round($area - $feito, 3);

        return $falta > 0 ? $falta : null;
    }

    /** O apontamento aberto de quem olha, em qualquer OS desta empresa (1 por operador). @return array<string, mixed>|null */
    private function meuApontamento(int $businessId, int $usuarioId, \Closure $hora): ?array
    {
        $a = DB::table('comvis_apontamentos as a')
            ->leftJoin('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'a.os_id')->where('o.business_id', $businessId))
            ->where('a.business_id', $businessId)
            ->where('a.operador_id', $usuarioId)
            ->whereNull('a.finalizado_em')
            ->orderByDesc('a.id')
            ->first(['a.id', 'a.os_id', 'o.numero as os_numero', 'a.orcamento_item_id', 'a.maquina', 'a.iniciado_em']);

        return $a === null ? null : [
            'id' => (int) $a->id,
            'os_id' => (int) $a->os_id,
            'os_numero' => $a->os_numero,
            'maquina' => $a->maquina,
            'iniciado_em' => $hora($a->iniciado_em),
            'm2_falta' => $this->m2QueFalta($businessId, (int) $a->os_id, $a->orcamento_item_id === null ? null : (int) $a->orcamento_item_id),
        ];
    }
}
