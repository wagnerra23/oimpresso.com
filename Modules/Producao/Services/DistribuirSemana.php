<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Scopes\NotasDaLoja;
use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Producao\Entities\Evento;
use Modules\Producao\Entities\Programacao;
use Modules\Producao\Exceptions\ApontamentoRecusado;

/**
 * Distribuir a semana (US-PCP-036 · UC-PCPES-01..04): prévia, confirmação e desfazer.
 *
 * A prévia não grava nada. A confirmação trava as etapas abertas da empresa, lê a semana de novo e confere cada etapa
 * pelas mesmas regras: a que outra pessoa programou, moveu ou começou no meio é recusada e dita qual, e as outras entram.
 * Confirmar duas vezes programa uma só, porque na segunda a etapa já tem dia.
 *
 * Grava só pessoa, horário e `programada_em` da etapa; nunca a situação da OS (FSM). Cada mudança vira `etapa_alocada`
 * em `pcp_eventos`, com o antes, o depois e o `lote`, que é por onde o desfazer volta tudo.
 *
 * Tier 0 (ADR 0093): tudo por `$businessId`; etapa de outra empresa = não encontrada, e nada é gravado.
 */
final class DistribuirSemana
{
    public const ORIGEM = 'distribuicao';

    public const DESFEITA = 'distribuicao_desfeita';

    /** Minutos que o relógio pode andar entre abrir a prévia e confirmar. */
    private const TOLERANCIA = 30;

    public function __construct(private readonly SemanaDaProducao $semana, private readonly QuadroDaProducao $quadro) {}

    /**
     * @param  array<int, int>  $fixos
     * @param  list<int>  $tirados
     * @return array<string, mixed>
     */
    public function previa(int $businessId, array $fixos, array $tirados): array
    {
        $retrato = $this->semana->retrato($businessId, now());
        $r = (new DistribuicaoDaSemana($retrato))->propor($fixos, $tirados);
        $gente = array_unique(array_merge([], ...array_column($r['plano'], 'gente')));

        return $r + ['ate' => end($retrato['dias']), 'pessoas' => array_map(fn (int $id) => ['id' => $id, 'nome' => $retrato['pessoas'][$id]['nome'],
            'setor' => $retrato['pessoas'][$id]['setor']], array_values($gente))];
    }

    /**
     * @param  list<array{id:int, user_id:int, inicio:string}>  $itens
     * @return array{lote: ?string, programadas: int, pessoas: list<string>, recusadas: list<array<string, mixed>>}
     */
    public function confirmar(int $businessId, User $gestor, array $itens): array
    {
        return DB::transaction(function () use ($businessId, $gestor, $itens) {
            // Trava antes de ler: duas confirmações, ou uma confirmação e um alocar, entram uma depois da outra.
            DB::table('pcp_programacoes')->where('business_id', $businessId)->whereIn('status', ['pendente', 'iniciada'])->orderBy('id')->lockForUpdate()->pluck('id');
            $etapas = Programacao::query()->tap(fn ($q) => NotasDaLoja::limitarDaProducao($q, $businessId))->where('business_id', $businessId)->whereIn('id', array_column($itens, 'id'))->get()->keyBy('id');
            if ($etapas->count() !== count(array_unique(array_column($itens, 'id')))) {
                throw new ApontamentoRecusado(ApontamentoRecusado::NAO_ENCONTRADO, 'Etapa não encontrada.');
            }
            $retrato = $this->semana->retrato($businessId, now()->subMinutes(self::TOLERANCIA));
            $conta = new DistribuicaoDaSemana($retrato);
            $lote = (string) Str::uuid();
            $avisados = $recusadas = [];
            $feitas = 0;
            usort($itens, fn ($a, $b) => [$a['inicio'], $a['id']] <=> [$b['inicio'], $b['id']]);

            foreach ($itens as $i) {
                /** @var Programacao $etapa */
                $etapa = $etapas[$i['id']];
                $chave = $etapa->os_tipo.':'.$etapa->os_id;
                $ini = DistribuicaoDaSemana::minuto($i['inicio']);
                $motivo = $conta->recusa($chave, (int) $etapa->id, $i['user_id'], $ini);
                if ($motivo !== null) {
                    $recusadas[] = ['id' => (int) $etapa->id, 'chave' => $chave, 'etapa' => (string) $etapa->nome, 'motivo' => $motivo];

                    continue;
                }
                $conta->marcar($chave, (int) $etapa->id, $i['user_id'], $ini);
                $antes = $this->foto($etapa);
                $dura = (int) $etapa->inicio_previsto->diffInSeconds($etapa->fim_previsto, true);
                $inicio = Carbon::parse(DistribuicaoDaSemana::texto($ini));
                $etapa->forceFill(['user_id' => $i['user_id'], 'inicio_previsto' => $inicio, 'fim_previsto' => $inicio->copy()->addSeconds($dura), 'programada_em' => now()])->save();
                $this->registrar($etapa, $gestor, $antes, self::ORIGEM, $lote, $i['user_id']);
                $avisados[$i['user_id']] = $retrato['pessoas'][$i['user_id']]['nome'];
                $feitas++;
            }

            return ['lote' => $feitas > 0 ? $lote : null, 'programadas' => $feitas, 'pessoas' => array_values($avisados), 'recusadas' => $this->comRotulo($businessId, $recusadas)];
        });
    }

