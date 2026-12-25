<?php

namespace Modules\Ponto\Services;

use App\Util\OtelHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Entities\Rep;
use RuntimeException;

/**
 * Orquestra criação de marcações com hash encadeado (SHA-256) e NSR sequencial.
 *
 * Regras:
 *   - O hash da marcação N é SHA-256 de (hash_anterior || payload canônico || hash algoritmo).
 *   - hash_anterior é o hash da última marcação aceita no mesmo REP (ou null se primeira).
 *   - Operação é transacional: lock na REP (via NsrService), cálculo de hash, INSERT.
 *   - Não usa UPDATE/DELETE em marcações (append-only, Portaria 671/2021).
 *
 * Refs: Portaria MTP 671/2021 (Art. 85 — imutabilidade; Anexo I — NSR sequencial).
 */
class MarcacaoService
{
    /** @var NsrService */
    protected $nsr;

    public function __construct(NsrService $nsr)
    {
        $this->nsr = $nsr;
    }

    /**
     * Registra nova marcação no REP informado (ou virtual se $repId = null).
     *
     * @param array $dados Campos da marcação (ver Marcacao::$fillable).
     * @return Marcacao
     */
    public function registrar(array $dados)
    {
        // D9.a OTel — append-only INSERT marcação (Portaria 671/2021 Art. 85,
        // hash encadeado + NSR sequencial). PII redacted: employee_id numérico,
        // SEM CPF/PIS no span.
        $bizId = $dados['business_id'] ?? null;
        $empId = $dados['colaborador_config_id'] ?? null;

        return OtelHelper::span('ponto.marcacao.registrar', [
            'module'      => 'Ponto',
            'business_id' => is_int($bizId) ? $bizId : (int) $bizId,
            'employee_id' => is_int($empId) ? $empId : (int) $empId,
            'origem'      => $dados['origem'] ?? null,
            'tipo'        => $dados['tipo'] ?? null,
            'rep_id'      => $dados['rep_id'] ?? null,
        ], function () use ($dados) {
            $marcacao = $this->registrarInterno($dados);
            // Arquivo de relógio traz milhares de batidas: ele refaz os dias uma vez, no fim.
            if (! in_array($marcacao->origem, [Marcacao::ORIGEM_AFD, Marcacao::ORIGEM_AFDT], true)) {
                app(ApuracaoAutomatica::class)->marcacaoMudou(
                    (int) $marcacao->business_id,
                    (int) $marcacao->colaborador_config_id,
                    $this->momentoAfetado($marcacao)
                );
            }

            return $marcacao;
        });
    }

    /** A anulação é gravada com a hora de agora, mas o dia que muda é o da batida anulada. */
    private function momentoAfetado(Marcacao $m): Carbon
    {
        $original = $m->marcacao_anulada_id
            ? Marcacao::where('business_id', $m->business_id)->whereKey($m->marcacao_anulada_id)->first()
            : null;

        return Carbon::parse(($original ?? $m)->momento);
    }

    /**
     * @internal Corpo real de registrar() — separado para wrap OTel D9.a.
     */
    private function registrarInterno(array $dados)
    {
        if (empty($dados['business_id']) || empty($dados['colaborador_config_id'])) {
            throw new RuntimeException('registrar(): business_id e colaborador_config_id são obrigatórios.');
        }
        if (empty($dados['momento'])) {
            $dados['momento'] = now();
        }
        if (empty($dados['origem'])) {
            $dados['origem'] = Marcacao::ORIGEM_MANUAL;
        }
        if (empty($dados['tipo'])) {
            throw new RuntimeException('registrar(): tipo da marcação é obrigatório.');
        }
        if (empty($dados['usuario_criador_id'])) {
            throw new RuntimeException('registrar(): usuario_criador_id é obrigatório.');
        }

        $repId = isset($dados['rep_id']) ? $dados['rep_id'] : null;
        $service = $this;

        return DB::transaction(function () use ($dados, $repId, $service) {
            // 1) NSR sequencial com lock pessimista — no REP; no REP-P (sem REP físico), por
            //    colaborador ([W] 2026-09-29), incluindo a anulação de uma REP-P. Demais origens
            //    sem REP seguem o NSR virtual.
            $cadeiaRepP = $repId === null && $service->pertenceCadeiaRepP($dados);
            $nsr = $cadeiaRepP
                ? $service->nsr->proximoRepP((int) $dados['business_id'], (int) $dados['colaborador_config_id'])
                : $service->nsr->proximo($repId);

            // 2) Hash anterior = hash da última marcação aceita no mesmo REP; no REP-P, na
            //    cadeia do colaborador ([W] 2026-09-29) — lida sob o lock que o proximoRepP
            //    acabou de pegar, então não há outra marcação entrando no meio.
            $hashAnterior = null;
            if ($repId !== null) {
                $ultima = Marcacao::where('rep_id', $repId)
                    ->orderByDesc('nsr')
                    ->first();
                if ($ultima) {
                    $hashAnterior = $ultima->hash;
                }
            } elseif ($cadeiaRepP) {
                $hashAnterior = $service->cadeiaRepP((int) $dados['business_id'], (int) $dados['colaborador_config_id'])
                    ->orderByDesc('nsr')
                    ->value('hash');
            }

            // 3) Payload canônico para hash
            $payload = $service->payloadCanonico(array_merge($dados, [
                'nsr'           => $nsr,
                'hash_anterior' => $hashAnterior,
            ]));

            $algoritmo = config('pontowr2.marcacao.hash_algoritmo', 'sha256');
            $hash = hash($algoritmo, $payload);

            // 4) Monta e persiste
            $atributos = array_merge($dados, [
                'nsr'           => $nsr,
                'hash_anterior' => $hashAnterior,
                'hash'          => $hash,
            ]);

            return Marcacao::create($atributos);
        });
    }

