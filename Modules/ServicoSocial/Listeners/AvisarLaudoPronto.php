<?php

declare(strict_types=1);

namespace Modules\ServicoSocial\Listeners;

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Contracts\Saude\EtapaDoLaudo;
use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Support\Facades\DB;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Events\LaudoConjuntoConcluido;
use Modules\ServicoSocial\Services\Auditar;

/**
 * "Seu laudo ficou pronto" (E1-05 · ADR 0478): quando a última profissão assina, o paciente recebe
 * o aviso no WhatsApp pelo contrato do núcleo ({@see AvisaClienteWhatsapp}, que confere o canal e o
 * consentimento de mensagens), a etapa do pedido da carteirinha avança ({@see EtapaDoLaudo}) e o
 * fato entra na linha do tempo. Tudo uma vez só: `ss_avisos_laudo` tem um aviso por laudo, e a linha é
 * reservada (insertOrIgnore no UNIQUE) ANTES do envio — quem não reserva não manda.
 *
 * A mensagem não leva nada clínico: nem CID, nem conclusão, nem nome de profissional.
 */
final class AvisarLaudoPronto
{
    public const TEXTO = 'Olá! Seu laudo ficou pronto: toda a equipe já assinou. %s vai combinar com você como entregar. Se tiver dúvida, responda esta mensagem.';

    public function __construct(private readonly Auditar $auditar) {}

    public function handle(LaudoConjuntoConcluido $e): void
    {
        $laudo = Laudo::query()->where('business_id', $e->businessId)->whereKey($e->laudoId)->first();
        if ($laudo === null || $laudo->concluido_em === null) {
            return;
        }
        // Reserva ANTES de enviar (UNIQUE por laudo): quem não conseguiu reservar não manda. Dois
        // disparos juntos (fila repetida, evento duplicado) nunca mandam duas mensagens.
        $reservou = DB::table('ss_avisos_laudo')->insertOrIgnore(['business_id' => $e->businessId, 'laudo_id' => $laudo->id, 'resultado' => 'enviando', 'created_at' => now()]);
        if ($reservou !== 1) {
            return;
        }
        $contato = $this->contato($e->businessId, (int) $laudo->paciente_id);
        $resultado = 'sem_contato';
        if ($contato !== null && app()->bound(AvisaClienteWhatsapp::class)) {
            $nome = (string) DB::table('business')->where('id', $e->businessId)->value('name');
            // Fora da trava do envio automático (exceção do [W] 2026-12-23: saúde, perícia e prazos).
            $r = app(TravaDeEnvioAoCliente::class)->foraDaTrava(fn () => app(AvisaClienteWhatsapp::class)->avisar($e->businessId, $contato, sprintf(self::TEXTO, $nome !== '' ? $nome : 'A clínica')));
            $resultado = $r['enviado'] ? 'enviado' : (string) ($r['motivo'] ?? 'nao_enviado');
        } elseif ($contato !== null) {
            $resultado = 'sem_canal';
        }
        DB::table('ss_avisos_laudo')->where('business_id', $e->businessId)->where('laudo_id', $laudo->id)->update(['resultado' => mb_substr($resultado, 0, 40)]);
        $this->auditar->registrar($e->businessId, null, 'laudo_pronto_avisado', (int) $laudo->plano_id, 'laudo', (int) $laudo->id, ['resultado' => $resultado]);

        if ($contato !== null) {
            app(EtapaDoLaudo::class)->laudoPronto($e->businessId, $contato);
        }
        if (class_exists(\Modules\Fisio\Services\Jornada\JornadaDoPaciente::class)) {
            app(\Modules\Fisio\Services\Jornada\JornadaDoPaciente::class)
                ->registrar($e->businessId, (int) $laudo->paciente_id, 'laudo_pronto', 'ss_laudos', (int) $laudo->id, $laudo->concluido_em);
        }
    }

    /** Contato (contacts.id) do paciente da linha de cuidado, na empresa do laudo; null se bloqueado. */
    private function contato(int $biz, int $pacienteId): ?int
    {
        if (! class_exists(\Modules\NucleoPaciente\Entities\Paciente::class)) {
            return null;
        }
        // SUPERADMIN: listener sem sessão garantida — empresa do laudo, explícita. Dono do paciente: NucleoPaciente (ADR 0466).
        $id = \Modules\NucleoPaciente\Entities\Paciente::withoutGlobalScopes()->where('business_id', $biz)->whereKey($pacienteId)->whereNull('blocked_at')->value('contact_id');

        return $id === null ? null : (int) $id;
    }
}
