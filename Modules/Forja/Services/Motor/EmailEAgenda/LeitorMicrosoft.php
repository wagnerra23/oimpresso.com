<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\EmailEAgenda;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Modules\Forja\Entities\Motor\ContaDeEmail;

/**
 * Outlook e calendário pelo Microsoft Graph, só GET.
 *
 * E-mail: consulta delta da Caixa de Entrada (entrada) e dos Itens Enviados (saida), a partir de
 * `email_dias_guardar` dias atrás na primeira vez; depois, só o link delta guardado. Só os campos
 * de, assunto, data e conversa (`$select`): o corpo nunca é pedido. Até 5 páginas por pasta por
 * rodada; o que sobrar continua pelo nextLink na rodada seguinte.
 *
 * Agenda: `calendarView/delta` na janela (hoje e amanhã), horários em UTC; janela nova recomeça.
 *
 * O token só vai para https://graph.microsoft.com: link guardado ou devolvido que aponte para outro
 * lugar é descartado e a leitura recomeça.
 */
class LeitorMicrosoft implements LeitorDoProvedor
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private const PASTAS = ['inbox' => 'entrada', 'sentitems' => 'saida'];

    public function lerEmails(ContaDeEmail $conta, string $token, array $cursores, CarbonImmutable $agora): array
    {
        $dias = max(1, (int) config('projectmgmt.motor.email_dias_guardar', 14));
        $max = max(1, min(500, (int) config('projectmgmt.motor.email_max_por_rodada', 50)));
        $desde = $agora->utc()->subDays($dias)->format('Y-m-d\TH:i:s\Z');
        $mensagens = [];
        $novos = [];

        foreach (self::PASTAS as $pasta => $direcao) {
            $inicial = self::GRAPH.'/me/mailFolders/'.$pasta.'/messages/delta?'
                .'$select=from,subject,receivedDateTime,conversationId,isDraft&$filter=receivedDateTime+ge+'.$desde;
            $link = self::doGraph($cursores['ms_'.$pasta] ?? null) ?? $inicial;
            $voltas = 0;
            while ($link !== null && $voltas < 5) {
                $r = $this->get($token, $link, 'odata.maxpagesize='.min(50, $max));
                if ($r->status() === 410 && $link !== $inicial) {
                    $link = $inicial; // estado do delta vencido: recomeça pela janela de dias
                    $voltas++;

                    continue;
                }
                $this->exigir($r);
                foreach ((array) $r->json('value', []) as $m) {
                    if (isset($m['@removed']) || ($m['isDraft'] ?? false) === true || ! isset($m['id'])) {
                        continue;
                    }
                    $email = $m['from']['emailAddress']['address'] ?? null;
                    $email = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_strtolower($email) : null;
                    $nome = $m['from']['emailAddress']['name'] ?? null;
                    $mensagens[] = [
                        'id'             => (string) $m['id'],
                        'conversa'       => (string) ($m['conversationId'] ?? $m['id']),
                        'direcao'        => $direcao,
                        'remetente'      => $direcao === 'entrada' ? $email : null,
                        'remetente_nome' => $direcao === 'entrada' && is_string($nome) ? $nome : null,
                        'assunto'        => $direcao === 'entrada' && isset($m['subject']) ? (string) $m['subject'] : null,
                        'data'           => isset($m['receivedDateTime']) ? CarbonImmutable::parse((string) $m['receivedDateTime'])->utc() : $agora->utc(),
                    ];
                }
                $voltas++;
                $proximo = self::doGraph(self::campoOdata($r, 'nextLink'));
                $delta = self::doGraph(self::campoOdata($r, 'deltaLink'));
                if ($delta !== null) {
                    $novos['ms_'.$pasta] = $delta;
                    $link = null;
                } elseif ($proximo !== null) {
                    $novos['ms_'.$pasta] = $proximo; // sobrou: continua daqui na próxima rodada
                    $link = $proximo;
                } else {
                    $link = null;
                }
            }
        }

        return ['mensagens' => $mensagens, 'cursores' => $novos];
    }

    public function lerAgenda(ContaDeEmail $conta, string $token, array $cursores, CarbonImmutable $inicio, CarbonImmutable $fim, string $chaveJanela, string $fuso): array
    {
        $guardado = ($cursores['agenda_janela'] ?? null) === $chaveJanela ? self::doGraph($cursores['ms_agenda'] ?? null) : null;
        $inicial = self::GRAPH.'/me/calendarView/delta?startDateTime='.rawurlencode($inicio->utc()->format('Y-m-d\TH:i:s\Z'))
            .'&endDateTime='.rawurlencode($fim->utc()->format('Y-m-d\TH:i:s\Z'));
        $reiniciou = $guardado === null;
        $link = $guardado ?? $inicial;
        $eventos = [];
        $removidos = [];
        $novo = $guardado;
        $voltas = 0;
        while ($link !== null && $voltas < 5) {
            $r = $this->get($token, $link, 'outlook.timezone="UTC", odata.maxpagesize=50');
            if ($r->status() === 410 && ! $reiniciou) {
                $link = $inicial;
                $reiniciou = true;
                $voltas++;

                continue;
            }
            $this->exigir($r);
            foreach ((array) $r->json('value', []) as $e) {
                $id = (string) ($e['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                if (isset($e['@removed']) || ($e['isCancelled'] ?? false) === true || ($e['responseStatus']['response'] ?? '') === 'declined') {
                    $removidos[] = $id;

                    continue;
                }
                if (! isset($e['start']['dateTime'])) {
                    continue;
                }
                $diaInteiro = ($e['isAllDay'] ?? false) === true;
                $comeca = CarbonImmutable::parse((string) $e['start']['dateTime'], 'UTC');
                $termina = isset($e['end']['dateTime']) ? CarbonImmutable::parse((string) $e['end']['dateTime'], 'UTC') : null;
                if ($diaInteiro) {
                    // dia inteiro vem como meia-noite UTC: é a data, no fuso da empresa
                    $comeca = CarbonImmutable::parse($comeca->toDateString(), $fuso)->startOfDay();
                    $termina = $termina !== null ? CarbonImmutable::parse($termina->toDateString(), $fuso)->startOfDay() : null;
                }
                $eventos[] = ['id' => $id, 'titulo' => isset($e['subject']) ? (string) $e['subject'] : null, 'inicio' => $comeca, 'fim' => $termina, 'dia_inteiro' => $diaInteiro];
            }
            $voltas++;
            $proximo = self::doGraph(self::campoOdata($r, 'nextLink'));
            $delta = self::doGraph(self::campoOdata($r, 'deltaLink'));
            if ($delta !== null) {
                $novo = $delta;
                $link = null;
            } else {
                $novo = $proximo ?? $novo;
                $link = $proximo;
            }
        }

        return [
            'eventos'   => $eventos,
            'removidos' => $removidos,
            'reiniciou' => $reiniciou,
            'cursores'  => ['agenda_janela' => $chaveJanela, 'ms_agenda' => $novo],
        ];
    }

    /** Só link do próprio Graph recebe o token. */
    public static function doGraph(mixed $link): ?string
    {
        return is_string($link) && str_starts_with($link, self::GRAPH.'/') ? $link : null;
    }

    /**
     * `@odata.nextLink` / `@odata.deltaLink` têm ponto no nome: `$r->json('@odata.x')` usa a notação
     * de ponto do data_get e procura `['@odata']['x']`, que não existe. Lê a chave inteira.
     */
    private static function campoOdata(Response $r, string $campo): mixed
    {
        $json = $r->json();

        return is_array($json) ? ($json['@odata.'.$campo] ?? null) : null;
    }

    private function get(string $token, string $url, string $prefer): Response
    {
        return Provedores::http()->withToken($token)->withHeaders(['Prefer' => $prefer])->get($url);
    }

    private function exigir(Response $r): void
    {
        if ($r->status() === 401) {
            throw new TokenRecusado('a Microsoft recusou o token');
        }
        if (! $r->successful()) {
            throw new \RuntimeException('Microsoft Graph respondeu '.$r->status());
        }
    }
}
