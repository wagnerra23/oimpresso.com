<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Contracts\Artigos\ArtigosDaBase;
use App\Contracts\Ia\LimiteDeIa;
use App\Support\Privacy\PiiRedactor;
use App\User;
use Modules\Whatsapp\Ai\Agents\InboxAssistAgent;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Privacidade\DadosSensiveis;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * A IA do atendimento, sempre com três cuidados: passa pelo limite de uso da empresa, não leva
 * documento, telefone, e-mail, cartão nem senha do cliente, e a pessoa decide o que fazer com o texto.
 */
final class IaDoAtendimento
{
    private const MENSAGENS = 60;

    public function __construct(private readonly LimiteDeIa $limite, private readonly ArtigosDaBase $artigos, private readonly RecursosDoAtendimento $recursos) {}

    public function resumir(Conversation $c, ?int $userId): string
    {
        return $this->perguntarA($c, 'atendimento.resumo', fn (InboxAssistAgent $a) => $a->promptSummarize($this->conversa($c)), $userId);
    }

    public function responderPergunta(Conversation $c, string $pergunta, ?int $userId): string
    {
        return $this->perguntarA($c, 'atendimento.pergunta', fn (InboxAssistAgent $a) => $a->promptAsk($this->conversa($c), self::limpar($pergunta)), $userId);
    }

    /** @return array{texto: string, fontes: list<array{id: int, titulo: string}>} */
    public function sugerir(Conversation $c, ?User $quem): array
    {
        $artigos = $this->recursos->ligado((int) $c->business_id, 'ia') ? $this->artigos->procurar((int) $c->business_id, $this->ultimoPedido($c), $quem, 3) : [];
        $texto = $this->perguntarA($c, 'atendimento.sugestao', fn (InboxAssistAgent $a) => $artigos === []
            ? $a->promptSuggestReply($this->conversa($c))
            : $a->promptSuggestReplyComArtigos($this->conversa($c), $artigos), $quem?->id !== null ? (int) $quem->id : null);

        return ['texto' => $texto, 'fontes' => array_map(fn (array $a) => ['id' => $a['id'], 'titulo' => $a['titulo']], $artigos)];
    }

    /** @return array{assunto: ?string, urgente: bool} só assunto que a empresa cadastrou */
    public function classificar(Conversation $c, ?int $userId): array
    {
        $assuntos = array_values(array_filter((array) $this->recursos->ajuste((int) $c->business_id, 'assuntos'), 'is_string'));
        $r = $this->perguntarA($c, 'atendimento.classificar', fn (InboxAssistAgent $a) => $a->promptClassificar($this->conversa($c), $assuntos), $userId);
        $j = json_decode((string) preg_replace('/^[^{]*|[^}]*$/', '', $r), true);
        $assunto = is_array($j) ? ($j['assunto'] ?? null) : null;

        return ['assunto' => in_array($assunto, $assuntos, true) ? $assunto : null, 'urgente' => is_array($j) && ($j['urgente'] ?? false) === true];
    }

    /** @return array{titulo: string, texto: string} */
    public function rascunhoDeArtigo(Conversation $c, ?int $userId): array
    {
        $linhas = preg_split('/\R/', trim($this->perguntarA($c, 'atendimento.artigo', fn (InboxAssistAgent $a) => $a->promptArtigo($this->conversa($c)), $userId)), 2) ?: [];

        return ['titulo' => mb_substr(trim((string) preg_replace('/^(t[íi]tulo\s*:|#+)\s*/iu', '', $linhas[0] ?? '')), 0, 200) ?: 'Artigo sem título', 'texto' => trim($linhas[1] ?? '')];
    }

    /** O que vai para fora: a conversa sem os dados pessoais e sem o nome do cliente. */
    public function conversa(Conversation $c): string
    {
        // SUPERADMIN: pode rodar na fila, sem sessão; empresa explícita.
        $linhas = Message::query()->withoutGlobalScopes()->where('business_id', (int) $c->business_id)->where('conversation_id', $c->id)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::MENSAGENS)->get(['id', 'body', 'direction', 'is_internal_note', 'media_url', 'media_transcription'])->reverse()
            ->map(fn (Message $m) => ($m->is_internal_note ? '[NOTA INTERNA]' : ($m->direction === 'inbound' ? 'Cliente' : 'Atendente')).': '.($m->body ?: ($m->media_transcription ?: ($m->media_url ? '[mídia]' : ''))))->implode("\n");
        $nome = trim((string) $c->contact_name);
        if (mb_strlen($nome) >= 3) {
            $linhas = str_ireplace($nome, 'Cliente', $linhas);
        }

        return self::limpar($linhas);
    }

    /** Se o redator falhar, a chamada falha junto: melhor sem IA do que com o CPF lá fora. */
    private static function limpar(string $texto): string
    {
        return app(PiiRedactor::class)->redact((string) DadosSensiveis::esconder($texto));
    }

    private function ultimoPedido(Conversation $c): string
    {
        // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
        return Message::query()->withoutGlobalScopes()->where('business_id', (int) $c->business_id)->where('conversation_id', $c->id)->where('direction', 'inbound')
            ->whereNotNull('body')->orderByDesc('id')->limit(4)->pluck('body')->implode(' ');
    }

    private function perguntarA(Conversation $c, string $funcao, callable $prompt, ?int $userId): string
    {
        $agente = app(InboxAssistAgent::class);

        return trim((string) $this->limite->usar((int) $c->business_id, $funcao, fn () => (string) $agente->prompt($prompt($agente)), $userId));
    }
}
