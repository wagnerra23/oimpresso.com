<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Instalacao;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Events\InstalacaoAgendada;

/**
 * Agenda da equipe de instalação (US-COMVIS-007 · UC-FLX-21).
 *
 * Agenda a instalação de uma OS da CV (`comvis_os`) numa janela [início, fim), com equipe (users
 * da mesma empresa) e veículo (texto: placa/apelido — não há cadastro de frota). Recusa quando a
 * janela se sobrepõe a outra instalação agendada ou em execução da MESMA empresa que use o mesmo
 * veículo ou alguém da mesma equipe. Sobreposição é `início < fim_existente E fim > início_existente`:
 * horários encostados (um termina às 11:00, o outro começa às 11:00) passam.
 *
 * Depois de gravar, dispara `InstalacaoAgendada`; o aviso ao cliente é do módulo Whatsapp
 * (`NotifyInstalacaoCvCustomer`, com opt-in LGPD).
 *
 * O endereço é o informado ao agendar; em branco, o da visita técnica do mesmo orçamento, o de entrega combinado e, por
 * fim, o do cadastro do cliente (que não é copiado: segue o cadastro).
 *
 * Remarcar, cancelar e "não deu para instalar" moram em `MudancaDaInstalacao` (US-COMVIS-025), que usa a
 * mesma regra de janela (`exigirJanela`). Pendência aberta do local ou de documento trava o agendamento quando a
 * função "pendencias" está ligada (US-COMVIS-029). Instalações antigas sem `data_fim` não ocupam a agenda.
 *
 * Tier 0 (ADR 0093): todo acesso filtra `business_id` explícito — o escopo de sessão do model não
 * filtra fora de request.
 */
final class AgendaInstalacao
{
    /** Estados que ocupam equipe e veículo. */
    public const OCUPAM = ['agendada', 'em_execucao'];

    /**
     * @param  list<int>  $equipe  ids de users da empresa
     * @param  list<string>  $exige  altura, eletrica ou risco (US-COMVIS-064)
     * @param  string  $ida  instalacao, garantia ou manutencao
     * @param  string|null  $endereco  obra em outro lugar que não o cadastro do cliente
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException OS de outra empresa ou inexistente
     * @throws \DomainException horário inválido, equipe de fora ou conflito (mensagem em PT-BR)
     */
    public function agendar(
        int $businessId,
        int $osId,
        CarbonInterface $inicio,
        CarbonInterface $fim,
        array $equipe,
        ?string $veiculo = null,
        ?string $observacoes = null,
        array $exige = [],
        string $ida = 'instalacao',
        ?string $endereco = null,
    ): Instalacao {
        $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->whereNull('deleted_at')->first(['id', 'numero', 'orcamento_id']);
        if ($os === null) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(\Modules\ComunicacaoVisual\Entities\Os::class, [$osId]);
        }
        if ($fim <= $inicio) {
            throw new \DomainException('O fim da instalação tem que ser depois do início.');
        }
        // UC-CVJOR-06: o dia de hoje vale (registrar a que começou de manhã); o que passou, não.
        if ($inicio->lt(Carbon::today())) {
            throw new \DomainException('A data da instalação já passou. Escolha hoje ou um dia à frente.');
        }
        $equipe = array_values(array_unique(array_map('intval', $equipe)));
        if ($equipe === []) {
            throw new \DomainException('Informe ao menos uma pessoa da equipe.');
        }
        $daEmpresa = DB::table('users')->where('business_id', $businessId)->whereIn('id', $equipe)->count();
        if ($daEmpresa !== count($equipe)) {
            throw new \DomainException('A equipe só pode ter pessoas desta empresa.');
        }
        $veiculo = $veiculo !== null && trim($veiculo) !== '' ? trim($veiculo) : null;
        $endereco = self::texto($endereco) ?? $this->enderecoDaObra($businessId, $os->orcamento_id === null ? null : (int) $os->orcamento_id);
        app(PendenciasDaOs::class)->exigirParaAgendar($businessId, $osId, $inicio, $fim);
        app(TreinamentosDaEquipe::class)->exigir($businessId, $equipe, $exige, $fim);