    /**
     * Cria uma marcação de ANULACAO apontando para $original, com hash encadeado.
     */
    public function anular(Marcacao $original, $usuarioId, $motivo)
    {
        if ($original->origem === Marcacao::ORIGEM_ANULACAO) {
            throw new RuntimeException('Não é possível anular uma marcação de anulação.');
        }

        $janela = (int) config('pontowr2.marcacao.janela_correcao_minutos', 5);
        if ($janela > 0 && $original->created_at instanceof Carbon) {
            // Anulação permitida a qualquer tempo; janela de correção é separada.
            // Mantido como comentário/placeholder — política definida em operação.
        }

        // D9.a Wave 16 OTel — span próprio para anulação. NÃO toca marcação original
        // (append-only Portaria 671/2021 Art. 85); cria NOVA marcação ORIGEM_ANULACAO
        // apontando para original via marcacao_anulada_id. PII: motivo NÃO entra no
        // span (texto livre pode conter dados do colaborador); só hash truncado.
        return OtelHelper::span('ponto.marcacao.anular', [
            'module'                  => 'Ponto',
            'business_id'             => (int) $original->business_id,
            'employee_id'             => (int) $original->colaborador_config_id,
            'marcacao_original_id'    => (string) $original->id,
            'origem_original'         => $original->origem,
            'tipo_original'           => $original->tipo,
            'usuario_id'              => (int) $usuarioId,
            'motivo_hash'             => substr(md5((string) $motivo), 0, 16),
        ], function () use ($original, $usuarioId, $motivo) {
            return $this->registrar([
                'business_id'           => $original->business_id,
                'colaborador_config_id' => $original->colaborador_config_id,
                'rep_id'                => $original->rep_id,
                'momento'               => now(),
                'origem'                => Marcacao::ORIGEM_ANULACAO,
                'tipo'                  => $original->tipo,
                'marcacao_anulada_id'   => $original->id,
                // Texto do motivo ([W] 2026-09-29). O md5 no dispositivo_id segue como era.
                'motivo_anulacao'       => (string) $motivo,
                'usuario_criador_id'    => $usuarioId,
                'dispositivo_id'        => 'anulacao:' . substr(md5($motivo), 0, 16),
            ]);
        });
    }

    /**
     * Verifica integridade da cadeia hash para um REP.
     * Percorre todas as marcações do REP ordenadas por NSR e valida
     * que hash_anterior[N] == hash[N-1] e que hash[N] == H(payload[N]).
     *
     * @return array ['ok' => bool, 'quebrados' => [ ['nsr' => ..., 'motivo' => ...] ]]
     */
    public function verificarIntegridade($repId)
    {
        return $this->verificarCadeia(Marcacao::where('rep_id', $repId));
    }

    /**
     * Verifica a cadeia de hash do REP-P de UM colaborador — a mesma conferência do
     * verificarIntegridade, sobre a cadeia que o REP-P encadeia por colaborador.
     *
     * @return array ['ok' => bool, 'quebrados' => [ ['nsr' => ..., 'motivo' => ...] ]]
     */
    public function verificarIntegridadeRepP(int $businessId, int $colaboradorId): array
    {
        return $this->verificarCadeia($this->cadeiaRepP($businessId, $colaboradorId));
    }

