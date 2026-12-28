<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\BotMenu;

use App\Contracts\Motor\AtendenteDoCliente;
use App\Exceptions\LimiteDeIaAtingido;
use App\Scopes\ScopeByBusiness;
use App\Services\Envio\TravaDeEnvioAoCliente;
use App\Support\Privacy\PiiRedactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Entities\WhatsappContactBotOverride;
use Modules\Whatsapp\Jobs\ResponderComoAssistenteJob;

/**
 * Assistente virtual no WhatsApp: preço de tabela e andamento do pedido, no lugar do menu, no canal que a empresa escolheu
 * (US-WA-333). Usa as mesmas guardas e o mesmo envio do {@see MenuDeAtendimento}; o que dizer vem do contrato
 * {@see AtendenteDoCliente}.
 *
 * Só fala com quatro sins: `robo_whatsapp.enabled`, a função da empresa, o canal escolhido e a trava de envio a cliente
 * liberada para o número. Sai de cena quando a pessoa pede, reclama, manda arquivo, pergunta o que ele não sabe, passa do
 * limite do dia ou a IA para: a conversa vai para `awaiting_human`. "PARAR" cala o robô naquela conversa até a pessoa
 * escrever "VOLTAR". Tudo o que ele fez fica em `whatsapp_robo_registros`. Tier 0 (ADR 0093): empresa da mensagem.
 */
final class AssistenteVirtual
{
    public const MENSAGENS_DE_CONTEXTO = 10;

    public function __construct(private readonly MenuDeAtendimento $menu, private readonly AtendenteDoCliente $atendente) {}

    /** O canal é do assistente? Então ele cuida (fora da requisição do webhook) e o menu não responde. */
    public function assume(Message $inbound): bool
    {
        if (! config('robo_whatsapp.enabled', false) || ($conversa = $this->menu->conversaSemAtendente($inbound)) === null
            || ! $this->atendente->ativo((int) $inbound->business_id, (int) $conversa->channel_id)) {
            return false;
        }
        // Espera um pouco: quem escreve em pedaços recebe uma resposta só, com tudo lido.
        ResponderComoAssistenteJob::dispatch((int) $inbound->business_id, (int) $inbound->id)->delay(now()->addSeconds(max(0, (int) config('robo_whatsapp.espera_segundos', 6))));

        return true;
    }

