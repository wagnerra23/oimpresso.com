<?php

declare(strict_types=1);

namespace Modules\Ponto\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ponto\Entities\Marcacao;
use RuntimeException;

/**
 * MobileMarcacaoService — W28-8 Tangerino-like Ponto mobile.
 *
 * Recebe marcacoes via mobile app (REP-P / Portaria MTP 671/2021 reconhece
 * registrador eletronico por programa) com geolocation + device fingerprint,
 * valida anti-cheat e delega persistencia ao MarcacaoService
 * canonico (mantem append-only + hash encadeado SHA-256 + NSR sequencial).
 *
 * Estado-da-arte 2026 (Tangerino/Sólides DP, Pontotel, mywork):
 *   - geofence opcional por business (raio em metros)
 *   - timestamp_device validado contra clock-skew (anti-cheat)
 *   - device_uuid fingerprint per-funcionario (anti-substituicao)
 *
 * Tier 0 IRREVOGAVEL:
 *   - APPEND-ONLY Portaria MTP 671/2021 Art. 85 — delega ao MarcacaoService
 *     (NSR + hash chain garantidos). NUNCA UPDATE/DELETE em ponto_marcacoes.
 *   - business_id global scope ([ADR 0093]) — todo metodo recebe $businessId
 *     explicito (jobs/API sem session).
 *   - SEM BIOMETRIA. Decisao [W] 2026-08-27: o ponto INTERNO nao coleta
 *     imagem facial. Dado biometrico e dado pessoal SENSIVEL (LGPD Art. 5o,
 *     II) e seu tratamento exige hipotese propria do Art. 11 — que nao se
 *     justifica aqui, porque GPS + clock-skew + NSR server-authoritative ja
 *     entregam o anti-fraude sem tocar dado sensivel. Nao reintroduzir sem
 *     ADR nova. Antes desta decisao o endpoint EXIGIA selfie (nunca chegou a
 *     rodar: o controller nunca teve rota).
 *
 * Pendencias futuras (out-of-scope W28-8):
 *   - Push notification escalada quando suspeita_score >0.8.
 *   - Sincronizacao offline (queue local mobile → flush ao reconectar).
 *
 * @see MarcacaoService::registrar
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see Portaria MTP 671/2021 Art. 85 (imutabilidade) + REP-P
 */
class MobileMarcacaoService
{
    /** Accuracy GPS maxima aceita (metros). >500m sugere GPS off ou spoof. */
    /** Segundo toque do mesmo tipo dentro deste tempo é a mesma batida. */
    public const REPETIDA_ATE_SEG = 60;

    public const GPS_ACCURACY_MAX_METROS = 500.0;

    /** Batida guardada sem internet sobe em até três dias; depois disso é ajuste com o gestor. */
    public const OFFLINE_ATE_HORAS = 72;

    /** Marca no `dispositivo_id` da batida que subiu depois: ela vai para a fila do gestor. */
    public const MARCA_OFFLINE = 'mobile:off:';

    /** Drift maximo permitido entre timestamp_device e server now (segundos). */
    public const TIMESTAMP_DRIFT_MAX_SEG = 30;

    /** Raio default geofence biz (metros) — pode ser sobrescrito por config biz. */
    public const GEOFENCE_RAIO_DEFAULT_METROS = 1000.0;

    /** @var MarcacaoService */
    protected $marcacaoService;

    public function __construct(MarcacaoService $marcacaoService)
    {
        $this->marcacaoService = $marcacaoService;
    }

