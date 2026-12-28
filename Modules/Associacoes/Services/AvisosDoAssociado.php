<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associada;
use Modules\Direitos\Entities\Pedido;
use Modules\Fisio\Entities\Appointment;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Avisos ao associado pelo WhatsApp (C2 · US-ASSOC-027): prazos do Direitos, consultas e etapas do
 * laudo/carteirinha. Porta única: todo aviso passa por {@see self::avisar()}, nesta ordem:
 *
 *  1. o tipo é da lista fechada {@see self::TIPOS};
 *  2. o aceite `whatsapp` do PRÓPRIO associado está vigente — sem ele, nada sai e nada é chamado;
 *  3. `associacoes.avisos.ligado` (desligado por padrão: ligar manda WhatsApp a pessoas reais);
 *  4. o mesmo aviso (tipo + chave) não sai duas vezes para o mesmo associado (`assoc_avisos`);
 *  5. o envio é do Modules/Whatsapp pelo contrato do núcleo {@see AvisaClienteWhatsapp} — canal,
 *     contato da mesma empresa, opt-out e celular são conferidos lá. Sem a ligação, nada sai.
 *
 * Os textos são informativos: nunca prometem resultado, cura ou deferimento.
 */
final class AvisosDoAssociado
{
    public const TIPOS = ['prazo_direitos', 'consulta', 'etapa_laudo'];

    public function __construct(private readonly Consentimentos $consentimentos) {}

