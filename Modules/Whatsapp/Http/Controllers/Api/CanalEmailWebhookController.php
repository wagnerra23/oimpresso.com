<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Canais\MensagemRecebida;
use Modules\Whatsapp\Services\Canais\RecebimentoNoCanal;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * O e-mail do cliente vira conversa (US-WA-335). O serviço de e-mail da empresa encaminha para o endereço do
 * canal, no formato "forward" do Mailgun: https://documentation.mailgun.com/docs/mailgun/user-manual/receive-forward-store/receive-http
 *
 * A empresa é a do canal do endereço, nunca a do pedido. Sem a chave do canal (`config_json.email_chave`) ou
 * sem assinatura certa, nada é gravado. Resposta automática não entra: dois robôs não conversam por e-mail.
 */
class CanalEmailWebhookController extends Controller
{
    /** O serviço tenta de novo por até 8 horas; depois disso, uma cópia do pedido não vale mais. */
    private const VALE_POR_SEGUNDOS = 12 * 3600;

    private const MAX_ANEXOS = 10;

    public function receber(Request $r, string $channelUuid, RecebimentoNoCanal $recebimento, RecursosDoAtendimento $recursos): JsonResponse
    {
        $canal = $this->canal($channelUuid);
        if (! $this->assinado($r, (string) ($canal->config_json['email_chave'] ?? ''))) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }
        if (! $recursos->ligado((int) $canal->business_id, 'canal_email')) {
            return response()->json(['error' => 'desligado'], 503); // o serviço guarda e tenta de novo por algumas horas
        }
        if ($canal->channel_health !== 'healthy') {
            // Só o primeiro e-mail assinado prova que o encaminhamento funciona.
            DB::table('channels')->where('id', $canal->id)->update(['channel_health' => 'healthy', 'last_health_check_at' => now(), 'updated_at' => now()]);
        }

        [$nome, $de] = $this->remetente($this->texto($r, 'from') ?: $this->texto($r, 'sender'));
        $cabecalhos = $this->cabecalhos($r);
        if ($de === null || $de === mb_strtolower((string) $canal->display_identifier) || $this->automatico($cabecalhos, $de)) {
            return response()->json(['ok' => true, 'resultado' => 'ignorada']);
        }