    /**
     * As marcações REP-P de um colaborador que formam a cadeia: sem REP, origem REP_P, e fora o
     * legado com NSR de `microtime` (anterior à sequência — NsrService::NSR_LEGADO_MICROTIME).
     */
    public function cadeiaRepP(int $businessId, int $colaboradorId)
    {
        return NsrService::filtroCadeiaRepP(Marcacao::query(), $businessId, $colaboradorId);
    }

    /** REP_P, ou a anulação de uma REP_P do mesmo empregador ([W] 2026-09-29). */
    public function pertenceCadeiaRepP(array $dados): bool
    {
        if ($dados['origem'] === Marcacao::ORIGEM_REP_P) {
            return true;
        }

        return $dados['origem'] === Marcacao::ORIGEM_ANULACAO
            && ! empty($dados['marcacao_anulada_id'])
            && Marcacao::where('business_id', (int) $dados['business_id'])
                ->whereKey($dados['marcacao_anulada_id'])
                ->value('origem') === Marcacao::ORIGEM_REP_P;
    }

    private function verificarCadeia($query): array
    {
        $quebrados = [];
        $ultimoHash = null;

        $query
            ->orderBy('nsr')
            ->chunk(500, function ($chunk) use (&$quebrados, &$ultimoHash) {
                foreach ($chunk as $m) {
                    if ($m->hash_anterior !== $ultimoHash) {
                        $quebrados[] = [
                            'nsr'    => $m->nsr,
                            'motivo' => 'hash_anterior não bate com hash da marcação N-1',
                        ];
                    }
                    $esperado = hash(
                        config('pontowr2.marcacao.hash_algoritmo', 'sha256'),
                        $this->payloadCanonico($m->getAttributes())
                    );
                    if ($esperado !== $m->hash) {
                        $quebrados[] = [
                            'nsr'    => $m->nsr,
                            'motivo' => 'hash recalculado diverge do armazenado',
                        ];
                    }
                    $ultimoHash = $m->hash;
                }
            });

        return ['ok' => empty($quebrados), 'quebrados' => $quebrados];
    }

    /**
     * Monta string canônica determinística para hash.
     * Ordem: business_id|colaborador_config_id|rep_id|nsr|momento|origem|tipo|hash_anterior|usuario_criador_id
     *
     * + `|motivo_anulacao` SÓ quando o motivo existe ([W] 2026-09-29): o texto do motivo de uma
     * anulação entra no hash e passa a ser tamper-evident. Sem motivo (todas as marcações antigas
     * e as que não são anulação) o payload fica IDÊNTICO ao de antes — é o que mantém o hash delas
     * conferindo no verificarIntegridade. Não trocar por "sempre acrescentar um campo vazio".
     *
     * + `|nsr_origem:<n>` SÓ na marcação importada de AFD que o carrega (mesma regra).
     */
    public function payloadCanonico(array $d)
    {
        $momento = isset($d['momento']) ? $d['momento'] : null;
        if ($momento instanceof Carbon) {
            $momento = $momento->format('Y-m-d H:i:s');
        } elseif (is_string($momento) && $momento !== '') {
            // Normaliza para o formato canônico
            try {
                $momento = Carbon::parse($momento)->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                // Mantém string original se não parseável
            }
        }

        $partes = [
            isset($d['business_id'])           ? $d['business_id']           : '',
            isset($d['colaborador_config_id']) ? $d['colaborador_config_id'] : '',
            isset($d['rep_id'])                ? $d['rep_id']                : '',
            isset($d['nsr'])                   ? $d['nsr']                   : '',
            $momento !== null ? $momento : '',
            isset($d['origem'])                ? $d['origem']                : '',
            isset($d['tipo'])                  ? $d['tipo']                  : '',
            isset($d['hash_anterior'])         ? $d['hash_anterior']         : '',
            isset($d['usuario_criador_id'])    ? $d['usuario_criador_id']    : '',
        ];

        $motivo = isset($d['motivo_anulacao']) ? (string) $d['motivo_anulacao'] : '';
        if ($motivo !== '') {
            $partes[] = $motivo;
        }

        // NSR original do AFD importado (thread 12, [W] 2026-09-30): mesma regra do motivo — entra
        // só quando existe, e com rótulo, para não colidir com um motivo que fosse só dígitos.
        if (isset($d['nsr_origem']) && $d['nsr_origem'] !== '') {
            $partes[] = 'nsr_origem:' . (int) $d['nsr_origem'];
        }

        return implode('|', $partes);
    }
}