    /**
     * Volta pessoa e horário ao que eram. A etapa que já começou, ou que alguém moveu depois, fica como está e é dita.
     *
     * @return array{desfeitas: int, mantidas: list<array<string, mixed>>}
     */
    public function desfazer(int $businessId, User $gestor, string $lote): array
    {
        return DB::transaction(function () use ($businessId, $gestor, $lote) {
            // Trava antes de ler, como na confirmação: o segundo clique só lê depois que o primeiro gravou.
            DB::table('pcp_programacoes')->where('business_id', $businessId)->whereIn('status', ['pendente', 'iniciada'])->orderBy('id')->lockForUpdate()->pluck('id');
            $doLote = fn (string $origem) => Evento::query()->where('business_id', $businessId)->where('tipo', AlocacaoDaEtapa::EV_ALOCADA)
                ->where('dados->lote', $lote)->where('dados->origem', $origem)->orderBy('id')->get();
            $eventos = $doLote(self::ORIGEM);
            if ($eventos->isEmpty()) {
                throw new ApontamentoRecusado(ApontamentoRecusado::NAO_ENCONTRADO, 'Distribuição não encontrada.');
            }
            $dados = $eventos->map(fn (Evento $e) => is_array($e->dados) ? $e->dados : (array) json_decode((string) $e->dados, true))->keyBy('programacao_id');
            $etapas = Programacao::query()->tap(fn ($q) => NotasDaLoja::limitarDaProducao($q, $businessId))->where('business_id', $businessId)->whereIn('id', $dados->keys()->all())->orderBy('id')->lockForUpdate()->get();
            if ($doLote(self::DESFEITA)->isNotEmpty()) {
                return ['desfeitas' => 0, 'mantidas' => []]; // segundo clique
            }

            $mantidas = [];
            $desfeitas = 0;
            foreach ($etapas as $etapa) {
                $d = $dados[$etapa->id];
                if ($etapa->status !== 'pendente' || $this->foto($etapa) != $d['depois']) {
                    $mantidas[] = ['id' => (int) $etapa->id, 'chave' => $etapa->os_tipo.':'.$etapa->os_id, 'etapa' => (string) $etapa->nome,
                        'motivo' => $etapa->status !== 'pendente' ? 'Já começou ou terminou' : 'Alguém mudou depois da distribuição'];

                    continue;
                }
                $agora = $this->foto($etapa);
                $etapa->forceFill($d['antes'] + ['programada_em' => null])->save();
                $this->registrar($etapa, $gestor, $agora, self::DESFEITA, $lote, $agora['user_id']);
                $desfeitas++;
            }

            return ['desfeitas' => $desfeitas, 'mantidas' => $this->comRotulo($businessId, $mantidas)];
        });
    }

    /** @return array{user_id: ?int, inicio_previsto: string, fim_previsto: string} */
    private function foto(Programacao $e): array
    {
        return ['user_id' => $e->user_id !== null ? (int) $e->user_id : null, 'inicio_previsto' => $e->inicio_previsto->toDateTimeString(),
            'fim_previsto' => $e->fim_previsto->toDateTimeString()];
    }

    /** @param array<string, mixed> $antes */
    private function registrar(Programacao $etapa, User $gestor, array $antes, string $origem, string $lote, ?int $avisar): void
    {
        $base = ['business_id' => $etapa->business_id, 'os_tipo' => $etapa->os_tipo, 'os_id' => $etapa->os_id, 'posto_id' => $etapa->posto_id];
        Evento::create($base + ['tipo' => AlocacaoDaEtapa::EV_ALOCADA, 'user_id' => $gestor->id, 'dados' => ['programacao_id' => (int) $etapa->id,
            'origem' => $origem, 'lote' => $lote, 'antes' => $antes, 'depois' => $this->foto($etapa)]]);
        if ($avisar !== null) {
            Evento::create($base + ['tipo' => AlocacaoDaEtapa::EV_AVISO_REPROGRAMADA, 'user_id' => $avisar, 'dados' => ['programacao_id' => (int) $etapa->id]]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @return list<array<string, mixed>>
     */
    private function comRotulo(int $businessId, array $linhas): array
    {
        $refs = array_map(fn ($l) => explode(':', (string) $l['chave']), $linhas);
        $rotulos = $refs === [] ? [] : $this->quadro->rotulos($businessId, array_map(fn ($r) => [$r[0], (int) $r[1]], $refs));

        return array_map(fn ($l) => $l + ['numero' => $rotulos[$l['chave']]['numero'] ?? null, 'cliente' => $rotulos[$l['chave']]['cliente'] ?? null], $linhas);
    }
}
