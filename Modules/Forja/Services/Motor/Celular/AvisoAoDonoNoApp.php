<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Notifications\Motor\AvisoDaJanaNotification;

/**
 * A Jana fala primeiro: aviso no app do dono (pedido [W] 2026-12-15, "Sim, notificação"; D17 do app), SEM Firebase
 * (ADR 0428, [W] 2026-12-15 "Manter sem Firebase"): o aviso vira uma notificação na tabela `notifications` — o sino
 * da web e a tela de notificações do app, que o dono vê ao abrir. Com o app fechado, o resumo da manhã chega pela
 * notificação LOCAL que o próprio app agenda na hora do resumo (`hora_resumo` em GET /api/app/motor/cartoes).
 * Canal separado do WhatsApp ({@see AvisoAoDonoNoCelular}), com as mesmas horas:
 *
 *  - **Resumo da manhã** (`app_resumo`): na hora do resumo que o dono escolheu, no fuso da empresa, uma vez
 *    por dia e só com decisão esperando. "Bom dia! 3 coisas precisam de você hoje."
 *  - **Decisão nova** (`app_urgente`): cartão urgente (`aviso = imediato`) que ainda não foi ao app, dentro
 *    da faixa do check-in (09h–22h no fuso da empresa). Cada cartão vai uma vez só ao app.
 *
 * Não depende da chave do WhatsApp (`resumo_whatsapp`): basta o motor ligado na empresa e a chave do
 * sistema (`projectmgmt.motor.aviso_dono_app`).
 *
 * Sem valor em reais no texto, só o título do cartão. O destino é a conversa com a Jana (`url = /jana`).
 * Nada é decidido pelo aviso.
 *
 * Tier 0 (ADR 0093): `business_id` vem do chamador (CLI não tem sessão) e entra em toda consulta.
 */
final class AvisoAoDonoNoApp
{
    public const TIPO_RESUMO = 'app_resumo';

    public const TIPO_URGENTE = 'app_urgente';

    public function __construct(
        private readonly DonoDaEmpresa $dono,
    ) {}

    /** Chave do sistema (padrão true): só emergência. */
    public static function sistemaLigado(): bool
    {
        return (bool) config('projectmgmt.motor.aviso_dono_app', true);
    }

    /**
     * Uma rodada do agendador (de 15 em 15 min): o resumo da manhã e, se ele não saiu agora, a decisão nova.
     *
     * @return array{resumo: array<string, mixed>, urgente: array<string, mixed>}
     */
    public function rodada(int $businessId, ?CarbonImmutable $agora = null): array
    {
        $resumo = $this->resumoDaManha($businessId, $agora);
        $urgente = $resumo['status'] === 'avisado' ? ['status' => 'resumo_no_lugar'] : $this->decisaoNova($businessId, $agora);

        return ['resumo' => $resumo, 'urgente' => $urgente];
    }

    /**
     * @return array{status: string, quantidade?: int, resultado?: string}
     *   status: desligado_sistema | motor_desligado | sem_dono | fora_do_horario |
     *   ja_avisado | nada_pendente | avisado
     */
    public function resumoDaManha(int $businessId, ?CarbonImmutable $agora = null): array
    {
        $pronto = $this->pronto($businessId);
        if (is_string($pronto)) {
            return ['status' => $pronto];
        }
        [$politica, $dono] = $pronto;
        $local = $this->agoraLocal($businessId, $agora);
        $hora = self::minutos(AvisoAoDonoNoCelular::horaDoResumo($politica->hora_resumo ?? null));
        $janela = max(1, (int) config('projectmgmt.motor.aviso_dono_resumo_janela_horas', 3)) * 60;
        $minuto = (int) $local->hour * 60 + (int) $local->minute;
        if (! AvisoAoDonoNoCelular::diaPermitido($local) || $minuto < $hora || $minuto >= $hora + $janela) {
            return ['status' => 'fora_do_horario'];
        }
        $data = $local->toDateString();
        if ($this->jaTem($businessId, $dono, $data, self::TIPO_RESUMO, '')) {
            return ['status' => 'ja_avisado'];
        }
        $pendentes = $this->pendentes($businessId);
        if ($pendentes->isEmpty()) {
            return ['status' => 'nada_pendente'];
        }
        $n = $pendentes->count();
        $corpo = 'Bom dia! '.($n === 1 ? '1 coisa precisa' : $n.' coisas precisam').' de você hoje. Primeiro: '
            .self::titulo($pendentes->first()).'.';
        $urgentes = self::ids($pendentes->filter(fn (Tarefa $t) => $t->aviso === 'imediato'));

        $resultado = $this->mandar($businessId, $dono, self::TIPO_RESUMO, $data, '', $corpo, $urgentes, $n);

        return $resultado === null ? ['status' => 'ja_avisado'] : ['status' => 'avisado', 'quantidade' => $n, 'resultado' => $resultado];
    }

