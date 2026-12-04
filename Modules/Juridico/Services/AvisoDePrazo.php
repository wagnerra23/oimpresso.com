<?php

declare(strict_types=1);

namespace Modules\Juridico\Services;

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\AvisoPrazo;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Aviso de prazo ao associado pelo WhatsApp (US-JURIDICO-007). Porta única: todo aviso passa por
 * {@see self::avisar()}, nesta ordem:
 *
 *  1. o marco é da lista ({@see AvisoPrazo::MARCOS}) e o prazo está aberto (cumprido não avisa);
 *  2. o advogado marcou o prazo para avisar o associado (`jr_prazos.avisar_associado`);
 *  3. o caso é da associação e a autorização dele está ATIVA com o pedido do associado (`avisos_whatsapp`);
 *  4. `juridico.avisos.ligado` (desligado por padrão: ligar manda WhatsApp a pessoas reais);
 *  5. o contrato do núcleo {@see AvisaClienteWhatsapp} está ligado (quem envia é o Modules/Whatsapp);
 *  6. o mesmo prazo e marco não avisa duas vezes (`jr_avisos_prazo`, único por prazo + marco).
 *
 * O texto é fixo e informativo: primeiro nome, a associação, a data e o que levar (quando o advogado preencheu). Nunca
 * a descrição do prazo, o tipo, número de processo ou outra orientação do advogado; nunca promete resultado.
 * Tudo com o `business_id` do prazo explícito (Tier 0 · ADR 0093): roda também no comando, sem sessão.
 */
final class AvisoDePrazo
{
    public const FECHO = 'Dúvidas, fale com o seu advogado.';

    /**
     * @return array{enviado: bool, motivo: string|null}
     */
    public function avisar(Prazo $prazo, string $marco): array
    {
        if (! in_array($marco, AvisoPrazo::MARCOS, true)) {
            return ['enviado' => false, 'motivo' => 'marco_invalido'];
        }
        if ($prazo->cumprido_em !== null) {
            return ['enviado' => false, 'motivo' => 'prazo_cumprido'];
        }
        if (! (bool) $prazo->avisar_associado) {
            return ['enviado' => false, 'motivo' => 'prazo_sem_aviso'];
        }
        $biz = (int) $prazo->business_id;
        $caso = Caso::withoutGlobalScopes() // SUPERADMIN: empresa explícita (o comando roda sem sessão).
            ->where('business_id', $biz)->whereKey($prazo->caso_id)->first();
        if ($caso === null || $caso->origem !== Caso::ORIGEM_ASSOCIACAO || empty($caso->autorizacao_id)) {
            return ['enviado' => false, 'motivo' => 'sem_autorizacao'];
        }
        $autorizacao = Autorizacao::withoutGlobalScopes() // SUPERADMIN: idem, empresa explícita.
            ->where('business_id', $biz)->whereKey($caso->autorizacao_id)->first();
        if ($autorizacao === null || ! $autorizacao->ativa()) {
            return ['enviado' => false, 'motivo' => 'sem_autorizacao'];
        }
        if (! (bool) $autorizacao->avisos_whatsapp) {
            return ['enviado' => false, 'motivo' => 'sem_pedido'];
        }
        if (! (bool) config('juridico.avisos.ligado', false)) {
            return ['enviado' => false, 'motivo' => 'desligado'];
        }
        if (! app()->bound(AvisaClienteWhatsapp::class)) {
            return ['enviado' => false, 'motivo' => 'whatsapp_indisponivel'];
        }
        if (AvisoPrazo::withoutGlobalScopes() // SUPERADMIN: idem, empresa explícita.
            ->where('business_id', $biz)->where('prazo_id', $prazo->id)->where('marco', $marco)->exists()) {
            return ['enviado' => false, 'motivo' => 'ja_avisado'];
        }
        $contato = $this->contato($biz, (int) $caso->paciente_id);
        if ($contato === null) {
            return ['enviado' => false, 'motivo' => 'sem_contato'];
        }

        $r = app(AvisaClienteWhatsapp::class)->avisar($biz, $contato, $this->texto($prazo, $marco));
        $saida = ['enviado' => (bool) $r['enviado'], 'motivo' => $r['motivo'] ?? null];
        if ($saida['enviado']) {
            try {
                AvisoPrazo::withoutGlobalScopes()->create([ // SUPERADMIN: grava na empresa do prazo (explícita).
                    'business_id' => $biz, 'prazo_id' => (int) $prazo->id, 'marco' => $marco, 'enviado_em' => now(),
                ]);
            } catch (QueryException) {
                // Corrida com outra execução: o único (prazo_id, marco) já segurou o segundo registro.
            }
        }

        return $saida;
    }

    /**
     * Texto do aviso (o mesmo no registro e na véspera), fixo e informativo, como o protótipo
     * `prototipos/associacoes/EmpJuridicoPrazo.dc.html`: primeiro nome, a associação, a data e o que levar.
     * Nada jurídico; sem o que levar, a linha "Leve:" não entra.
     */
    public function texto(Prazo $prazo, string $marco): string
    {
        $data = CarbonImmutable::parse($prazo->vence_em)->format('d/m/Y');
        $texto = $this->saudacao((int) $prazo->business_id, (int) $prazo->caso_id)." Você tem um compromisso no dia {$data}.";
        $levar = rtrim(trim((string) $prazo->o_que_levar), ' .');
        if ($levar !== '') {
            $texto .= " Leve: {$levar}.";
        }

        return $texto.' '.self::FECHO;
    }

    /** "Olá, <primeiro nome>. Aqui é a <associação>." — também usada na prévia da tela do caso. */
    public function saudacao(int $biz, int $casoId): string
    {
        $nome = $this->primeiroNome($biz, $casoId);
        $quem = $this->nomeDaAssociacao($biz) ?? 'sua associação';

        return ($nome !== null ? "Olá, {$nome}." : 'Olá.')." Aqui é a {$quem}.";
    }

    private function primeiroNome(int $biz, int $casoId): ?string
    {
        $pacienteId = Caso::withoutGlobalScopes() // SUPERADMIN: empresa explícita.
            ->where('business_id', $biz)->whereKey($casoId)->value('paciente_id');
        $contato = $pacienteId === null ? null : $this->contato($biz, (int) $pacienteId);
        if ($contato === null) {
            return null;
        }
        $nome = trim((string) DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->value('name'));
        $primeiro = $nome === '' ? '' : (string) preg_split('/\s+/u', $nome)[0];

        return $primeiro === '' ? null : $primeiro;
    }

    private function contato(int $biz, int $pacienteId): ?int
    {
        if (! class_exists(Paciente::class)) {
            return null;
        }
        $id = Paciente::withoutGlobalScopes() // SUPERADMIN: paciente da empresa do prazo (explícita).
            ->where('business_id', $biz)->whereKey($pacienteId)->whereNull('blocked_at')->value('contact_id');

        return $id === null ? null : (int) $id;
    }

    private function nomeDaAssociacao(int $biz): ?string
    {
        $nome = DB::table('business')->where('id', $biz)->value('name');

        return is_string($nome) && trim($nome) !== '' ? trim($nome) : null;
    }
}