    public function responder(int $businessId, int $mensagemId): void
    {
        // SUPERADMIN: roda na fila, sem sessão; filtro explícito por business_id.
        $inbound = Message::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->where('id', $mensagemId)->first();
        if ($inbound === null || ! config('robo_whatsapp.enabled', false) || ($conversa = $this->menu->conversaSemAtendente($inbound)) === null
            || ! $this->atendente->ativo($businessId, (int) $conversa->channel_id) || ($canal = $this->menu->canal($conversa)) === null
            || $this->mensagens($conversa)->where('direction', Message::DIRECTION_INBOUND)->where('id', '>', $inbound->id)->exists()) { // a mais nova responde por todas
            return;
        }
        if ($conversa->contact_id !== null && ! WhatsappContactBotOverride::resolvedFor($businessId, (int) $conversa->contact_id)) {
            return; // o atendente desligou o robô para este contato
        }
        if (! app(TravaDeEnvioAoCliente::class)->permite($conversa->getAttribute('phone_e164') ?: (string) $conversa->customer_external_id, 'whatsapp.robo', $businessId)) {
            return; // antes de gastar IA
        }
        // Cada mensagem é respondida uma vez, mesmo se a fila repetir.
        if (DB::table('whatsapp_robo_registros')->insertOrIgnore(['business_id' => $businessId, 'conversation_id' => $conversa->id, 'recebida_id' => $inbound->id, 'desfecho' => 'conversa', 'motivo' => 'lendo', 'created_at' => now(), 'updated_at' => now()]) === 0) {
            return;
        }
        $registro = DB::table('whatsapp_robo_registros')->where('business_id', $businessId)->where('recebida_id', $inbound->id);

        $estado = $this->sessao($conversa)->value('estado');
        $texto = trim((string) $inbound->body);
        if ($estado === 'robo_parou' && preg_match('/^\s*voltar\W*$/iu', $texto) !== 1) {
            $registro->update(['motivo' => 'pediu_para_parar']);

            return;
        }
        $recomeca = $estado === 'robo_parou' || $this->paradaHaTempo($conversa);
        // Alguém da equipe escreveu há pouco, mesmo sem assumir a conversa: o robô não se mete.
        $humano = $this->mensagens($conversa)->where('direction', Message::DIRECTION_OUTBOUND)->where('is_internal_note', false)->where('sender_kind', 'human')->where('created_at', '>=', now()->subHours(MenuDeAtendimento::HORAS_PARA_REINICIAR))->exists();
        if ($humano || ($estado === 'robo_pessoa' && ! $recomeca)) {
            $registro->update(['motivo' => 'com_pessoa']);

            return;
        }
        $novo = $recomeca || $estado === null || ! str_starts_with((string) $estado, 'robo');
        $r = $this->decidir($conversa, $inbound, $texto);
        $corpo = $novo ? trim($this->atendente->apresentacao($businessId)."\n\n".$r['texto']) : $r['texto'];
        $saiu = $this->menu->responder($conversa, $canal, $corpo);
        if ($saiu === null || $saiu->refresh()->status === 'failed') { // o cliente não recebeu: uma pessoa precisa saber
            $r = ['desfecho' => 'pessoa', 'motivo' => 'nao_saiu'] + $r;
        }

        $this->sessao($conversa)->updateOrInsert(['business_id' => $businessId, 'conversation_id' => $conversa->id],
            ['estado' => ['pessoa' => 'robo_pessoa', 'parar' => 'robo_parou'][$r['desfecho']] ?? 'robo', 'tentativas' => 0, 'updated_at' => now(), 'created_at' => now()]);
        $conversa->forceFill(['bot_handling' => ! in_array($r['desfecho'], ['pessoa', 'parar'], true)] + ($r['desfecho'] === 'pessoa' ? ['status' => Conversation::STATUS_AWAITING_HUMAN] : []))->save();
        if ($r['desfecho'] === 'pessoa') {
            $this->resumirParaAEquipe($conversa, $canal->type, $r);
        }
        $registro->update(['resposta_id' => $saiu?->id, 'desfecho' => $r['desfecho'], 'motivo' => $r['motivo'], 'dados_json' => $r['dados'] === [] ? null : json_encode($r['dados'], JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    }

    private const MOTIVOS = ['pediu' => 'o cliente pediu uma pessoa', 'nao_sei' => 'não achei a resposta', 'arquivo' => 'o cliente mandou um arquivo', 'reclamacao' => 'é uma reclamação', 'desconto' => 'o cliente pediu desconto',
        'limite_do_dia' => 'a conversa passou do limite do dia', 'limite_de_ia' => 'o limite de IA da empresa acabou', 'nao_saiu' => 'a minha resposta não chegou ao cliente'];

    /**
     * Nota interna para quem recebe a conversa: o que o cliente disse e por que o assistente saiu. Sem IA.
     *
     * @param array{motivo: string|null, dados: array<string, mixed>} $r
     */
    private function resumirParaAEquipe(Conversation $conversa, string $canal, array $r): void
    {
        $falas = array_slice(array_column(array_filter($this->contexto($conversa), fn (array $m) => $m['de'] === 'cliente'), 'texto'), -3);
        $linhas = ['Assistente virtual passou a conversa: '.(self::MOTIVOS[$r['motivo'] ?? ''] ?? 'precisa de uma pessoa').'.'];
        foreach ($falas as $f) {
            $linhas[] = '- "'.mb_substr(str_replace("\n", ' ', $f), 0, 200).'"';
        }
        if (($r['dados']['artigos'] ?? []) !== []) {
            $linhas[] = 'Artigos que consultei: '.DB::table('kb_nodes')->where('business_id', $conversa->business_id)->whereIn('id', $r['dados']['artigos'])->pluck('title')->implode(', ').'.';
        }
        Message::query()->create(['business_id' => $conversa->business_id, 'conversation_id' => $conversa->id, 'direction' => Message::DIRECTION_OUTBOUND, 'provider' => $canal, 'type' => 'text',
            'body' => implode("\n", $linhas), 'status' => 'sent', 'sender_kind' => 'system', 'is_internal_note' => true]);
    }

    /** @return array{texto: string, desfecho: string, motivo: string|null, dados: array<string, mixed>} */
    private function decidir(Conversation $conversa, Message $inbound, string $texto): array
    {
        $pessoa = fn (string $motivo, string $texto) => ['texto' => $texto, 'desfecho' => 'pessoa', 'motivo' => $motivo, 'dados' => []];
        if ($inbound->type !== 'text' || $texto === '') {
            return $pessoa('arquivo', 'Recebi o seu arquivo. Eu só leio texto, então vou chamar uma pessoa para ver.');
        }
        $hoje = DB::table('whatsapp_robo_registros')->where('business_id', $conversa->business_id)->where('conversation_id', $conversa->id)
            ->whereNotNull('resposta_id')->where('created_at', '>=', now()->startOfDay())->count();
        if ($hoje >= (int) config('robo_whatsapp.respostas_por_dia', 20)) {
            return $pessoa('limite_do_dia', 'Já conversamos bastante hoje. Vou chamar uma pessoa para continuar com você.');
        }
        try {
            return $this->atendente->responder((int) $conversa->business_id, $conversa->getAttribute('phone_e164') ?: (string) $conversa->customer_external_id, $this->contexto($conversa));
        } catch (LimiteDeIaAtingido) {
            return $pessoa('limite_de_ia', 'Vou chamar uma pessoa para te atender.');
        } catch (\Throwable $e) {
            Log::warning('[whatsapp.robo] não respondeu, segue com uma pessoa', ['business_id' => $conversa->business_id, 'conversation_id' => $conversa->id, 'erro' => app(PiiRedactor::class)->redact($e->getMessage())]);

            return $pessoa('erro', 'Vou chamar uma pessoa para te atender.');
        }
    }

    /** @return list<array{de: 'cliente'|'robo', texto: string}> só o trecho desta conversa, sem recado interno */
    private function contexto(Conversation $conversa): array
    {
        return $this->mensagens($conversa)->where('is_internal_note', false)->where('type', 'text')->where('created_at', '>=', now()->subHours(MenuDeAtendimento::HORAS_PARA_REINICIAR))
            ->orderByDesc('id')->limit(self::MENSAGENS_DE_CONTEXTO)->get(['direction', 'body'])->reverse()->values()
            ->map(fn (Message $m) => ['de' => $m->direction === Message::DIRECTION_INBOUND ? 'cliente' : 'robo', 'texto' => mb_substr((string) $m->body, 0, 1000)])->all();
    }

    private function paradaHaTempo(Conversation $conversa): bool
    {
        $ultima = $this->sessao($conversa)->value('updated_at');

        return $ultima === null || \Illuminate\Support\Carbon::parse($ultima)->lt(now()->subHours(MenuDeAtendimento::HORAS_PARA_REINICIAR));
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Message> */
    private function mensagens(Conversation $conversa): \Illuminate\Database\Eloquent\Builder
    {
        // SUPERADMIN: roda na fila, sem sessão; filtro explícito por business_id.
        return Message::query()->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $conversa->business_id)->where('conversation_id', $conversa->id);
    }

    private function sessao(Conversation $conversa): \Illuminate\Database\Query\Builder
    {
        return DB::table('whatsapp_bot_menu_sessoes')->where('business_id', $conversa->business_id)->where('conversation_id', $conversa->id);
    }
}
