<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Instalacao;
use Modules\ComunicacaoVisual\Entities\Ocorrencia;

/**
 * A equipe no local (US-COMVIS-064), com a função "equipe_de_rua" ligada:
 *
 *  chegar   só com a OS pronta (etapa entrega ou instalação), a segurança e a carga conferidas e, quando a instalação
 *           exige, a análise de risco assinada no dia
 *  sair     soma os minutos desta ida; a instalação pode ter várias idas e vários dias. Passadas 16 horas da chegada, a
 *           saída foi esquecida: pede a hora em que a equipe saiu, em vez de contar dias parados
 *  dia      instalações e visitas de cada pessoa na ordem da hora, com o caminho no mapa
 *
 * Quem só tem `comvis.campo` vê e registra apenas o que é da equipe dele. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class EquipeDeRua
{
    public const ETAPAS_PRONTAS = ['entrega', 'instalacao'];

    public const TIPOS_DE_OCORRENCIA = ['dano', 'diario', 'risco'];

    /** Uma ida não passa de 16 horas: mais que isso é saída esquecida. Atravessar a meia-noite vale. */
    public const MAXIMO_POR_IDA = 960;

    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    public function chegar(int $businessId, int $id): Instalacao
    {
        return DB::transaction(function () use ($businessId, $id) {
            $i = $this->travar($businessId, $id);
            if (! in_array($i->status, ['agendada', 'em_execucao'], true)) {
                throw new \DomainException('Esta instalação não está marcada para acontecer.');
            }
            if ($i->chegada_em !== null && $i->saida_em === null) {
                throw new \DomainException('A chegada já foi registrada às '.$i->chegada_em->format('H:i').'.');
            }
            if ($i->ida === 'instalacao') { // garantia e manutenção voltam a uma OS já entregue
                $this->exigirPronta($businessId, (int) $i->os_id);
            }
            app(PendenciasDaOs::class)->exigirParaComecar($businessId, (int) $i->id);
            app(Envelopamento::class)->exigirVistoria($businessId, (int) $i->os_id);
            if (self::pedeRisco((array) $i->exige_json) && ! $this->riscoAssinadoHoje($businessId, (int) $i->id)) {
                throw new \DomainException('Falta a análise de risco assinada hoje para começar.');
            }
            $i->forceFill(['chegada_em' => now(), 'saida_em' => null, 'status' => 'em_execucao'])->save();

            return $i;
        });
    }

    public function sair(int $businessId, int $id, ?CarbonInterface $quando = null): Instalacao
    {
        return DB::transaction(function () use ($businessId, $id, $quando) {
            $i = $this->travar($businessId, $id);
            if ($i->chegada_em === null || $i->saida_em !== null) {
                throw new \DomainException('Registre a chegada antes da saída.');
            }
            $saida = $quando === null ? now() : Carbon::instance($quando->toDateTime());
            if ($saida->lt($i->chegada_em) || $saida->gt(now())) {
                throw new \DomainException('A saída tem que ficar entre a chegada, '.$i->chegada_em->format('d/m \à\s H:i').', e agora.');
            }
            if ($i->chegada_em->diffInMinutes($saida, true) > self::MAXIMO_POR_IDA) {
                throw new \DomainException('A chegada foi em '.$i->chegada_em->format('d/m \à\s H:i').' e a saída não foi registrada. Informe a hora em que a equipe saiu.');
            }
            $this->fechar($i, $saida);
            $i->save();

            return $i;
        });
    }

    /**
     * Fecha a ida sem perguntar, para quem conclui ou marca que não deu. Com a saída esquecida, vale a hora do último
     * comprovante daquela ida, depois a do fim marcado na agenda; sem nenhuma das duas, a ida fica sem minutos. Não grava:
     * quem chama já está com a linha travada.
     */
    public function encerrarIda(int $businessId, Instalacao $i): void
    {
        $limite = $i->chegada_em->copy()->addMinutes(self::MAXIMO_POR_IDA);
        $saida = now();
        if ($saida->gt($limite)) {
            $comprovante = DB::table('cv_instalacao_comprovantes')->where('business_id', $businessId)->where('instalacao_id', $i->id)->whereBetween('created_at', [$i->chegada_em, $limite])->max('created_at');
            $saida = $comprovante !== null ? Carbon::parse($comprovante) : ($i->data_fim !== null && $i->data_fim->betweenIncluded($i->chegada_em, $limite) ? $i->data_fim->copy() : $i->chegada_em->copy());
        }
        $this->fechar($i, $saida);
    }

    private function fechar(Instalacao $i, CarbonInterface $saida): void
    {
        $i->forceFill(['saida_em' => $saida, 'minutos_no_local' => (int) $i->minutos_no_local + (int) round($i->chegada_em->diffInSeconds($saida, true) / 60)]);
    }

    /** Pedido que ainda não ficou pronto não é instalado. Só vale com a função ligada; para o terceirizado, vale sempre. */
    public function exigirPronta(int $businessId, int $osId, bool $sempre = false): void
    {
        if (! $sempre && ! $this->recursos->ligado($businessId, 'equipe_de_rua')) {
            return;
        }
        $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->first(['numero', 'status_etapa']);
        if ($os !== null && ! in_array($os->status_etapa, self::ETAPAS_PRONTAS, true)) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." ainda não está pronta para instalar.");
        }
    }

    /**
     * Dano, diário de obra ou análise de risco.
     *
     * @param  array{tipo: string, descricao: string, responsavel?: ?string, custo?: string|int|float|null, acerto?: ?string, dados?: array<string, mixed>|null}  $d
     */
    public function registrar(int $businessId, int $id, array $d, ?int $userId): Ocorrencia
    {
        $i = $this->achar($businessId, $id);
        if (! in_array($d['tipo'], self::TIPOS_DE_OCORRENCIA, true) || trim($d['descricao']) === '') {
            throw new \DomainException('Diga o tipo e o que aconteceu.');
        }
        $dados = $d['dados'] ?? [];
        if ($d['tipo'] === 'dano' && ! in_array($d['responsavel'] ?? null, ['cliente', 'grafica', 'terceiro'], true)) {
            throw new \DomainException('Diga de quem foi o dano: cliente, gráfica ou terceiro.');
        }
        if ($d['tipo'] === 'risco') {
            $itens = array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 120), (array) ($dados['itens'] ?? []))));
            $quem = mb_substr(trim((string) ($dados['assinado_por'] ?? '')), 0, 120);
            if ($itens === [] || $quem === '') {
                throw new \DomainException('A análise de risco pede ao menos um risco conferido e quem assinou.');
            }
            $dados = ['itens' => $itens, 'assinado_por' => $quem];
        }
        if ($d['tipo'] === 'diario') {
            $dados = array_filter(['clima' => mb_substr(trim((string) ($dados['clima'] ?? '')), 0, 60), 'avanco_pct' => isset($dados['avanco_pct']) ? min(100, max(0, (int) $dados['avanco_pct'])) : null,
                'equipe' => (array) $i->equipe_user_ids_json], fn ($v) => $v !== null && $v !== '');
        }

        return Ocorrencia::create(['business_id' => $businessId, 'os_id' => (int) $i->os_id, 'instalacao_id' => (int) $i->id, 'tipo' => $d['tipo'], 'descricao' => mb_substr(trim($d['descricao']), 0, 500),
            'responsavel' => $d['tipo'] === 'dano' ? $d['responsavel'] : null, 'custo' => $d['tipo'] === 'dano' ? max(0, round((float) ($d['custo'] ?? 0), 2)) : 0,
            'acerto' => trim((string) ($d['acerto'] ?? '')) !== '' ? mb_substr(trim((string) $d['acerto']), 0, 500) : null, 'dados_json' => $dados, 'user_id' => $userId]);
    }

    /** Fecha o dano com o que foi combinado. */
    public function acertar(int $businessId, int $ocorrenciaId, string $acerto, string|int|float|null $custo): Ocorrencia
    {
        $o = Ocorrencia::query()->where('comvis_ocorrencias.business_id', $businessId)->where('tipo', 'dano')->whereKey($ocorrenciaId)->first()
            ?? throw (new ModelNotFoundException)->setModel(Ocorrencia::class, [$ocorrenciaId]);
        if (trim($acerto) === '') {
            throw new \DomainException('Conte o que foi combinado.');
        }
        $o->fill(['acerto' => mb_substr(trim($acerto), 0, 500), 'resolvida_em' => now()] + ($custo === null ? [] : ['custo' => max(0, round((float) $custo, 2))]))->save();

        return $o;
    }

    /**
     * O dia de uma pessoa, ou o de todas quando `$userId` é nulo (coordenação).
     *
     * @return array{dia: string, itens: list<array<string, mixed>>, rota: string|null}
     */
    public function dia(int $businessId, ?int $userId, Carbon $dia): array
    {
        [$de, $ate] = [$dia->copy()->startOfDay(), $dia->copy()->addDay()->startOfDay()];
        $doContato = ['c.name as cliente', 'c.mobile', ...EnderecoDoCliente::colunas('c')];
        $instalacoes = DB::table('cv_instalacoes as i')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'i.os_id', $businessId))
            ->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('i.business_id', $businessId)->whereNull('i.deleted_at')->whereIn('i.status', ['agendada', 'em_execucao', 'concluida'])
            ->where('i.data_agendada', '<', $ate)->where('i.data_fim', '>', $de)
            ->get(['i.id', 'i.data_agendada', 'i.data_fim', 'i.equipe_user_ids_json', 'i.veiculo', 'i.status', 'i.ida', 'i.chegada_em', 'i.saida_em', 'i.endereco_json', 'o.numero', ...$doContato])
            ->filter(fn ($i) => $userId === null || in_array($userId, self::ids($i->equipe_user_ids_json), true))
            ->map(fn ($i) => ['tipo' => $i->ida, 'id' => (int) $i->id, 'titulo' => NumeroDaOs::com($i->numero), 'inicio' => $i->data_agendada, 'fim' => $i->data_fim, 'cliente' => $i->cliente, 'telefone' => $i->mobile,
                'endereco' => EnderecoDoCliente::semFaixa(json_decode((string) $i->endereco_json, true)['texto'] ?? null) ?: EnderecoDoCliente::linha($i), 'pessoas' => self::ids($i->equipe_user_ids_json), 'veiculo' => $i->veiculo, 'situacao' => $i->status,
                'chegada' => $i->chegada_em, 'saida' => $i->saida_em, 'href' => "/comunicacao-visual/instalacoes/{$i->id}"]);
        $visitas = DB::table('comvis_visitas as v')->tap(fn ($q) => NotasDaLoja::limitarOrcamentos($q, 'v.orcamento_id', $businessId))->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'v.contato_id')->on('c.business_id', '=', 'v.business_id'))
            ->leftJoin('comvis_chamados as k', fn ($j) => $j->on('k.visita_id', '=', 'v.id')->on('k.business_id', '=', 'v.business_id'))
            ->where('v.business_id', $businessId)->whereIn('v.status', ['agendada', 'feita'])->where('v.inicio', '<', $ate)->where('v.fim', '>', $de)
            ->when($userId !== null, fn ($q) => $q->where('v.tecnico_id', $userId))
            ->get(['v.id', 'v.tipo', 'v.inicio', 'v.fim', 'v.tecnico_id', 'v.endereco', 'v.contato_local', 'v.telefone_local', 'v.status', 'c.name as cliente', 'k.descricao as pedido'])
            ->map(fn ($v) => ['tipo' => 'visita', 'id' => (int) $v->id, 'titulo' => $v->tipo === RoteiroDaVisita::MANUTENCAO ? 'Manutenção'.($v->pedido ? ': '.$v->pedido : '') : 'Visita: '.RoteiroDaVisita::nome($v->tipo), 'inicio' => $v->inicio, 'fim' => $v->fim,
                'cliente' => $v->contato_local ?: $v->cliente, 'telefone' => $v->telefone_local, 'endereco' => EnderecoDoCliente::semFaixa($v->endereco) ?: null, 'pessoas' => [(int) $v->tecnico_id], 'veiculo' => null, 'situacao' => $v->status,
                'chegada' => null, 'saida' => null, 'href' => "/comunicacao-visual/visitas/{$v->id}"]);
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $instalacoes->concat($visitas)->pluck('pessoas')->flatten()->unique()->all())->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $itens = $instalacoes->concat($visitas)->sortBy([['inicio', 'asc'], ['id', 'asc']])->map(function ($i) use ($nomes) {
            $iso = fn ($v) => $v === null ? null : Carbon::parse($v)->toIso8601String();

            return ['inicio' => $iso($i['inicio']), 'fim' => $iso($i['fim']), 'chegada' => $iso($i['chegada']), 'saida' => $iso($i['saida']),
                'pessoas' => array_values(array_filter(array_map(fn ($p) => $nomes[$p] ?? null, $i['pessoas'])))] + $i;
        })->values()->all();
        $paradas = array_values(array_unique(array_filter(array_column(array_filter($itens, fn ($i) => ! in_array($i['situacao'], ['concluida', 'feita'], true)), 'endereco'))));

        return ['dia' => $de->toDateString(), 'itens' => $itens, 'rota' => self::rota($paradas)];
    }

    /** Caminho do dia no mapa, na ordem marcada. @param list<string> $paradas */
    public static function rota(array $paradas): ?string
    {
        if ($paradas === []) {
            return null;
        }
        $fim = array_pop($paradas);

        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($fim).($paradas === [] ? '' : '&waypoints='.rawurlencode(implode('|', array_slice($paradas, 0, 9))));
    }

    /** A instalação é da equipe desta pessoa? */
    public function daEquipe(int $businessId, int $id, int $userId): bool
    {
        return in_array($userId, self::ids(DB::table('cv_instalacoes')->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')->value('equipe_user_ids_json')), true);
    }

    public function achar(int $businessId, int $id): Instalacao
    {
        return Instalacao::query()->where('cv_instalacoes.business_id', $businessId)->whereNotNull('os_id')->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(Instalacao::class, [$id]);
    }

    private function travar(int $businessId, int $id): Instalacao
    {
        return Instalacao::query()->where('cv_instalacoes.business_id', $businessId)->whereNotNull('os_id')->whereKey($id)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Instalacao::class, [$id]);
    }

    /** Trabalho em altura sempre pede a análise de risco do dia (NR-35), mesmo que ninguém a tenha marcado na agenda. @param array<mixed> $exige */
    public static function pedeRisco(array $exige): bool
    {
        return array_intersect(['risco', 'altura'], $exige) !== [];
    }

    private function riscoAssinadoHoje(int $businessId, int $id): bool
    {
        return DB::table('comvis_ocorrencias')->where('business_id', $businessId)->where('instalacao_id', $id)->where('tipo', 'risco')->where('created_at', '>=', Carbon::today())->exists();
    }

    /** @return list<int> */
    private static function ids(mixed $json): array
    {
        return array_map('intval', json_decode((string) $json, true) ?: []);
    }
}
