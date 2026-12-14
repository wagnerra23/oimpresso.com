<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\EmailEAgenda;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Modules\Forja\Entities\Motor\ContaDeEmail;

/**
 * Gmail e Google Agenda, só GET.
 *
 * E-mail: com `gmail_history` guardado, `users.history.list` (messageAdded) traz só o que entrou
 * desde a última rodada; sem ele (primeira vez, ou o Google respondeu 404 porque o historyId ficou
 * velho), lista os últimos `email_dias_guardar` dias de entrada e enviados, até
 * `email_max_por_rodada` mensagens. De cada mensagem só o `format=metadata` com os cabeçalhos From e
 * Subject: o corpo nunca é pedido. Rascunho, spam e lixeira ficam de fora.
 *
 * Agenda: `events.list` da agenda principal na janela (hoje e amanhã), eventos únicos; na mesma
 * janela, só o que mudou desde a última leitura (`updatedMin`, com os cancelados para apagar).
 */
class LeitorGoogle implements LeitorDoProvedor
{
    private const GMAIL = 'https://gmail.googleapis.com/gmail/v1/users/me';
    private const AGENDA = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    public function lerEmails(ContaDeEmail $conta, string $token, array $cursores, CarbonImmutable $agora): array
    {
        $max = max(1, min(500, (int) config('projectmgmt.motor.email_max_por_rodada', 50)));
        $dias = max(1, (int) config('projectmgmt.motor.email_dias_guardar', 14));
        $historico = isset($cursores['gmail_history']) ? (string) $cursores['gmail_history'] : '';
        $ids = [];   // id => true (já se sabe que é entrada ou enviada) | null (perguntar)
        $novo = $historico;

        if ($historico !== '') {
            $pagina = null;
            $voltas = 0;
            do {
                $r = $this->get($token, self::GMAIL.'/history', array_filter([
                    'startHistoryId' => $historico,
                    'historyTypes'   => 'messageAdded',
                    'maxResults'     => 500,
                    'pageToken'      => $pagina,
                ]));
                if ($r->status() === 404) {
                    $historico = ''; // historyId velho demais: recomeça pela lista dos últimos dias
                    $ids = [];
                    break;
                }
                $this->exigir($r);
                foreach ((array) $r->json('history', []) as $h) {
                    foreach ((array) ($h['messagesAdded'] ?? []) as $m) {
                        $id = (string) ($m['message']['id'] ?? '');
                        $rotulos = (array) ($m['message']['labelIds'] ?? []);
                        if ($id !== '' && self::direcao($rotulos) !== null) {
                            $ids[$id] = true;
                        }
                    }
                }
                $novo = (string) ($r->json('historyId') ?? $novo);
                $pagina = $r->json('nextPageToken');
                $voltas++;
            } while (is_string($pagina) && $pagina !== '' && $voltas < 5);
        }

        if ($historico === '') {
            // o historyId vem ANTES da lista: o que chegar no meio entra na próxima rodada
            $perfil = $this->get($token, self::GMAIL.'/profile');
            $this->exigir($perfil);
            $novo = (string) $perfil->json('historyId');
            $lista = $this->get($token, self::GMAIL.'/messages', [
                'q'          => 'newer_than:'.$dias.'d (in:inbox OR in:sent)',
                'maxResults' => $max,
            ]);
            $this->exigir($lista);
            foreach ((array) $lista->json('messages', []) as $m) {
                if (isset($m['id'])) {
                    $ids[(string) $m['id']] = true;
                }
            }
        }

        $mensagens = [];
        foreach (array_slice(array_keys($ids), 0, $max) as $id) {
            $r = $this->get($token, self::GMAIL.'/messages/'.rawurlencode((string) $id), [
                'format'          => 'metadata',
                'metadataHeaders' => ['From', 'Subject'],
            ]);
            if ($r->status() === 404) {
                continue; // apagada entre a lista e a leitura
            }
            $this->exigir($r);
            $direcao = self::direcao((array) $r->json('labelIds', []));
            if ($direcao === null) {
                continue;
            }
            $cab = [];
            foreach ((array) $r->json('payload.headers', []) as $h) {
                $cab[mb_strtolower((string) ($h['name'] ?? ''))] = (string) ($h['value'] ?? '');
            }
            [$email, $nome] = self::endereco($cab['from'] ?? '');
            $ms = (int) $r->json('internalDate', 0);
            $mensagens[] = [
                'id'             => (string) $id,
                'conversa'       => (string) ($r->json('threadId') ?: $id),
                'direcao'        => $direcao,
                'remetente'      => $email,
                'remetente_nome' => $nome,
                'assunto'        => $cab['subject'] ?? null,
                'data'           => $ms > 0 ? CarbonImmutable::createFromTimestampMs($ms, 'UTC') : $agora,
            ];
        }

        return ['mensagens' => $mensagens, 'cursores' => ['gmail_history' => $novo]];
    }

