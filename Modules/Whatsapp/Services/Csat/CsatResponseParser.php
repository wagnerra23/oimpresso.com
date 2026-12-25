<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Csat;

use Illuminate\Support\Facades\Log;
use App\Scopes\ScopeByBusiness;
use Modules\Whatsapp\Entities\CsatResponse;

/**
 * Observabilidade D9.a (ADR 0155): parse regex sub-µs; Tracer pai
 * via `OtelHelper::span(` herda o webhook span (CSAT inline com inbound).
 *
 * CsatResponseParser — extrai score 1-5 + comment de texto inbound (PR-6 CYCLE-07).
 *
 * Chamado pelo webhook (ChannelBaileysWebhookController::handleMessage) APÓS
 * `firstOrCreate` da Message inbound, SE há `CsatResponse` pending pra a
 * conversation (score=null, asked_at < 24h atrás).
 *
 * Regex tolerante:
 *   - "5"             → 5
 *   - " 5 "           → 5
 *   - "5/5"           → 5
 *   - "nota 5"        → 5
 *   - "Avalio 4!"     → 4
 *   - "⭐⭐⭐⭐⭐"        → 5 (conta U+2B50)
 *   - "★★★★"          → 4 (conta U+2605)
 *   - "5 obrigado!"   → score=5, comment="obrigado!"
 *   - "obrigado"      → null (sem score numérico/estrela)
 *   - "10"            → null (fora 1-5)
 *   - "0"             → null (fora 1-5)
 *
 * Multi-tenant Tier 0 IRREVOGÁVEL — `recordResponse` exige `businessId` explícito
 * (webhook context sem session); usa `withoutGlobalScopes()` com filter manual.
 *
 * @see CsatDispatcher
 * @see memory/requisitos/Whatsapp/COMPARATIVO-MERCADO-2026-05-12.md gap #5 P1
 */
class CsatResponseParser
{
    /**
     * Tenta extrair score 1-5 do corpo de uma mensagem inbound.
     *
     * @return ?int 1..5 se parseou; null se não há nota válida
     */
    public function tryParse(string $body): ?int
    {
        $body = trim($body);
        if ($body === '') {
            return null;
        }

        // 1. Estrelas (⭐ U+2B50, ★ U+2605, ✩ U+2729, ☆ U+2606): a quantidade é a nota.
        $estrelas = preg_match_all('/[\x{2B50}\x{2605}\x{2729}\x{2606}]/u', $body);
        if ($estrelas >= 1 && $estrelas <= 5) {
            return $estrelas;
        }

        // 2. A nota abre a mensagem ("5", "nota 4!", "avalio 3 ok", "5/5"). O que vem depois tem de ser opinião:
        //    "1 atendente por favor" e "2 bom dia, a nota não sai" são pedidos (UC-CXU-40). Quem escreveu
        //    "avalio", "dou" ou "/5" avaliou, mesmo pedindo algo junto.
        if (preg_match(self::NOTA, $body, $m) !== 1) {
            return null;
        }

        return preg_match('/avalio|dou/iu', $m[1]) === 1 || trim($m[3]) !== '' || self::soOpiniao($m[4]) ? (int) $m[2] : null;
    }

    private const NOTA = '/^((?:(?:a\s+|minha\s+)*nota(?:\s+(?:é|e|eh))?|avalio(?:\s+(?:com|em))?|dou)?\s*:?)\s*([1-5])(?![0-9])(\s*\/\s*5|\s+estrelas?\b)?(?!\s*[\/,.:]?\d)(.*)$/isu';

    /** Elogio ou queixa sobre o atendimento que acabou. */
    private const OPINIAO = '/^(?:obrigad[oa]s?|obg|vlw|valeu|agrade\w+|ok|bom|boa|bons|boas|[óo]tim\w+|excelentes?|perfeit\w*|show|top|gost\w+|ador\w+|amei|parab[ée]ns|super|r[áa]pid\w*|[áa]ge?is?|[áa]gil|demor\w+|lent\w+|p[ée]ssim\w+|ruim|ruins|horr[íi]ve\w+|regular\w*|razo[áa]ve\w+|mediano|(?:in)?satisfeit\w+|educad\w+|atencios\w+|simp[áa]tic\w+|prestativ\w+|eficient\w+|resolvid\w+|resolveu|resolveram)$/iu';

    /** Palavra que só acompanha: sozinha não faz opinião ("1 suporte" é escolha de menu). */
    private const LIGACAO = '/^(?:muit[oa]s?|mais|menos|bem|nota|dez|mil|demais|achei|recomendo|atendimento|atendid[oa]s?|atendeu|atenderam|suporte|equipe|voc[êe]s?|estrelas?|foi|foram|fui|s[ãa]o|est[ãa]o|estou|t[ôo]|fiquei|é|eh|a|o|as|os|um|uma|de|do|da|dos|das|em|no|na|com|por|pel[oa]s?|para|pra|e|que|tudo|todos|t[ãa]o|sempre|meu|minha|seu|sua|pessoal|gente|deus|abra[çc]os?|abs|beijos?|bjs?|ajuda|aten[çc][ãa]o|paci[êe]ncia|trabalho|servi[çc]o|responder|resposta|assim)$/iu';

    private static function soOpiniao(string $texto): bool
    {
        // "4, não foi resolvido" é o problema que continua, não opinião.
        if (str_contains($texto, '?') || preg_match('/\bn[ãa]o\s+(?:\w+\s+)?(?:resolv|funciono)/iu', $texto) === 1) {
            return false;
        }
        $texto = (string) preg_replace(['/\b(?:bom\s+dia|boa\s+(?:tarde|noite))\b/iu', '/\bn[ãa]o\s+(?=gost|foi|achei|recomend)/iu'], ' ', $texto);
        preg_match_all('/[\p{L}\p{N}]+/u', $texto, $palavras);
        $opinioes = preg_grep(self::OPINIAO, $palavras[0]);

        return $palavras[0] === [] || ($opinioes !== [] && preg_grep(self::LIGACAO, array_diff_key($palavras[0], $opinioes), PREG_GREP_INVERT) === []);
    }