    /**
     * @return array{status: string, quantidade?: int, resultado?: string}
     *   status: desligado_sistema | motor_desligado | sem_dono | fora_do_horario |
     *   ja_avisado | nada_novo | avisado
     */
    public function decisaoNova(int $businessId, ?CarbonImmutable $agora = null): array
    {
        $pronto = $this->pronto($businessId);
        if (is_string($pronto)) {
            return ['status' => $pronto];
        }
        [, $dono] = $pronto;
        $local = $this->agoraLocal($businessId, $agora);
        if (AvisoAoDonoNoCelular::blocoDoCheckIn($local) === null) {
            return ['status' => 'fora_do_horario'];
        }
        $jaForam = $this->jaForamAoApp($businessId, $dono);
        $novos = $this->pendentes($businessId)
            ->filter(fn (Tarefa $t) => $t->aviso === 'imediato' && ! in_array((int) $t->id, $jaForam, true))
            ->values();
        if ($novos->isEmpty()) {
            return ['status' => 'nada_novo'];
        }
        $mais = $novos->count() - 1;
        $corpo = 'Nova decisão: '.self::titulo($novos->first()).($mais > 0 ? ' (e mais '.$mais.')' : '').'. Toque para ver.';
        // Janela = o quarto de hora da rodada: duas rodadas ao mesmo tempo não mandam duas vezes.
        $janela = sprintf('%02d:%02d', (int) $local->hour, intdiv((int) $local->minute, 15) * 15);

        $resultado = $this->mandar($businessId, $dono, self::TIPO_URGENTE, $local->toDateString(), $janela, $corpo, self::ids($novos), $novos->count());

        return $resultado === null ? ['status' => 'ja_avisado'] : ['status' => 'avisado', 'quantidade' => $novos->count(), 'resultado' => $resultado];
    }

    /** @return array{0: Politica, 1: int}|string */
    private function pronto(int $businessId): array|string
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no aviso ao dono.');
        }
        if (! self::sistemaLigado()) {
            return 'desligado_sistema';
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica === null || ! $politica->ligado) {
            return 'motor_desligado';
        }
        $dono = $this->dono->doNegocio($businessId);
        if ($dono === null) {
            return 'sem_dono';
        }

        return [$politica, $dono];
    }

    /** Ids de cartão que já chegaram ao app nos últimos 7 dias (cada urgente vai uma vez só). @return list<int> */
    private function jaForamAoApp(int $businessId, int $dono): array
    {
        $linhas = DB::table(AvisoAoDonoNoCelular::TABELA)->where('business_id', $businessId)->where('user_id', $dono)
            ->whereIn('tipo', [self::TIPO_RESUMO, self::TIPO_URGENTE])->where('resultado', 'enviado')
            ->where('data', '>=', now()->subDays(7)->toDateString())->pluck('tarefas');
        $ids = [];
        foreach ($linhas as $json) {
            foreach ((array) json_decode((string) $json, true) as $id) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * Grava a linha ANTES de mandar (duas rodadas ao mesmo tempo não mandam duas vezes), manda e guarda o
     * resultado. Null = a linha já existia.
     *
     * @param  list<int>  $tarefas
     */
    private function mandar(int $businessId, int $dono, string $tipo, string $data, string $janela, string $corpo, array $tarefas, int $quantidade): ?string
    {
        try {
            $linha = DB::table(AvisoAoDonoNoCelular::TABELA)->insertGetId([
                'business_id' => $businessId, 'user_id' => $dono, 'data' => $data, 'tipo' => $tipo, 'janela' => $janela,
                'tarefas' => $tarefas === [] ? null : json_encode($tarefas), 'quantidade' => min(65535, $quantidade),
                'total' => 0, 'resultado' => 'enviando', 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (QueryException) {
            return null;
        }
        try {
            // A mesma linha que o canal `database` do Laravel grava (sem carregar o User na CLI): o dono é o
            // usuário da empresa que DonoDaEmpresa devolveu para ESTE business_id.
            $n = new AvisoDaJanaNotification($tipo, $corpo);
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(), 'type' => AvisoDaJanaNotification::class,
                'notifiable_type' => \App\User::class, 'notifiable_id' => $dono,
                'data' => json_encode($n->toArray(new \stdClass()), JSON_UNESCAPED_UNICODE),
                'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $resultado = 'enviado';
        } catch (\Throwable $e) {
            Log::warning('forja.motor.aviso_app.falhou', ['business_id' => $businessId, 'tipo' => $tipo, 'erro' => $e->getMessage()]);
            $resultado = 'falhou';
        }
        DB::table(AvisoAoDonoNoCelular::TABELA)->where('business_id', $businessId)->where('id', $linha)
            ->update(['resultado' => $resultado, 'updated_at' => now()]);
        Log::info('forja.motor.aviso_app', ['business_id' => $businessId, 'tipo' => $tipo, 'quantidade' => $quantidade, 'resultado' => $resultado]);

        return $resultado;
    }

    /** Cartões esperando o dono, o urgente primeiro e depois pela nota. Controle nunca entra. @return Collection<int, Tarefa> */
    private function pendentes(int $businessId): Collection
    {
        return Tarefa::query()->where('business_id', $businessId)->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)->get()->toBase()
            ->sortBy(fn (Tarefa $t) => [$t->aviso === 'imediato' ? 0 : 1, -(float) $t->pontuacao, (int) $t->id])
            ->values();
    }

    /** Título do cartão, sem valor (aparece na tela bloqueada). */
    public static function titulo(Tarefa $t): string
    {
        return mb_substr(trim((string) $t->titulo), 0, 80);
    }

    /** @return list<int> */
    private static function ids(Collection $tarefas): array
    {
        return $tarefas->map(fn (Tarefa $t) => (int) $t->id)->values()->all();
    }

    private static function minutos(string $hora): int
    {
        $partes = array_map('intval', explode(':', $hora));

        return ($partes[0] ?? 0) * 60 + ($partes[1] ?? 0);
    }

    private function agoraLocal(int $businessId, ?CarbonImmutable $agora): CarbonImmutable
    {
        return ($agora ?? CarbonImmutable::now())->setTimezone(AvisoAoDonoNoCelular::fusoDaEmpresa($businessId));
    }

    private function jaTem(int $businessId, int $dono, string $data, string $tipo, string $janela): bool
    {
        return DB::table(AvisoAoDonoNoCelular::TABELA)->where('business_id', $businessId)->where('user_id', $dono)
            ->where('data', $data)->where('tipo', $tipo)->where('janela', $janela)->exists();
    }
}