        $instalacao = DB::transaction(function () use ($businessId, $os, $inicio, $fim, $equipe, $veiculo, $observacoes, $exige, $ida, $endereco) {
            $this->exigirJanela($businessId, $inicio, $fim, $equipe, $veiculo);

            $i = Instalacao::create([ // business_id explícito: o creating hook só preenche quando null
                'business_id' => $businessId,
                'os_id' => (int) $os->id,
                'equipe_user_ids_json' => $equipe,
                'veiculo' => $veiculo,
                'data_agendada' => $inicio,
                'data_fim' => $fim,
                'status' => 'agendada',
                'observacoes' => $observacoes,
            ] + ($exige === [] ? [] : ['exige_json' => $exige]) + ($ida === 'instalacao' ? [] : ['ida' => $ida]) + ($endereco === null ? [] : ['endereco_json' => ['texto' => $endereco]]));
            self::anotarMarcada($i);

            return $i;
        });

        // Depois do commit: ouvinte de fora (aviso ao cliente) nunca vê instalação que não foi gravada.
        InstalacaoAgendada::dispatch($businessId, (int) $instalacao->id);

        return $instalacao;
    }

    /** Marcar também entra em "O que mudou", como remarcar e cancelar (UC-CVFIC-13). Também para o terceirizado. */
    public static function anotarMarcada(Instalacao $i, ?string $quemVai = null): void
    {
        MudancaDaOs::create(['business_id' => (int) $i->business_id, 'os_id' => (int) $i->os_id, 'instalacao_id' => (int) $i->id, 'tipo' => 'instalacao_marcada', 'responsavel' => 'grafica', 'valor_cobrar' => 0, 'user_id' => auth()->id(),
            'motivo' => 'Para '.$i->data_agendada->format('d/m/Y').', das '.$i->data_agendada->format('H:i').' às '.$i->data_fim->format('H:i').($quemVai === null ? '' : ', com '.$quemVai)]);
    }

    /**
     * Recusa a janela que se sobrepõe a outra instalação da empresa com a mesma equipe ou veículo. Chame dentro de
     * uma transação (trava as linhas lidas). `$ignorar` é a própria instalação, ao remarcar.
     *
     * @param  list<int>  $equipe
     *
     * @throws \DomainException
     */
    public function exigirJanela(int $businessId, CarbonInterface $inicio, CarbonInterface $fim, array $equipe, ?string $veiculo, ?int $ignorar = null, ?int $ignorarVisita = null): void
    {
        $sobrepostas = DB::table('cv_instalacoes')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->whereIn('status', self::OCUPAM)
            ->when($ignorar !== null, fn ($q) => $q->where('id', '!=', $ignorar))
            ->where('data_agendada', '<', $fim)
            ->where('data_fim', '>', $inicio)
            ->lockForUpdate()
            ->get(['id', 'os_id', 'equipe_user_ids_json', 'veiculo', 'data_agendada', 'data_fim']);

        VisitaTecnica::exigirForaDeVisita($businessId, $equipe, $inicio, $fim, $ignorarVisita);
        foreach ($sobrepostas as $outra) {
            $motivo = $this->motivoDoConflito($outra, $equipe, $veiculo);
            if ($motivo !== null) {
                $numero = $outra->os_id ? DB::table('comvis_os')->where('id', $outra->os_id)->value('numero') : null;
                throw new \DomainException(sprintf(
                    'Horário ocupado: %s na instalação #%d%s, de %s a %s.',
                    $motivo,
                    $outra->id,
                    $numero ? " (".NumeroDaOs::com($numero).")" : '',
                    Carbon::parse($outra->data_agendada)->format('d/m/Y H:i'),
                    Carbon::parse($outra->data_fim)->format('H:i'),
                ));
            }
        }
    }

    /** Instalações da empresa que tocam a janela, sem as canceladas, em ordem de início. */
    public function listar(int $businessId, CarbonInterface $de, CarbonInterface $ate): Collection
    {
        $linhas = DB::table('cv_instalacoes as i')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'i.os_id', $businessId))
            ->leftJoin('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->where('o.business_id', $businessId))
            ->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('i.business_id', $businessId)
            ->whereNull('i.deleted_at')
            ->where('i.status', '!=', 'cancelada')
            ->whereNotNull('i.data_fim')
            ->where('i.data_agendada', '<', $ate)
            ->where('i.data_fim', '>', $de)
            ->orderBy('i.data_agendada')
            ->get(['i.id', 'i.os_id', 'o.numero as os_numero', 'c.name as cliente', 'i.data_agendada', 'i.data_fim', 'i.equipe_user_ids_json', 'i.veiculo', 'i.status']);

        $ids = $linhas->flatMap(fn ($l) => json_decode((string) $l->equipe_user_ids_json, true) ?: [])->unique()->all();
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $ids)
            ->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);

        return $linhas->map(function ($l) use ($nomes) {
            $equipe = array_map('intval', json_decode((string) $l->equipe_user_ids_json, true) ?: []);

            return [
                'id' => (int) $l->id,
                'os_id' => $l->os_id !== null ? (int) $l->os_id : null,
                'os_numero' => $l->os_numero,
                'cliente' => $l->cliente,
                'inicio' => Carbon::parse($l->data_agendada)->toIso8601String(),
                'fim' => Carbon::parse($l->data_fim)->toIso8601String(),
                'equipe' => array_map(fn ($id) => ['id' => $id, 'nome' => $nomes[$id] ?? null], $equipe),
                'veiculo' => $l->veiculo,
                'status' => $l->status,
            ];
        })->values();
    }

    /** Onde a obra é, quando alguém já disse: a visita técnica mais nova do orçamento ou o endereço de entrega combinado. */
    private function enderecoDaObra(int $businessId, ?int $orcamentoId): ?string
    {
        if ($orcamentoId === null) {
            return null;
        }
        // Mudar o pedido aceito cria outra versão do orçamento; a visita continua presa à versão em que foi feita.
        for ($ids = [], $id = $orcamentoId; $id !== null && ! in_array($id, $ids, true);) {
            $ids[] = $id;
            $anterior = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $id)->where('origem_tipo', 'mudanca')->value('origem_id');
            $id = $anterior === null ? null : (int) $anterior;
        }
        $daVisita = DB::table('comvis_visitas')->where('business_id', $businessId)->whereIn('orcamento_id', $ids)->where('status', '!=', 'cancelada')->orderByDesc('id')->value('endereco');

        return self::texto(EnderecoDoCliente::semFaixa($daVisita)) ?? self::texto(DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $orcamentoId)->value('entregar_endereco'));
    }

    public static function texto(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, 255);
    }

    private function motivoDoConflito(object $outra, array $equipe, ?string $veiculo): ?string
    {
        if ($veiculo !== null && $outra->veiculo !== null && self::chaveVeiculo($veiculo) === self::chaveVeiculo($outra->veiculo)) {
            return "o veículo {$outra->veiculo} já está";
        }
        $comuns = array_values(array_intersect($equipe, array_map('intval', json_decode((string) $outra->equipe_user_ids_json, true) ?: [])));
        if ($comuns === []) {
            return null;
        }
        $nomes = DB::table('users')->whereIn('id', $comuns)->get(['first_name', 'last_name'])
            ->map(fn ($u) => trim($u->first_name.' '.$u->last_name))->implode(', ');

        return count($comuns) > 1 ? "{$nomes} já estão" : "{$nomes} já está";
    }

    /** "Fiorino abc-1d23" e "FIORINO ABC1D23" são o mesmo veículo. */
    private static function chaveVeiculo(string $veiculo): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($veiculo));
    }
}