    /** A mensagem é uma nota e nada além de opinião? Então a conversa continua resolvida. */
    private function encerraAqui(string $texto): bool
    {
        $texto = trim($texto);
        if ($this->tryParse($texto) === null) {
            return false;
        }
        $resto = preg_match(self::NOTA, $texto, $m) === 1 ? $m[4] : (string) preg_replace('/[\x{2B50}\x{2605}\x{2729}\x{2606}]/u', '', $texto);

        return self::soOpiniao($resto);
    }

    private function pendente(int $businessId, int $conversationId): ?CsatResponse
    {
        // SUPERADMIN: webhook sem sessão; filtro explícito por business_id (ADR 0093).
        return CsatResponse::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)->where('conversation_id', $conversationId)->whereNull('score')
            ->where('asked_at', '>=', now()->subHours(CsatResponse::DISPATCH_DEDUP_HOURS))->orderByDesc('asked_at')->first();
    }

    /** Há pesquisa esperando e o cliente só deu a nota: não é pedido novo, a conversa não reabre. */
    public function soRespondeAPesquisa(int $businessId, int $conversationId, ?string $texto, ?int $mensagemId = null): bool
    {
        if (! config('whatsapp.csat.enabled', true) || ! $this->encerraAqui((string) $texto)) {
            return false;
        }

        // SUPERADMIN: webhook sem sessão; a nota desta mensagem já pode ter sido gravada pelo observer.
        return $this->pendente($businessId, $conversationId) !== null || ($mensagemId !== null && CsatResponse::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)->where('response_message_id', $mensagemId)->exists());
    }

    /**
     * Extrai comment (cauda) — texto após o primeiro número 1-5, se houver.
     *
     * Ex: "5 obrigado pelo atendimento!" → "obrigado pelo atendimento!"
     *     "Nota 4, gostei muito"          → "gostei muito"
     *     "5"                              → null (sem cauda)
     *     "⭐⭐⭐⭐⭐ valeu"                  → "valeu"
     *
     * @return ?string Comment ou null
     */
    public function tryParseComment(string $body): ?string
    {
        $body = trim($body);

        // Caso estrelas: remove todas estrelas + espaços ao redor + retorna cauda
        if (preg_match('/[\x{2B50}\x{2605}\x{2729}\x{2606}]+/u', $body)) {
            $rest = preg_replace('/[\x{2B50}\x{2605}\x{2729}\x{2606}\s\/\\\\\-]+/u', ' ', $body);
            $rest = trim((string) $rest);
            return $rest !== '' ? $rest : null;
        }

        // Caso numérico — remove tudo até o primeiro 1-5 isolado + pontuação
        // imediata ("5,", "5.", "5!", "5/5"), retorna o resto.
        if (preg_match('/(?<![0-9])[1-5](?![0-9])\s*[\/\\\\.,!\-]?\s*[\/\\\\.,!]?\s*([1-5]?)?\s*(.+)?$/u', $body, $m)) {
            $tail = trim((string) ($m[2] ?? ''));
            // Limpa pontuações iniciais residuais
            $tail = ltrim($tail, " \t\n\r\0\x0B.,!?-/\\");
            return $tail !== '' ? $tail : null;
        }

        return null;
    }

    /** Grava a nota, se há pesquisa esperando. @return bool a mensagem acaba aí? Nota com pedido junto grava e devolve false. */
    public function registrarSeForNota(int $businessId, int $conversationId, string $texto, int $messageId): bool
    {
        $nota = config('whatsapp.csat.enabled', true) ? $this->tryParse($texto) : null;

        return $nota !== null && $this->recordResponse($businessId, $conversationId, $nota, $this->tryParseComment($texto), $messageId) !== null
            && $this->encerraAqui($texto);
    }

    /**
     * Atualiza row CsatResponse pending mais recente da conversation com
     * score + comment + response_message_id + responded_at.
     *
     * Se não há row pending dentro de 24h da `asked_at` → no-op + log info.
     *
     * Multi-tenant Tier 0 — filter explícito por business_id (caller webhook
     * passa o businessId do channel; não usa session).
     *
     * @return ?CsatResponse Row atualizada, ou null se não havia pending
     */
    public function recordResponse(
        int $businessId,
        int $conversationId,
        int $score,
        ?string $comment,
        int $messageId
    ): ?CsatResponse {
        if ($score < CsatResponse::SCORE_MIN || $score > CsatResponse::SCORE_MAX) {
            Log::warning('[csat.record.invalid_score]', [
                'business_id' => $businessId,
                'conversation_id' => $conversationId,
                'score' => $score,
            ]);
            return null;
        }

        $row = $this->pendente($businessId, $conversationId);

        if (! $row) {
            return null;
        }

        $row->forceFill([
            'score' => $score,
            'comment' => $comment ?: null,
            'response_message_id' => $messageId,
            'responded_at' => now(),
        ])->save();

        Log::info('[csat.record.recorded]', [
            'business_id' => $businessId,
            'conversation_id' => $conversationId,
            'csat_id' => $row->id,
            'score' => $score,
            'has_comment' => $comment !== null && $comment !== '',
        ]);
        app(\Modules\Whatsapp\Services\Atendimento\NotaBaixa::class)->avisar($row);

        return $row;
    }
}
