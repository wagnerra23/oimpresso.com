<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Atendimento\Nulo\SoRegistraAvisoAoUsuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Aviso diário ao DONO da empresa no celular (motor fase 4): "Você tem N cobranças para aprovar
 * hoje, total R$ X: <link>". O link abre a tela do celular, onde ele aprova pelo texto visto.
 *
 * DESLIGADO por padrão, em duas chaves que precisam estar ligadas juntas:
 *  - a do sistema, `projectmgmt.motor.aviso_dono_celular` (env FORJA_MOTOR_AVISO_DONO_CELULAR, false);
 *  - a da empresa, `forja_motor_politicas.resumo_whatsapp` (false por padrão; o dono liga na tela).
 * E só em horário comercial (`projectmgmt.motor.aviso_dono_horario`, seg a sex, 08:00 às 18:00),
 * no máximo uma vez por dia por dono (linha em `forja_motor_avisos_dono`) e só com cartão pendente.
 *
 * O destinatário é usuário INTERNO (o dono cadastrado em `business.owner_id`, conferido como dono),
 * nunca cliente final: aqui não passa nada pelo envio ao cliente (`AcaoAoCliente`). O canal é o
 * contrato `AvisaUsuarioWhatsapp`; hoje nenhum módulo o implementa e o padrão só registra no log.
 * O link é credencial de 12 h: não vai para o log nem para o banco, só para o canal (`$texto`);
 * o que pode ficar guardado é o `$gravado`, com o link trocado por um marcador.
 *
 * Tier 0 (ADR 0093): `business_id` vem do chamador (CLI não tem sessão) e entra em toda consulta.
 */
final class AvisoAoDonoNoCelular
{
    public const TABELA = 'forja_motor_avisos_dono';

    /** Ações que são cobrança (as mesmas de `ACOES_DE_COBRANCA` na tela). */
    public const COBRANCAS = ['cobrar_cliente', 'lembrar_titulo_grande', 'lembrar_antes_vencimento'];

    public const MARCA_LINK = '[link da tela do celular]';

    public function __construct(
        private readonly DonoDaEmpresa $dono,
        private readonly LinkDoCelular $link,
    ) {}

    /** Chave do sistema (padrão false). */
    public static function sistemaLigado(): bool
    {
        return (bool) config('projectmgmt.motor.aviso_dono_celular', false);
    }

    /** Horário do aviso em Brasília: dias e horas de `projectmgmt.motor.aviso_dono_horario`. */
    public static function horarioComercial(?CarbonImmutable $agora = null): bool
    {
        $agora = ($agora ?? CarbonImmutable::now('America/Sao_Paulo'))->setTimezone('America/Sao_Paulo');
        $cfg = (array) config('projectmgmt.motor.aviso_dono_horario', []);
        $dias = array_map('intval', (array) ($cfg['dias'] ?? [1, 2, 3, 4, 5]));
        $de = (string) ($cfg['de'] ?? '08:00');
        $ate = (string) ($cfg['ate'] ?? '18:00');
        $hora = $agora->format('H:i');

        return in_array((int) $agora->dayOfWeekIso, $dias, true) && $hora >= $de && $hora < $ate;
    }

    /**
     * Avisa o dono da empresa, se tudo deixar. Nunca lança por falta de canal.
     *
     * @return array{status: string, quantidade?: int, total?: float, resultado?: string}
     *   status: desligado_sistema | desligado_empresa | motor_desligado | fora_do_horario | sem_dono |
     *   ja_avisado | nada_pendente | avisado
     */
    public function avisar(int $businessId, ?CarbonImmutable $agora = null): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no aviso ao dono.');
        }
        $agora = ($agora ?? CarbonImmutable::now('America/Sao_Paulo'))->setTimezone('America/Sao_Paulo');

        if (! self::sistemaLigado()) {
            return ['status' => 'desligado_sistema'];
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica === null || ! $politica->resumo_whatsapp) {
            return ['status' => 'desligado_empresa'];
        }
        if (! $politica->ligado) {
            return ['status' => 'motor_desligado'];
        }
        if (! self::horarioComercial($agora)) {
            return ['status' => 'fora_do_horario'];
        }
        $dono = $this->dono->doNegocio($businessId);
        if ($dono === null) {
            return ['status' => 'sem_dono'];
        }
        $data = $agora->toDateString();
        if (DB::table(self::TABELA)->where('business_id', $businessId)->where('user_id', $dono)->where('data', $data)->exists()) {
            return ['status' => 'ja_avisado'];
        }

        $pendentes = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->get(['id', 'acao_tipo', 'rs_em_jogo']);
        if ($pendentes->isEmpty()) {
            return ['status' => 'nada_pendente'];
        }
        $cobrancas = $pendentes->filter(fn (Tarefa $t) => in_array((string) $t->acao_tipo, self::COBRANCAS, true));
        $total = round((float) $cobrancas->sum(fn (Tarefa $t) => (float) $t->rs_em_jogo), 2);
        $outras = $pendentes->count() - $cobrancas->count();

        // A linha do dia vem ANTES do envio: duas rodadas ao mesmo tempo não mandam duas vezes.
        try {
            $linha = DB::table(self::TABELA)->insertGetId([
                'business_id' => $businessId,
                'user_id'     => $dono,
                'data'        => $data,
                'quantidade'  => $pendentes->count(),
                'total'       => $total,
                'resultado'   => 'enviando',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        } catch (QueryException) {
            return ['status' => 'ja_avisado'];
        }

        $frase = self::frase($cobrancas->count(), $total, $outras);
        $url = $this->link->gerar($businessId, $dono);
        $canal = app()->bound(AvisaUsuarioWhatsapp::class) ? app(AvisaUsuarioWhatsapp::class) : new SoRegistraAvisoAoUsuario();
        try {
            $r = $canal->avisarUsuario($businessId, $dono, $frase.': '.$url, $frase.': '.self::MARCA_LINK);
            $resultado = $r['enviado'] ? 'enviado' : mb_substr((string) ($r['motivo'] ?? 'nao_enviado'), 0, 40);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.aviso_celular.falhou', ['business_id' => $businessId, 'user_id' => $dono, 'erro' => $e->getMessage()]);
            $resultado = 'falhou';
        }

        DB::table(self::TABELA)->where('business_id', $businessId)->where('id', $linha)->update(['resultado' => $resultado, 'updated_at' => now()]);
        Log::info('forja.motor.aviso_celular', ['business_id' => $businessId, 'user_id' => $dono, 'quantidade' => $pendentes->count(), 'resultado' => $resultado]);

        return ['status' => 'avisado', 'quantidade' => $pendentes->count(), 'total' => $total, 'resultado' => $resultado];
    }

    /**
     * "Você tem 3 cobranças para aprovar hoje, total R$ X", com "e mais N decisões" quando
     * há outras, ou "Você tem 2 decisões para tomar hoje" sem cobrança. Puro PHP.
     */
    public static function frase(int $cobrancas, float $total, int $outras): string
    {
        $mais = $outras === 1 ? '1 decisão' : $outras.' decisões';
        if ($cobrancas === 0) {
            return 'Você tem '.$mais.' para tomar hoje';
        }
        $frase = sprintf('Você tem %d %s para aprovar hoje, total %s', $cobrancas, $cobrancas === 1 ? 'cobrança' : 'cobranças', 'R$ '.number_format($total, 2, ',', '.'));

        return $outras > 0 ? $frase.', e mais '.$mais : $frase;
    }
}