    /**
     * Registra marcacao mobile. Valida payload anti-cheat + delega persistencia
     * ao MarcacaoService canonico (APPEND-ONLY + hash + NSR + multi-tenant).
     *
     * @param int   $businessId   ADR 0093 explicito (API sem session)
     * @param int   $funcionarioId
     * @param array $payload {
     *   @var string $tipo                ENTRADA|SAIDA|ALMOCO_INICIO|ALMOCO_FIM (Marcacao::TIPO_*)
     *   @var float  $lat                 latitude device
     *   @var float  $lng                 longitude device
     *   @var float  $accuracy            GPS accuracy em metros
     *   @var string $device_uuid         fingerprint device (anti-substituicao)
     *   @var string $timestamp_device    ISO 8601 do clock do device (anti-cheat)
     *   @var int    $usuario_criador_id  user.id que executou (Sanctum)
     * }
     *
     * @return Marcacao Marcacao persistida (ja com hash + NSR).
     * @throws RuntimeException quando payload viola anti-cheat.
     */
    public function registrarMarcacaoMobile(int $businessId, int $funcionarioId, array $payload): Marcacao
    {
        $this->validarPayload($payload);

        // Anti-cheat #1: accuracy GPS razoavel (>500m sugere GPS off/spoof)
        $accuracy = (float) ($payload['accuracy'] ?? PHP_FLOAT_MAX);
        if ($accuracy > self::GPS_ACCURACY_MAX_METROS) {
            throw new RuntimeException(sprintf(
                'GPS accuracy %.1fm acima do limite (%.0fm). Aguarde sinal melhor.',
                $accuracy,
                self::GPS_ACCURACY_MAX_METROS
            ));
        }

        // Anti-cheat #2: timestamp_device alinhado com server now (clock-skew)
        $tsDevice = $this->parseTimestampDevice((string) ($payload['timestamp_device'] ?? ''));
        $drift = abs(now()->diffInSeconds($tsDevice));
        $offline = ! empty($payload['offline']);
        if ($offline) {
            $this->conferirOffline($businessId, $tsDevice);
        } elseif ($drift > self::TIMESTAMP_DRIFT_MAX_SEG) {
            throw new RuntimeException(sprintf(
                'Timestamp device fora de sincronia (drift %ds > %ds). Ajustar relogio.',
                $drift,
                self::TIMESTAMP_DRIFT_MAX_SEG
            ));
        }

        // Validacao geofence (flag — NAO bloqueia, marca pra revisao humana)
        $dentroGeofence = $this->validarGeolocation(
            (float) $payload['lat'],
            (float) $payload['lng'],
            $businessId
        );

        // O device_uuid sozinho identifica o aparelho. Antes o sufixo era
        // SHA-256 da selfie — derivado de dado sensivel, e PERSISTIDO na
        // marcacao via dispositivo_id. Saiu com a captura.
        $dispositivoId = sprintf(
            'mobile:%s',
            ($offline ? 'off:' : '') . substr((string) ($payload['device_uuid'] ?? 'unknown'), 0, 32)
        );

        // Dois toques seguidos são a mesma batida: devolve a que já entrou. A trava no cadastro faz o
        // segundo pedido esperar o primeiro gravar, então os dois não passam juntos pela conferência.
        $marcacao = DB::transaction(function () use ($businessId, $funcionarioId, $payload, $dispositivoId, $offline, $tsDevice) {
            DB::table('ponto_colaborador_config')->where('business_id', $businessId)->where('id', $funcionarioId)->lockForUpdate()->first();

            return ($offline
                    ? $this->jaSubiu($businessId, $funcionarioId, (string) $payload['tipo'], $tsDevice)
                    : $this->repetida($businessId, $funcionarioId, (string) $payload['tipo']))
                // Delega ao Service canonico — mantem append-only + hash + NSR + multi-tenant
                ?? $this->marcacaoService->registrar(($offline ? ['momento' => $tsDevice->copy()->setTimezone(config('app.timezone'))] : []) + [
                    'business_id'           => $businessId,
                    'colaborador_config_id' => $funcionarioId,
                    'rep_id'                => null, // REP-P mobile sem hardware fisico
                    // Hora do servidor. Só a batida sem internet, que a empresa aceitou, leva a do aparelho (acima), e o gestor confere.
                    'momento'               => now(),
                    'origem'                => Marcacao::ORIGEM_REP_P,
                    'tipo'                  => (string) $payload['tipo'],
                    'dispositivo_id'        => $dispositivoId,
                    'latitude'              => (float) $payload['lat'],
                    'longitude'             => (float) $payload['lng'],
                    'usuario_criador_id'    => (int) ($payload['usuario_criador_id'] ?? $funcionarioId),
                ]);
        });

        // Repetição: nada novo foi gravado, então o log de "registrada" abaixo não vale.
        if (! $marcacao->wasRecentlyCreated) {
            Log::info('ponto.mobile.marcacao.repetida', [
                'business_id'    => $businessId,
                'funcionario_id' => $funcionarioId,
                'marcacao_id'    => (string) $marcacao->id,
                'tipo'           => (string) $payload['tipo'],
            ]);

            return $marcacao;
        }

        // Audit estruturado (sem PII — apenas IDs + hash truncado)
        Log::info('ponto.mobile.marcacao.registrada', [
            'business_id'        => $businessId,
            'funcionario_id'     => $funcionarioId,
            'marcacao_id'        => (string) $marcacao->id,
            'tipo'               => (string) $payload['tipo'],
            'dentro_geofence'    => $dentroGeofence,
            'gps_accuracy'       => $accuracy,
            'drift_segundos'     => $drift,
        ]);

        return $marcacao;
    }

    /** Só com a escolha da empresa, com hora que já passou e dentro do prazo. */
    private function conferirOffline(int $businessId, Carbon $quando): void
    {
        if (! app(ParametrosDaEmpresa::class)->valor($businessId, 'marcacao.aceita_offline', false)) {
            throw new RuntimeException('Sua empresa não aceita ponto batido sem internet. Peça o ajuste ao gestor.');
        }
        if ($quando->gt(now()->addSeconds(self::TIMESTAMP_DRIFT_MAX_SEG)) || $quando->lt(now()->subHours(self::OFFLINE_ATE_HORAS))) {
            throw new RuntimeException('A hora guardada no aparelho está fora do prazo de ' . self::OFFLINE_ATE_HORAS . ' horas. Peça o ajuste ao gestor.');
        }
    }

