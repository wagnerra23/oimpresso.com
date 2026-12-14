<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\ContaDeEmail;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\EmailEAgenda\DadoDeFora;
use Modules\Forja\Services\Motor\EmailEAgenda\LeituraDoEmailEAgenda;

/**
 * Vendas · e-mail de cliente ou fornecedor cadastrado sem resposta do dono há mais de 1 dia útil
 * (onda C, US-FORJA-018). Vira o cartão "Responder fulano" com o assunto.
 *
 * - Lê só o que a rodada do e-mail guardou (`forja_motor_emails`: remetente, assunto, data, conversa,
 *   se teve resposta). Nunca o corpo, nunca o provedor direto.
 * - Casa pelo e-mail do contato da PRÓPRIA empresa (`contacts.email`, cliente, fornecedor ou ambos).
 *   Quem não é contato não vira cartão.
 * - Um cartão por conversa: a mensagem mais nova ainda sem resposta.
 * - Dia útil = segunda a sexta (feriado fica de fora, por enquanto), no fuso de Brasília.
 * - O cartão não manda nada: aprovar só registra que o dono vai responder. A resposta sai do e-mail
 *   do próprio dono; o motor não tem como enviar e-mail (os escopos são só de leitura).
 * - Assunto e remetente são dado de fora: vão limpos e entre «» no título.
 *
 * Rendeu = o dono respondeu na conversa em até 3 dias (medido na tabela, nunca pela palavra de alguém).
 * Tier 0: `business_id` do ciclo em toda consulta.
 */
final class EmailSemRespostaFonte implements FonteDeTarefas
{
    public const ACAO = 'responder_email';

    private const FUSO = 'America/Sao_Paulo';

    public function objetivo(): string
    {
        return 'vendas';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return 3;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        if (! LeituraDoEmailEAgenda::instalada() || ! Schema::hasTable('contacts') || ! Schema::hasColumn('contacts', 'email')) {
            return [];
        }
        // a hora importa ("mais de 1 dia útil"): o relógio, no fuso de Brasília
        $agora = CarbonImmutable::now(self::FUSO);
        $diasUteis = max(1, (int) $ctx->cfg('email_dias_uteis_sem_resposta', 1));

        $dono = app(DonoDaEmpresa::class);
        $contas = [];
        foreach (ContaDeEmail::query()->where('business_id', $ctx->businessId)->get(['id', 'user_id', 'conta']) as $c) {
            if ($dono->confere($ctx->businessId, (int) $c->user_id)) {
                $contas[(int) $c->id] = mb_strtolower((string) $c->conta);
            }
        }
        if ($contas === []) {
            return [];
        }

        $emails = DB::table(LeituraDoEmailEAgenda::TABELA_EMAILS)
            ->where('business_id', $ctx->businessId)
            ->whereIn('conta_id', array_keys($contas))
            ->where('direcao', 'entrada')
            ->whereNull('respondido_em')
            ->whereNotNull('remetente')
            ->orderByDesc('data')->orderByDesc('id')
            ->get(['id', 'conta_id', 'conversa', 'remetente', 'assunto', 'data']);
        if ($emails->isEmpty()) {
            return [];
        }

        $contatos = $this->contatos($ctx->businessId, $emails->pluck('remetente')->unique()->values()->all());
        $vistas = [];
        $saida = [];
        foreach ($emails as $e) {
            $remetente = mb_strtolower((string) $e->remetente);
            $chave = 'email:'.(int) $e->conta_id.':'.$e->conversa;
            if (isset($vistas[$chave]) || $remetente === ($contas[(int) $e->conta_id] ?? '') || ! isset($contatos[$remetente])) {
                continue; // a mais nova da conversa já entrou; o próprio dono; quem não é contato
            }
            $recebido = CarbonImmutable::parse((string) $e->data, 'UTC')->setTimezone(self::FUSO);
            $prazo = self::depoisDeDiasUteis($recebido, $diasUteis);
            if (! $agora->greaterThan($prazo)) {
                continue;
            }
            $vistas[$chave] = true;
            $contato = $contatos[$remetente];
            $dias = self::diasUteisEntre($recebido, $agora);
            $assunto = DadoDeFora::limpar((string) $e->assunto, 80);
            $c = new Candidata(
                objetivo: 'vendas',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.($contato['tipo'] === 'supplier' ? 'fornecedor' : 'cliente'),
                chave: $chave,
                titulo: mb_substr(sprintf(
                    'Responder %s: e-mail %s sem resposta há %d %s',
                    $contato['nome'], DadoDeFora::marcar($assunto, 80), $dias, $dias === 1 ? 'dia útil' : 'dias úteis',
                ), 0, 250),
                rsEmJogo: 0.0, // e-mail não tem valor em jogo: a nota vem da urgência
                urgencia: min(2.0, 1.0 + 0.25 * max(0, $dias - $diasUteis)),
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 5),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
                explicacao: [
                    'origem'        => 'email',
                    'email_id'      => (int) $e->id,
                    'conta_id'      => (int) $e->conta_id,
                    'contato_id'    => $contato['id'],
                    'contato'       => $contato['nome'],
                    'tipo_contato'  => $contato['tipo'],
                    // "já falei com ele" na recusa vale para o cliente (regras do dono)
                    'cliente_id'    => $contato['tipo'] === 'supplier' ? null : $contato['id'],
                    'remetente'     => $remetente,
                    'assunto'       => $assunto,
                    'recebido_em'   => $recebido->format('d/m/Y H:i'),
                    'dias_uteis'    => $dias,
                    'rascunho'      => null,
                    'como_responder' => 'Responda do seu próprio e-mail. O motor só lê: nunca envia e-mail.',
                    'dados_de_fora' => ['assunto', 'remetente'],
                ],
            );
            $c->assunto = 'contato:'.$contato['id'];
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $id = (int) ($tarefa->explicacao['email_id'] ?? 0);
        if ($id <= 0 || ! LeituraDoEmailEAgenda::instalada()) {
            return null;
        }
        $e = DB::table(LeituraDoEmailEAgenda::TABELA_EMAILS)->where('business_id', $businessId)->where('id', $id)->first(['respondido_em']);
        if ($e === null) {
            return null; // conta desconectada ou e-mail velho: não dá para medir
        }

        return ['sucesso' => $e->respondido_em !== null, 'rs_recuperado' => 0.0, 'dados' => ['respondido_em' => $e->respondido_em]];
    }

