<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Atendimento\Nulo\SoRegistraAvisoAoUsuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\ResponsaveisDoMotor;

/**
 * O aviso da manhã a quem responde por uma área (ADR 0506, UC-MOTOR-507): no WhatsApp do cadastro da
 * pessoa, na mesma janela do resumo do dono, uma vez por dia e só quando há decisão das áreas dela
 * esperando. O texto diz quantas e de quais áreas, e leva o endereço da Jana, que pede login: não há
 * link assinado (a credencial de 12 h é só do dono, {@see AvisoAoDonoNoCelular}).
 *
 * Entra o que ainda está com a pessoa: a tarefa que passou {@see ResponsaveisDoMotor::HORAS_ATE_VOLTAR}
 * sem resposta já voltou ao dono e não é avisada a ela. As mesmas chaves do aviso ao dono: a do
 * sistema, a da empresa (`resumo_whatsapp`) e o motor ligado; mais o Jana Pro, sem o qual ninguém
 * responde por área. Uma linha por pessoa e dia em `forja_motor_avisos_dono` (tipo `responsavel`),
 * gravada antes de mandar: duas rodadas ao mesmo tempo não mandam duas vezes.
 *
 * Tier 0 (ADR 0093): `business_id` vem do chamador e entra em toda consulta; a pessoa é da empresa.
 */
final class AvisoAoResponsavel
{
    public const TIPO = 'responsavel';

    public function __construct(private readonly ResponsaveisDoMotor $responsaveis) {}

    /**
     * @return array{status: string, avisados?: int}
     *   status: desligado_sistema | desligado_empresa | motor_desligado | fora_do_horario | ninguem | feito
     */
    public function rodada(int $businessId, ?CarbonImmutable $agora = null): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no aviso a quem responde.');
        }
        if (! AvisoAoDonoNoCelular::sistemaLigado()) {
            return ['status' => 'desligado_sistema'];
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica === null || ! $politica->resumo_whatsapp) {
            return ['status' => 'desligado_empresa'];
        }
        if (! $politica->ligado) {
            return ['status' => 'motor_desligado'];
        }

        $local = ($agora ?? CarbonImmutable::now())->setTimezone(AvisoAoDonoNoCelular::fusoDaEmpresa($businessId));
        [$h, $m] = array_map('intval', explode(':', AvisoAoDonoNoCelular::horaDoResumo($politica->hora_resumo ?? null)));
        $janela = max(1, (int) config('projectmgmt.motor.aviso_dono_resumo_janela_horas', 3)) * 60;
        $minuto = (int) $local->hour * 60 + (int) $local->minute;
        if (! AvisoAoDonoNoCelular::diaPermitido($local) || $minuto < $h * 60 + $m || $minuto >= $h * 60 + $m + $janela) {
            return ['status' => 'fora_do_horario'];
        }

        // Pessoa => áreas dela. Sem o Pro a lista do plano é vazia (areasDe confere por pessoa).
        $porPessoa = [];
        foreach ($this->responsaveis->lista($businessId) as $area => $userId) {
            if ($userId !== null) {
                $porPessoa[$userId][] = $area;
            }
        }
        $avisados = 0;
        foreach ($porPessoa as $userId => $areas) {
            $areas = array_values(array_intersect($areas, $this->responsaveis->areasDe($businessId, $userId)));
            if ($areas !== [] && $this->avisar($businessId, $userId, $areas, $local)) {
                $avisados++;
            }
        }

        return $porPessoa === [] ? ['status' => 'ninguem'] : ['status' => 'feito', 'avisados' => $avisados];
    }

    /** @param  list<string>  $areas */
    private function avisar(int $businessId, int $userId, array $areas, CarbonImmutable $local): bool
    {
        $nome = DB::table('users')->where('business_id', $businessId)->where('id', $userId)->value('first_name');
        if ($nome === null) {
            return false;
        }
        $esperando = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('acao_tipo', ResponsaveisDoMotor::acoesDas($areas))
            // O dono pegou para si ("Decidir eu mesmo"): não é mais desta pessoa.
            ->when(Schema::hasColumn('forja_motor_tarefas', 'com_o_dono_em'), fn ($q) => $q->whereNull('com_o_dono_em'))
            ->where('created_at', '>', $local->subHours(ResponsaveisDoMotor::HORAS_ATE_VOLTAR))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if ($esperando === []) {
            return false;
        }

        try {
            $linha = DB::table(AvisoAoDonoNoCelular::TABELA)->insertGetId([
                'business_id' => $businessId,
                'user_id'     => $userId,
                'data'        => $local->toDateString(),
                'tipo'        => self::TIPO,
                'janela'      => '',
                'tarefas'     => json_encode($esperando),
                'quantidade'  => min(65535, count($esperando)),
                'total'       => 0,
                'resultado'   => 'enviando',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        } catch (QueryException) {
            return false;
        }

        $texto = self::texto(trim((string) $nome), count($esperando), (int) $local->hour, array_map(fn (string $a): string => ResponsaveisDoMotor::ROTULOS[$a] ?? $a, $areas));
        $canal = app()->bound(AvisaUsuarioWhatsapp::class) ? app(AvisaUsuarioWhatsapp::class) : new SoRegistraAvisoAoUsuario();
        try {
            $r = $canal->avisarUsuario($businessId, $userId, $texto, $texto);
            $resultado = $r['enviado'] ? 'enviado' : mb_substr((string) ($r['motivo'] ?? 'nao_enviado'), 0, 40);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.aviso_responsavel.falhou', ['business_id' => $businessId, 'user_id' => $userId, 'erro' => $e->getMessage()]);
            $resultado = 'falhou';
        }
        DB::table(AvisoAoDonoNoCelular::TABELA)->where('business_id', $businessId)->where('id', $linha)->update(['resultado' => $resultado, 'updated_at' => now()]);
        Log::info('forja.motor.aviso_responsavel', ['business_id' => $businessId, 'user_id' => $userId, 'quantidade' => count($esperando), 'resultado' => $resultado]);

        return true;
    }

    /**
     * "Bom dia, Eliana! 2 decisões de financeiro e fiscal esperam você na Jana: <endereço>".
     *
     * @param  int  $hora  hora local da empresa, para o cumprimento
     * @param  list<string>  $rotulos
     */
    public static function texto(string $nome, int $quantas, int $hora, array $rotulos): string
    {
        $a = array_map('mb_strtolower', $rotulos);
        $areas = count($a) > 1 ? implode(', ', array_slice($a, 0, -1)).' e '.$a[count($a) - 1] : ($a[0] ?? '');
        $oque = $quantas === 1 ? '1 decisão de '.$areas.' espera' : $quantas.' decisões de '.$areas.' esperam';

        $oi = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');

        return sprintf('%s%s! %s você na Jana: %s', $oi, $nome !== '' ? ', '.$nome : '', $oque, rtrim((string) config('app.url'), '/').'/ia');
    }
}
