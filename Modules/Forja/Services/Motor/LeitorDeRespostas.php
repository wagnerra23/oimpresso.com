<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Leitor ISOLADO das respostas dos clientes (ADR 0496 item 3 + ADR 0497 item 5).
 *
 * Para UMA empresa: olha as mensagens que chegaram (`messages` inbound, pela conversa da própria
 * empresa) dos clientes que receberam mensagem do motor nos últimos 14 dias, depois do envio, e
 * classifica cada uma POR REGRA (palavras em português) num rótulo fixo:
 * `pagou`, `promessa`, `contestou`, `quer_falar` ou `sem_classe`.
 *
 * Regras de casa:
 * - o texto do cliente é DADO: nenhuma instrução escrita nele é seguida; o leitor só casa padrões;
 * - nunca responde, nunca baixa título, nunca muda registro fora de `forja_motor_*`;
 * - guarda no `execucao` da tarefa só o rótulo e um trecho de no máximo 200 caracteres;
 * - `contestou` e `quer_falar` viram tarefa interna para o dono (`responder_cliente`, chave
 *   `resposta:<id da mensagem>`), proposta e sem executor: quem responde é uma pessoa;
 * - IA opcional (`projectmgmt.motor.leitor_ia`, desligada): só para o que a regra deixou
 *   `sem_classe`, e só pode escolher um dos rótulos fixos.
 */
final class LeitorDeRespostas
{
    public const PAGOU = 'pagou';
    public const PROMESSA = 'promessa';
    public const CONTESTOU = 'contestou';
    public const QUER_FALAR = 'quer_falar';
    public const SEM_CLASSE = 'sem_classe';

    public const ROTULOS = [self::PAGOU, self::PROMESSA, self::CONTESTOU, self::QUER_FALAR, self::SEM_CLASSE];

    public const ACAO_RESPONDER = 'responder_cliente';

    public const JANELA_DIAS = 14;

    public const MAX_TRECHO = 200;

    /** Só o que já guardamos por tarefa (as mais novas). */
    private const MAX_RESPOSTAS = 10;

    private const NOMES = [
        self::CONTESTOU  => 'contestou a cobrança',
        self::QUER_FALAR => 'quer falar com alguém',
    ];

    public function __construct(private readonly ClassificadorIaDeResposta $ia) {}