    public function lerAgenda(ContaDeEmail $conta, string $token, array $cursores, CarbonImmutable $inicio, CarbonImmutable $fim, string $chaveJanela, string $fuso): array
    {
        $incremental = ($cursores['agenda_janela'] ?? null) === $chaveJanela && isset($cursores['agenda_lida_em']);
        $lidaAgora = CarbonImmutable::now('UTC');
        $consulta = [
            'timeMin'      => $inicio->utc()->toRfc3339String(),
            'timeMax'      => $fim->utc()->toRfc3339String(),
            'singleEvents' => 'true',
            'maxResults'   => 250,
            'showDeleted'  => $incremental ? 'true' : 'false',
        ];
        if ($incremental) {
            // dois minutos de folga: o relógio do Google e o nosso não batem no segundo
            $consulta['updatedMin'] = CarbonImmutable::parse((string) $cursores['agenda_lida_em'])->utc()->subMinutes(2)->toRfc3339String();
        }

        $eventos = [];
        $removidos = [];
        $pagina = null;
        $voltas = 0;
        do {
            $r = $this->get($token, self::AGENDA, array_filter($consulta + ['pageToken' => $pagina], static fn ($v) => $v !== null));
            $this->exigir($r);
            foreach ((array) $r->json('items', []) as $e) {
                $id = (string) ($e['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                if (($e['status'] ?? '') === 'cancelled' || self::recusou($e)) {
                    $removidos[] = $id;

                    continue;
                }
                $diaInteiro = isset($e['start']['date']) && ! isset($e['start']['dateTime']);
                $comeca = $diaInteiro
                    ? CarbonImmutable::parse((string) $e['start']['date'], $fuso)->startOfDay()
                    : CarbonImmutable::parse((string) ($e['start']['dateTime'] ?? ''));
                $termina = $diaInteiro
                    ? (isset($e['end']['date']) ? CarbonImmutable::parse((string) $e['end']['date'], $fuso)->startOfDay() : null)
                    : (isset($e['end']['dateTime']) ? CarbonImmutable::parse((string) $e['end']['dateTime']) : null);
                $eventos[] = ['id' => $id, 'titulo' => isset($e['summary']) ? (string) $e['summary'] : null, 'inicio' => $comeca, 'fim' => $termina, 'dia_inteiro' => $diaInteiro];
            }
            $pagina = $r->json('nextPageToken');
            $voltas++;
        } while (is_string($pagina) && $pagina !== '' && $voltas < 4);

        return [
            'eventos'   => $eventos,
            'removidos' => $removidos,
            'reiniciou' => ! $incremental,
            'cursores'  => ['agenda_janela' => $chaveJanela, 'agenda_lida_em' => $lidaAgora->toIso8601String()],
        ];
    }

    /** entrada (caixa de entrada) | saida (enviados) | null (rascunho, spam, lixeira, arquivado sem pasta) */
    public static function direcao(array $rotulos): ?string
    {
        if (array_intersect(['DRAFT', 'SPAM', 'TRASH', 'CHAT'], $rotulos) !== []) {
            return null;
        }
        if (in_array('SENT', $rotulos, true)) {
            return 'saida';
        }

        return in_array('INBOX', $rotulos, true) ? 'entrada' : null;
    }

    /**
     * "Fulano de Tal <fulano@x.com>" → ['fulano@x.com', 'Fulano de Tal'].
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function endereco(string $de): array
    {
        $email = null;
        if (preg_match('/<([^<>\s]+@[^<>\s]+)>/', $de, $m) === 1) {
            $email = $m[1];
        } elseif (preg_match('/([^\s<>"]+@[^\s<>"]+)/', $de, $m) === 1) {
            $email = $m[1];
        }
        $email = $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_strtolower($email) : null;
        $nome = trim((string) preg_replace('/<[^>]*>/', '', $de), " \t\"'");
        $nome = $nome !== '' && $nome !== $email ? $nome : null;

        return [$email, $nome];
    }

    /** @param array<string, mixed> $e */
    private static function recusou(array $e): bool
    {
        foreach ((array) ($e['attendees'] ?? []) as $a) {
            if (($a['self'] ?? false) === true && ($a['responseStatus'] ?? '') === 'declined') {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $consulta */
    private function get(string $token, string $url, array $consulta = []): Response
    {
        // `metadataHeaders` repete: monta a query na mão (From e Subject, nada do corpo)
        $partes = [];
        foreach ($consulta as $k => $v) {
            foreach ((array) $v as $item) {
                $partes[] = rawurlencode((string) $k).'='.rawurlencode((string) $item);
            }
        }

        return Provedores::http()->withToken($token)->get($partes === [] ? $url : $url.'?'.implode('&', $partes));
    }

    private function exigir(Response $r): void
    {
        if ($r->status() === 401) {
            throw new TokenRecusado('o Google recusou o token');
        }
        if (! $r->successful()) {
            throw new \RuntimeException('Google respondeu '.$r->status());
        }
    }
}