    /** O instante `$n` dias úteis depois de `$quando` (fim de semana conta a partir de segunda 0h). */
    public static function depoisDeDiasUteis(CarbonImmutable $quando, int $n): CarbonImmutable
    {
        $t = $quando;
        if ($t->isWeekend()) {
            $t = $t->next(CarbonImmutable::MONDAY)->startOfDay();
        }
        for ($i = 0; $i < $n; $i++) {
            $t = $t->addDay();
            while ($t->isWeekend()) {
                $t = $t->addDay();
            }
        }

        return $t;
    }

    /** Dias úteis inteiros entre dois instantes (ao menos 1 quando o prazo já passou). */
    public static function diasUteisEntre(CarbonImmutable $de, CarbonImmutable $ate): int
    {
        $n = 0;
        while (self::depoisDeDiasUteis($de, $n + 1)->lessThanOrEqualTo($ate) && $n < 60) {
            $n++;
        }

        return max(1, $n);
    }

    /**
     * Contatos (cliente, fornecedor ou ambos) da empresa pelo e-mail, em minúsculas.
     *
     * @param  list<string>  $emails
     * @return array<string, array{id: int, nome: string, tipo: string}>
     */
    private function contatos(int $businessId, array $emails): array
    {
        $emails = array_values(array_unique(array_filter(array_map(static fn ($e): string => mb_strtolower(trim((string) $e)), $emails))));
        if ($emails === []) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('contacts')->where('business_id', $businessId)->whereIn(DB::raw('LOWER(email)'), $emails);
        if (Schema::hasColumn('contacts', 'type')) {
            $q->whereIn('type', ['customer', 'supplier', 'both']);
        }
        if (Schema::hasColumn('contacts', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $saida = [];
        foreach ($q->orderBy('id')->get(['id', 'name', 'email', 'type']) as $c) {
            $chave = mb_strtolower(trim((string) $c->email));
            // O mesmo e-mail em dois contatos: fica o de menor id (deduplicação, não valor padrão).
            $saida[$chave] ??= ['id' => (int) $c->id, 'nome' => DadoDeFora::limpar((string) $c->name, 60), 'tipo' => (string) ($c->type ?? 'customer')];
        }

        return $saida;
    }
}