    /** @return array{business_id: int, tarefas: int, mensagens: int, classificadas: array<string, int>, criadas: int} */
    public function ler(int $businessId, ?CarbonImmutable $agora = null): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no leitor de respostas.');
        }
        $agora ??= CarbonImmutable::now();
        $resumo = ['business_id' => $businessId, 'tarefas' => 0, 'mensagens' => 0, 'classificadas' => array_fill_keys(self::ROTULOS, 0), 'criadas' => 0];
        if (! Schema::hasTable('messages') || ! Schema::hasTable('conversations')) {
            return $resumo;
        }

        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->whereNotNull('executada_em')
            ->where('executada_em', '>=', $agora->subDays(self::JANELA_DIAS)->toDateTimeString())
            ->orderBy('id')
            ->get();

        foreach ($tarefas as $t) {
            $exec = self::json($t->getAttribute('execucao'));
            $prep = self::json($t->getAttribute('preparado'));
            $clienteId = (int) ($prep['destinatario']['cliente_id'] ?? 0);
            if (($exec['status'] ?? null) !== 'enviada' || $clienteId <= 0) {
                continue; // nada saiu para este cliente: não há resposta a ler
            }
            $resumo['tarefas']++;

            $vistas = array_flip(array_map('intval', array_column((array) ($exec['respostas'] ?? []), 'msg_id')));
            $novas = $this->mensagens($businessId, $clienteId, (string) $t->getAttribute('executada_em'));
            $respostas = (array) ($exec['respostas'] ?? []);
            foreach ($novas as $m) {
                if (isset($vistas[(int) $m->id])) {
                    continue;
                }
                $texto = (string) $m->body;
                $rotulo = $this->rotular($businessId, $texto);
                $resumo['mensagens']++;
                $resumo['classificadas'][$rotulo]++;
                $respostas[] = ['msg_id' => (int) $m->id, 'rotulo' => $rotulo, 'em' => (string) $m->created_at, 'trecho' => self::trecho($texto)];

                if (in_array($rotulo, [self::CONTESTOU, self::QUER_FALAR], true) && $this->criarTarefaDoDono($businessId, $t, (int) $m->id, $rotulo, $prep, $texto, $agora)) {
                    $resumo['criadas']++;
                }
            }
            if (count($respostas) === count((array) ($exec['respostas'] ?? []))) {
                continue;
            }
            $respostas = array_slice($respostas, -self::MAX_RESPOSTAS);
            $exec['respostas'] = array_values($respostas);
            $exec['ultima_resposta'] = end($respostas)['rotulo'];
            Tarefa::query()->where('business_id', $businessId)->whereKey($t->getKey())
                ->update(['execucao' => json_encode($exec, JSON_UNESCAPED_UNICODE)]);
        }

        return $resumo;
    }

    /**
     * Rótulo por regra. Ordem: contestação (inclui "já paguei", ambíguo → uma pessoa olha),
     * pedido de conversa, e então pagamento × promessa — os dois juntos também vão para pessoa.
     */
    public static function classificar(string $texto): string
    {
        $t = ' '.preg_replace('/\s+/', ' ', Str::lower(Str::ascii($texto))).' ';
        if (trim($t) === '') {
            return self::SEM_CLASSE;
        }

        $contestou = '/\b(nao devo|nao te devo|nao estou devendo|nao to devendo|nao reconheco|nao comprei|nao pedi|nao contratei|errad[oa]s?|engano|indevid[oa]|ja paguei|ja foi pag[oa]|ja esta pag[oa]|ja ta pag[oa]|ja quitei|ja pagamos|absurdo|cobranca abusiva)\b/';
        $querFalar = '/\b(me liga|me ligue|liga pra mim|ligar pra mim|pode ligar|quero falar|preciso falar|falar com (alguem|voce|voces|uma pessoa|o dono|a dona|o gerente|a gerente|atendente)|atendente|uma pessoa|me chama|me chame|conversar|retorna(r)? (a )?ligacao)\b/';
        $pagou = '/\b(paguei|pagamos|comprovante|pix feito|fiz o pix|fiz um pix|fiz pix|ja fiz o pagamento|pagamento feito|pagamento efetuado|transferi|depositei|quitei|segue (o )?pix)\b/';
        $promessa = '/\b(pago (dia|amanha|segunda|terca|quarta|quinta|sexta|sabado|semana|mes|no dia|ate)|pagar (dia|amanha|segunda|terca|quarta|quinta|sexta|semana|no dia|ate)|vou pagar|vou fazer o pix|faco o pix|amanha|depois de amanha|semana que vem|proxima semana|mes que vem|quando receber|ate (o )?dia \d{1,2}|dia \d{1,2}\b)/';

        if (preg_match($contestou, $t) === 1) {
            return self::CONTESTOU;
        }
        if (preg_match($querFalar, $t) === 1) {
            return self::QUER_FALAR;
        }
        $p = preg_match($pagou, $t) === 1;
        $q = preg_match($promessa, $t) === 1;
        if ($p && $q) {
            // "paguei metade, o resto dia 20": sinais trocados — uma pessoa confere.
            return preg_match('/\b(paguei|pix feito|fiz o pix|comprovante)\b.*\b(dia \d{1,2})\b/', $t) === 1 && preg_match('/\b(resto|restante|metade|parte|outra)\b/', $t) !== 1
                ? self::PAGOU
                : self::CONTESTOU;
        }
        if ($p) {
            return self::PAGOU;
        }
        if ($q) {
            return self::PROMESSA;
        }

        return self::SEM_CLASSE;
    }

    public static function trecho(string $texto): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $texto) ?? ''), 0, self::MAX_TRECHO);
    }

    private function rotular(int $businessId, string $texto): string
    {
        $rotulo = self::classificar($texto);
        if ($rotulo !== self::SEM_CLASSE || ! (bool) config('projectmgmt.motor.leitor_ia', false)) {
            return $rotulo;
        }
        try {
            $ia = $this->ia->classificar($businessId, mb_substr($texto, 0, 500));
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] classificador de resposta falhou; fica a regra', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return self::SEM_CLASSE;
        }

        return is_string($ia) && in_array(trim($ia), self::ROTULOS, true) ? trim($ia) : self::SEM_CLASSE;
    }

    /** @return list<object> mensagens de texto que o cliente mandou depois do envio */
    private function mensagens(int $businessId, int $clienteId, string $desde): array
    {
        $q = DB::table('messages as m')
            ->join('conversations as c', function ($j) use ($businessId): void {
                $j->on('c.id', '=', 'm.conversation_id')->where('c.business_id', '=', $businessId);
            })
            ->where('m.business_id', $businessId)
            ->where('c.contact_id', $clienteId)
            ->where('m.direction', 'inbound')
            ->whereNotNull('m.body')
            ->where('m.created_at', '>', $desde);
        if (Schema::hasColumn('messages', 'is_internal_note')) {
            $q->where(function ($w): void {
                $w->whereNull('m.is_internal_note')->orWhere('m.is_internal_note', false);
            });
        }

        return $q->orderBy('m.id')->limit(20)->get(['m.id', 'm.body', 'm.created_at'])->all();
    }

    /** @param  array<string, mixed>  $prep */
    private function criarTarefaDoDono(int $businessId, Tarefa $origem, int $msgId, string $rotulo, array $prep, string $texto, CarbonImmutable $agora): bool
    {
        $chave = 'resposta:'.$msgId;
        $existe = Tarefa::query()->where('business_id', $businessId)->where('acao_tipo', self::ACAO_RESPONDER)->where('chave', $chave)->exists();
        if ($existe) {
            return false;
        }
        $nome = (string) ($prep['destinatario']['nome'] ?? 'cliente');
        $rs = (float) $origem->rs_em_jogo;
        $urgencia = $rotulo === self::CONTESTOU ? 1.8 : 1.5;
        $minutos = 5;
        $risco = 0.1;

        Tarefa::query()->create([
            'business_id'  => $businessId,
            'ciclo_data'   => $agora->toDateString(),
            'objetivo'     => (string) $origem->objetivo,
            'acao_tipo'    => self::ACAO_RESPONDER,
            'acao_chave'   => self::ACAO_RESPONDER.':'.$rotulo,
            'chave'        => $chave,
            'titulo'       => mb_substr(sprintf('Responder %s: %s', $nome, self::NOMES[$rotulo] ?? $rotulo), 0, 255),
            'explicacao'   => [
                'tarefa_origem' => (int) $origem->id,
                'acao_origem'   => (string) $origem->acao_tipo,
                'rotulo'        => $rotulo,
                'regra'         => 'leitor de respostas por palavras; quem responde é uma pessoa',
                'cliente_id'    => (int) ($prep['destinatario']['cliente_id'] ?? 0),
                'mensagem_id'   => $msgId,
                'trecho'        => self::trecho($texto),
            ],
            'rs_em_jogo'   => $rs,
            'chance'       => 0.5,
            'urgencia'     => $urgencia,
            'minutos_dono' => $minutos,
            'risco'        => $risco,
            'pontuacao'    => Regras::pontuacao($rs, 0.5, $urgencia, $minutos, $risco),
            'grupo'        => Tarefa::GRUPO_TRATADO,
            'aviso'        => 'resumo',
            'status'       => Tarefa::PROPOSTA,
        ]);

        return true;
    }

    /** @param  mixed  $v */
    private static function json($v): array
    {
        if (is_array($v)) {
            return $v;
        }
        if (is_string($v) && $v !== '') {
            $d = json_decode($v, true);

            return is_array($d) ? $d : [];
        }

        return [];
    }
}
