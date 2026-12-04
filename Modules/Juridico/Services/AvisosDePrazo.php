<?php

declare(strict_types=1);

namespace Modules\Juridico\Services;

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\PedidoAviso;
use Modules\Juridico\Entities\Prazo;
use Modules\LinhaCuidado\Services\PacientesDaLinha;

/**
 * Aviso de prazo ao associado pelo WhatsApp (US-JURIDICO-007).
 *
 * Só sai para quem PEDIU no app (jr_pedidos_aviso ativo), com a autorização ainda ativa, e só para o prazo que o
 * advogado marcou como perícia, recurso ou audiência. A mensagem leva o tipo, a data e o que levar; nunca a
 * descrição do prazo, o tipo do caso, o nome do advogado nem conteúdo jurídico.
 *
 * Envio pelo contrato do núcleo ({@see AvisaClienteWhatsapp}): ele confere o canal da empresa, o consentimento de
 * mensagens e o celular do contato. Um aviso por prazo: a linha de `jr_avisos_prazo` (UNIQUE) é reservada ANTES do
 * envio — rodar o comando duas vezes nunca manda duas mensagens.
 *
 * Roda no comando, sem sessão: toda leitura filtra `business_id` explicitamente (ADR 0093).
 */
class AvisosDePrazo
{
    public const TEXTO = "Olá! Lembrete da %s: %s em %s.%s\n\nEste é um aviso de data. Dúvidas sobre o caso, fale com o seu advogado.";

    public function __construct(
        private readonly PacientesDaLinha $pacientes,
        private readonly RegistroDeAcesso $registro,
    ) {}

    /** O associado pediu o aviso deste caso e não cancelou? */
    public function pedido(Caso $caso): bool
    {
        // SUPERADMIN: chamado também do app do paciente, sem sessão — empresa do caso, explícita (ADR 0093).
        return PedidoAviso::withoutGlobalScopes()->ativos()
            ->where('business_id', (int) $caso->business_id)->where('caso_id', (int) $caso->id)->exists();
    }

    /**
     * Manda os avisos do dia de uma empresa: prazos marcados, não cumpridos, que vencem daqui a
     * `juridico.aviso_dias_antes` dias. Devolve quantos avisos foram aceitos para envio.
     */
    public function enviarDoDia(int $businessId, CarbonImmutable $hoje): int
    {
        $dia = $hoje->addDays(max(0, (int) config('juridico.aviso_dias_antes', 2)))->toDateString();
        // SUPERADMIN: comando sem sessão — filtro explícito por business_id (ADR 0093).
        $prazos = Prazo::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereNotNull('aviso_associado')
            ->whereNull('cumprido_em')
            ->whereDate('vence_em', $dia)
            ->whereIn('caso_id', PedidoAviso::withoutGlobalScopes()->ativos()->where('business_id', $businessId)->select('caso_id')) // SUPERADMIN: idem.
            ->orderBy('id')
            ->get();
        if ($prazos->isEmpty()) {
            return 0;
        }
        $nome = (string) DB::table('business')->where('id', $businessId)->value('name');
        $enviados = 0;
        foreach ($prazos as $prazo) {
            // SUPERADMIN: idem — o caso da mesma empresa, ainda com a autorização do associado ativa.
            $caso = Caso::withoutGlobalScopes()->with(['autorizacao' => fn ($q) => $q->withoutGlobalScopes()])
                ->where('business_id', $businessId)->where('origem', Caso::ORIGEM_ASSOCIACAO)->find($prazo->caso_id);
            if ($caso === null || $caso->autorizacao === null || ! $caso->autorizacao->ativa()) {
                continue;
            }
            if ($this->enviar($caso, $prazo, $nome !== '' ? $nome : 'associação')) {
                $enviados++;
            }
        }

        return $enviados;
    }

    public static function texto(string $associacao, Prazo $prazo): string
    {
        $tipo = (string) config("juridico.avisos_associado.{$prazo->aviso_associado}", 'Compromisso');
        $levar = trim((string) $prazo->levar);

        return sprintf(self::TEXTO, $associacao, $tipo, $prazo->vence_em->format('d/m/Y'), $levar !== '' ? "\nLeve: {$levar}." : '');
    }

    private function enviar(Caso $caso, Prazo $prazo, string $associacao): bool
    {
        $biz = (int) $caso->business_id;
        $reservou = DB::table('jr_avisos_prazo')->insertOrIgnore([
            'business_id' => $biz, 'caso_id' => $caso->id, 'prazo_id' => $prazo->id, 'resultado' => 'enviando', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($reservou !== 1) {
            return false;
        }
        $contato = $this->pacientes->contato((int) $caso->paciente_id);
        $resultado = 'sem_contato';
        if ($contato !== null && app()->bound(AvisaClienteWhatsapp::class)) {
            $r = app(AvisaClienteWhatsapp::class)->avisar($biz, $contato, self::texto($associacao, $prazo));
            $resultado = $r['enviado'] ? 'enviado' : (string) ($r['motivo'] ?? 'nao_enviado');
        } elseif ($contato !== null) {
            $resultado = 'sem_canal';
        }
        DB::table('jr_avisos_prazo')->where('business_id', $biz)->where('prazo_id', $prazo->id)
            ->update(['resultado' => mb_substr($resultado, 0, 40), 'updated_at' => now()]);
        $this->registro->doCaso($caso, null, 'aviso_prazo', ['prazo_id' => $prazo->id, 'resultado' => $resultado]);
        if ($resultado !== 'enviado') {
            Log::info('[juridico.aviso_prazo] aviso não saiu', ['business_id' => $biz, 'prazo_id' => $prazo->id, 'resultado' => $resultado]);
        }

        return $resultado === 'enviado';
    }
}