        // Sem o que veio citado embaixo, quando o serviço consegue separar.
        $texto = trim($this->texto($r, 'stripped-text')) ?: trim($this->texto($r, 'body-plain'));
        $assunto = trim((string) preg_replace('/\s+/', ' ', $this->texto($r, 'subject')));
        $id = $cabecalhos['message-id'] ?? sha1($de.$assunto.$texto.$this->texto($r, 'timestamp'));
        // O código do pedido vale para um e-mail só: quem copiar a assinatura não manda outro texto com ela.
        $usado = 'atendimento.email.'.$canal->id.'.'.sha1($this->texto($r, 'timestamp').$this->texto($r, 'token'));
        $este = sha1($de.$assunto.$texto.$id);
        if (! Cache::add($usado, $este, 2 * self::VALE_POR_SEGUNDOS) && Cache::get($usado) !== $este) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }
        $anexos = $this->anexos($r);
        $resultado = $recebimento->receber($canal, new MensagemRecebida(
            remetenteExterno: $de, idNoProvedor: $id, texto: mb_substr($texto !== '' ? $texto : ($assunto !== '' ? $assunto : '(e-mail sem texto)'), 0, 15000),
            tipo: 'email', nomeDoContato: $nome, assunto: mb_substr($assunto, 0, 255) ?: null, payloadBruto: ['message_id' => mb_substr($id, 0, 500)],
        ));
        // Repetido também passa pelos anexos: se a primeira tentativa parou no meio, a segunda completa.
        if (in_array($resultado, ['gravada', 'repetida'], true)) {
            foreach ($anexos as $i => $arquivo) {
                $this->guardar($canal, $recebimento, $de, $id.'#'.$i, $arquivo);
            }
        }

        return response()->json(['ok' => true, 'resultado' => $resultado]);
    }

    private function canal(string $uuid): Channel
    {
        // SUPERADMIN: webhook sem sessão; o endereço do canal diz de que empresa é (ADR 0093).
        return Channel::query()->withoutGlobalScopes()->where('channel_uuid', $uuid)
            ->where('type', Channel::TYPE_EMAIL_IMAP)->where('status', 'active')->firstOrFail();
    }

    private function assinado(Request $r, string $chave): bool
    {
        $quando = $this->texto($r, 'timestamp');

        return $chave !== '' && ctype_digit($quando) && abs(now()->getTimestamp() - (int) $quando) <= self::VALE_POR_SEGUNDOS
            && hash_equals(hash_hmac('sha256', $quando.$this->texto($r, 'token'), $chave), $this->texto($r, 'signature'));
    }

    private function texto(Request $r, string $campo): string
    {
        $v = $r->input($campo);

        return is_scalar($v) ? mb_scrub((string) $v) : '';
    }

    /** @return array{0: string|null, 1: string|null} nome e endereço */
    private function remetente(string $de): array
    {
        $endereco = preg_match('/<([^<>\s]+)>\s*$/', $de, $m) === 1 ? $m[1] : trim($de);
        if (filter_var($endereco, FILTER_VALIDATE_EMAIL) === false || mb_strlen($endereco) > 100) {
            return [null, null];
        }
        $nome = trim((string) preg_replace('/<[^<>]*>\s*$/', '', $de), " \t\"'");

        return [$nome === '' || $nome === $endereco ? null : mb_substr($nome, 0, 120), mb_strtolower($endereco)];
    }

    /** @return array<string, string> */
    private function cabecalhos(Request $r): array
    {
        $saida = [];
        foreach ((array) json_decode($this->texto($r, 'message-headers'), true) as $par) {
            if (is_array($par) && is_scalar($par[0] ?? null) && is_scalar($par[1] ?? null)) {
                $saida[mb_strtolower((string) $par[0])] = trim((string) $par[1]);
            }
        }

        return $saida;
    }

    /** Ausência de férias, aviso de entrega e lista de divulgação não abrem atendimento. @param array<string, string> $c */
    private function automatico(array $c, string $de): bool
    {
        $auto = mb_strtolower($c['auto-submitted'] ?? 'no');

        return ! str_starts_with($auto, 'no') || isset($c['x-autoreply']) || isset($c['x-autorespond']) || isset($c['list-unsubscribe'])
            || in_array(mb_strtolower($c['precedence'] ?? ''), ['bulk', 'junk', 'list', 'auto_reply'], true)
            || preg_match('/^(mailer-daemon|postmaster|no-?reply|nao-?responda)@/', $de) === 1;
    }

    /** @return list<UploadedFile> */
    private function anexos(Request $r): array
    {
        $arquivos = [];
        for ($i = 1; $i <= self::MAX_ANEXOS; $i++) {
            $a = $r->file('attachment-'.$i);
            if ($a instanceof UploadedFile && $a->isValid()) {
                $arquivos[] = $a;
            }
        }

        return $arquivos;
    }

    private function guardar(Channel $canal, RecebimentoNoCanal $recebimento, string $de, string $id, UploadedFile $a): void
    {
        $nome = mb_substr(basename(str_replace('\\', '/', mb_scrub($a->getClientOriginalName()))), 0, 180) ?: 'anexo';
        $mime = (string) $a->getMimeType(); // pelo conteúdo, não pelo que o remetente disse
        if (! in_array($mime, Message::MEDIA_MIME_WHITELIST, true) || $a->getSize() > Message::MEDIA_MAX_SIZE_BYTES) {
            $recebimento->receber($canal, new MensagemRecebida(remetenteExterno: $de, idNoProvedor: $id, texto: "Anexo não guardado, tipo ou tamanho não aceito: {$nome}", tipo: 'email', eAnexo: true));

            return;
        }
        $caminho = sprintf('whatsapp/%d/%s/%s.%s', $canal->business_id, now()->format('Y-m'), Str::uuid(), $a->guessExtension() ?: 'bin');
        $tipo = match (true) {
            str_starts_with($mime, 'image/') => 'image', str_starts_with($mime, 'audio/') => 'audio', str_starts_with($mime, 'video/') => 'video', default => 'document',
        };
        if ($recebimento->receber($canal, new MensagemRecebida(remetenteExterno: $de, idNoProvedor: $id, texto: null, tipo: $tipo, urlDaMidia: $caminho, mimeDaMidia: $mime, eAnexo: true)) !== 'gravada') {
            return;
        }
        Storage::disk(config('whatsapp.media.disk', 'public'))->put($caminho, (string) file_get_contents($a->getRealPath()));
        DB::table('messages')->where('business_id', $canal->business_id)->where('provider_message_id', RecebimentoNoCanal::idNoBanco($canal, $id))
            ->update(['media_size_bytes' => $a->getSize(), 'media_filename' => $nome, 'media_download_status' => Message::DOWNLOAD_STATUS_SUCCESS]);
    }
}