    /** O aparelho reenvia quando não recebeu a resposta: a mesma batida não entra duas vezes. */
    private function jaSubiu(int $businessId, int $colaboradorId, string $tipo, Carbon $quando): ?Marcacao
    {
        $momento = $quando->copy()->setTimezone(config('app.timezone'));

        return Marcacao::where('business_id', $businessId)->where('colaborador_config_id', $colaboradorId)
            ->where('dispositivo_id', 'like', self::MARCA_OFFLINE . '%')->where('tipo', $tipo)
            ->whereBetween('momento', [$momento->copy()->startOfSecond(), $momento->copy()->endOfSecond()])
            ->first();
    }

    /** Batida do mesmo tipo, da mesma pessoa, há menos de um minuto e não anulada. */
    private function repetida(int $businessId, int $colaboradorId, string $tipo): ?Marcacao
    {
        $ultima = Marcacao::where('business_id', $businessId)
            ->where('colaborador_config_id', $colaboradorId)
            ->where('origem', Marcacao::ORIGEM_REP_P)
            ->where('momento', '>', now()->subSeconds(self::REPETIDA_ATE_SEG))
            ->whereNotIn('id', Marcacao::idsAnuladas($businessId))
            ->orderByDesc('nsr')
            ->first();

        return $ultima && $ultima->tipo === $tipo ? $ultima : null;
    }

    /**
     * Valida se lat/lng estao dentro do geofence configurado para o business.
     * Por enquanto retorna true (geofence opt-in por business — config futura).
     * Quando configurado, calcula haversine vs centro biz com raio default 1km.
     */
    public function validarGeolocation(float $lat, float $lng, int $businessId): bool
    {
        $centro = config("pontowr2.geofence.business_{$businessId}");

        if (! is_array($centro) || ! isset($centro['lat'], $centro['lng'])) {
            // Sem geofence configurado — permite (opt-in)
            return true;
        }

        $raio = (float) ($centro['raio_metros'] ?? self::GEOFENCE_RAIO_DEFAULT_METROS);
        $distancia = $this->haversineMetros($lat, $lng, (float) $centro['lat'], (float) $centro['lng']);

        return $distancia <= $raio;
    }

    /**
     * Distancia (m) do ponto ate o centro do geofence do business; null sem geofence configurado.
     * Mesma conta do validarGeolocation — a fila do gestor mostra "a quanto da area".
     */
    public function distanciaDoGeofenceMetros(float $lat, float $lng, int $businessId): ?float
    {
        $centro = config("pontowr2.geofence.business_{$businessId}");
        if (! is_array($centro) || ! isset($centro['lat'], $centro['lng'])) {
            return null;
        }

        return $this->haversineMetros($lat, $lng, (float) $centro['lat'], (float) $centro['lng']);
    }

    /**
     * Lista marcacoes mobile que precisam de revisao humana
     * (ex: fora geofence).
     * Filtra por dispositivo_id LIKE 'mobile:%' + business_id scope ([ADR 0093]).
     */
    public function listarMarcacoesMobilePendentesValidacao(int $businessId): Collection
    {
        return Marcacao::where('business_id', $businessId)
            ->where('dispositivo_id', 'like', 'mobile:%')
            ->where('momento', '>=', now()->subDays(7))
            ->orderByDesc('momento')
            ->limit(500)
            ->get();
    }

    // ========================================================================
    // Helpers privados
    // ========================================================================

    /** Valida estrutura minima do payload mobile. */
    protected function validarPayload(array $payload): void
    {
        $obrigatorios = ['tipo', 'lat', 'lng', 'accuracy', 'device_uuid', 'timestamp_device'];
        foreach ($obrigatorios as $campo) {
            if (! array_key_exists($campo, $payload) || $payload[$campo] === null || $payload[$campo] === '') {
                throw new RuntimeException("Campo obrigatorio ausente: {$campo}");
            }
        }

        $tiposValidos = [
            Marcacao::TIPO_ENTRADA,
            Marcacao::TIPO_SAIDA,
            Marcacao::TIPO_ALMOCO_INICIO,
            Marcacao::TIPO_ALMOCO_FIM,
        ];
        if (! in_array((string) $payload['tipo'], $tiposValidos, true)) {
            throw new RuntimeException("Tipo invalido: {$payload['tipo']}");
        }
    }

    /** Parse timestamp_device aceitando varios formatos ISO 8601. */
    protected function parseTimestampDevice(string $iso): Carbon
    {
        try {
            return Carbon::parse($iso);
        } catch (\Exception $e) {
            throw new RuntimeException("timestamp_device invalido (esperado ISO 8601): {$iso}");
        }
    }

    /** Distancia haversine em metros entre 2 pontos lat/lng. */
    protected function haversineMetros(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $raioTerra = 6_371_000.0; // metros
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
           + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $raioTerra * $c;
    }
}