    /**
     * @return array{enviado: bool, motivo: string|null}
     */
    public function avisar(Associada $associada, string $tipo, string $chave, string $texto): array
    {
        if (! in_array($tipo, self::TIPOS, true)) {
            throw new InvalidArgumentException("Tipo de aviso '{$tipo}' fora da lista.");
        }
        if (! $this->consentimentos->vigente($associada, Consentimentos::WHATSAPP)) {
            return ['enviado' => false, 'motivo' => 'sem_aceite'];
        }
        if (! (bool) config('associacoes.avisos.ligado', false)) {
            return ['enviado' => false, 'motivo' => 'desligado'];
        }
        if (! app()->bound(AvisaClienteWhatsapp::class)) {
            return ['enviado' => false, 'motivo' => 'whatsapp_indisponivel'];
        }
        $biz = (int) $associada->business_id;
        if ($this->jaAvisado($biz, (int) $associada->id, $tipo, $chave)) {
            return ['enviado' => false, 'motivo' => 'ja_avisado'];
        }

        // Fora da trava do envio automático (exceção do [W] 2026-12-23: saúde, perícia e prazos).
        $r = app(TravaDeEnvioAoCliente::class)->foraDaTrava(fn () => app(AvisaClienteWhatsapp::class)->avisar($biz, (int) $associada->contact_id, $texto));
        $saida = ['enviado' => (bool) $r['enviado'], 'motivo' => $r['motivo']];
        if ($saida['enviado'] && Schema::hasTable('assoc_avisos')) {
            DB::table('assoc_avisos')->insertOrIgnore([
                'business_id' => $biz,
                'associada_id' => (int) $associada->id,
                'tipo' => $tipo,
                'chave' => mb_substr($chave, 0, 120),
                'enviado_em' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $saida;
    }

    /**
     * A associação marcou uma etapa nova do pedido da carteirinha/laudo (US-ASSOC-019).
     *
     * @return array{enviado: bool, motivo: string|null}
     */
    public function etapaDoLaudo(Associada $associada, int $etapa): array
    {
        $e = PedidoDeCarteirinha::ETAPAS[$etapa] ?? null;
        if ($e === null) {
            return ['enviado' => false, 'motivo' => 'etapa_invalida'];
        }
        $texto = "Seu pedido da carteirinha andou: etapa {$etapa} de 6, \"{$e['titulo']}\". {$e['dica']} "
            .'Veja os detalhes na sua área da associação.';

        return $this->avisar($associada, 'etapa_laudo', 'etapa:'.$etapa, $texto);
    }

    /**
     * Consulta marcada para amanhã (agenda do Fisio). Só data e hora: nada clínico.
     *
     * @return array{enviado: bool, motivo: string|null}
     */
    public function consulta(Associada $associada, int $consultaId, Carbon $quando): array
    {
        $texto = 'Lembrete: você tem consulta marcada em '.$quando->format('d/m/Y \à\s H:i').'. '
            .'Se não puder ir, avise com antecedência para liberar o horário.';

        return $this->avisar($associada, 'consulta', 'consulta:'.$consultaId, $texto);
    }

    /**
     * Perícia marcada ou prazo de recurso perto do fim (pedido do Modules/Direitos).
     *
     * @return array{enviado: bool, motivo: string|null}
     */
    public function prazoDireitos(Associada $associada, int $pedidoId, string $oQue, Carbon $quando): array
    {
        $texto = $oQue === 'pericia'
            ? 'Lembrete: a perícia do seu pedido está marcada para '.$quando->format('d/m/Y \à\s H:i').'. Leve documento com foto, laudos e exames originais e receitas recentes.'
            : 'Atenção ao prazo: pela nossa conta, o prazo para recorrer do seu pedido vai até '.$quando->format('d/m/Y').'. Confira a data na carta de decisão e procure um advogado ou a Defensoria Pública.';
        $texto .= ' Aviso informativo, não substitui orientação jurídica.';

        return $this->avisar($associada, 'prazo_direitos', $oQue.':'.$pedidoId.':'.$quando->toDateString(), $texto);
    }

    /**
     * Varredura do dia para uma empresa: consultas de amanhã (Fisio) e prazos do Direitos (perícia
     * amanhã; prazo de recurso que acaba nos próximos `associacoes.avisos.dias_prazo` dias), só de
     * quem é associado ativo DESTA empresa. Devolve quantos saíram e quantos foram barrados.
     *
     * @return array{enviados: int, barrados: int}
     */
    public function varrer(int $businessId, Carbon $hoje): array
    {
        $associadas = Associada::withoutGlobalScopes() // SUPERADMIN: comando sem sessão; empresa explícita.
            ->where('business_id', $businessId)
            ->where('situacao', 'ativa')
            ->get()
            ->keyBy(static fn (Associada $a) => (int) $a->contact_id);
        if ($associadas->isEmpty()) {
            return ['enviados' => 0, 'barrados' => 0];
        }

        $enviados = 0;
        $barrados = 0;
        /** @param array{enviado: bool, motivo: string|null} $r */
        $conta = static function (array $r) use (&$enviados, &$barrados): void {
            if ($r['enviado']) {
                $enviados++;
            } else {
                $barrados++;
            }
        };

        $pacientes = $this->pacientesPorContato($businessId, $associadas->keys()->all());
        if ($pacientes !== []) {
            $amanha = $hoje->copy()->addDay();
            if (Schema::hasTable('fisio_appointments')) {
                // Dono é o Fisio: lido pelo Model dele (D5 · ADR 0485), linhas cruas como antes.
                Appointment::withoutGlobalScopes() // SUPERADMIN: empresa explícita logo abaixo; roda fora de sessão (rotina).
                    ->where('business_id', $businessId)
                    ->whereIn('patient_id', array_keys($pacientes))
                    ->whereBetween('starts_at', [$amanha->copy()->startOfDay(), $amanha->copy()->endOfDay()])
                    ->whereNotIn('status', ['cancelado', 'faltou'])
                    ->orderBy('starts_at')
                    ->toBase()
                    ->get(['id', 'patient_id', 'starts_at'])
                    ->each(function ($c) use ($associadas, $pacientes, $conta): void {
                        $conta($this->consulta($associadas[$pacientes[(int) $c->patient_id]], (int) $c->id, Carbon::parse((string) $c->starts_at)));
                    });
            }
            if (Schema::hasTable('dr_pedidos')) {
                $ate = $hoje->copy()->addDays(max(1, (int) config('associacoes.avisos.dias_prazo', 5)));
                // Dono é o Direitos: lido pelo Model dele (D5 · ADR 0485), linhas cruas como antes.
                Pedido::withoutGlobalScopes() // SUPERADMIN: empresa explícita logo abaixo; roda fora de sessão (rotina).
                    ->where('business_id', $businessId)
                    ->whereIn('paciente_id', array_keys($pacientes))
                    ->where(static function ($q) use ($amanha, $hoje, $ate): void {
                        $q->where(static fn ($p) => $p->where('situacao', 'pericia_marcada')->whereBetween('pericia_em', [$amanha->copy()->startOfDay(), $amanha->copy()->endOfDay()]))
                            ->orWhere(static fn ($p) => $p->where('situacao', 'decidido')->where('resultado', 'indeferido')->whereBetween('prazo_recurso_ate', [$hoje->toDateString(), $ate->toDateString()]));
                    })
                    ->toBase()
                    ->get(['id', 'paciente_id', 'situacao', 'pericia_em', 'prazo_recurso_ate'])
                    ->each(function ($p) use ($associadas, $pacientes, $conta): void {
                        $a = $associadas[$pacientes[(int) $p->paciente_id]];
                        $conta($p->situacao === 'pericia_marcada'
                            ? $this->prazoDireitos($a, (int) $p->id, 'pericia', Carbon::parse((string) $p->pericia_em))
                            : $this->prazoDireitos($a, (int) $p->id, 'recurso', Carbon::parse((string) $p->prazo_recurso_ate)));
                    });
            }
        }

        return ['enviados' => $enviados, 'barrados' => $barrados];
    }

    /**
     * paciente_id => contact_id dos pacientes do Fisio (dono do paciente) que são estes contatos.
     *
     * @param  list<int>  $contatos
     * @return array<int, int>
     */
    private function pacientesPorContato(int $businessId, array $contatos): array
    {
        if ($contatos === [] || ! Schema::hasTable('np_pacientes')) {
            return [];
        }

        // Dono é o NucleoPaciente: lido pelo Model dele (ADR 0466 · D5 · ADR 0485).
        return Paciente::withoutGlobalScopes() // SUPERADMIN: empresa explícita logo abaixo; roda fora de sessão (rotina).
            ->where('business_id', $businessId)
            ->whereIn('contact_id', $contatos)
            ->whereNull('blocked_at')
            ->toBase()
            ->pluck('contact_id', 'id')
            ->mapWithKeys(static fn ($contato, $id) => [(int) $id => (int) $contato])
            ->all();
    }

    private function jaAvisado(int $businessId, int $associadaId, string $tipo, string $chave): bool
    {
        return Schema::hasTable('assoc_avisos') && DB::table('assoc_avisos')
            ->where('business_id', $businessId)
            ->where('associada_id', $associadaId)
            ->where('tipo', $tipo)
            ->where('chave', mb_substr($chave, 0, 120))
            ->exists();
    }
}
