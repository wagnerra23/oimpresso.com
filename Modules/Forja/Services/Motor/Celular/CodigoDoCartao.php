<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoDeCobranca;
use Modules\Forja\Services\Motor\Acoes\AprovarPagamentoAcao;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;
use Modules\Forja\Services\Motor\Acoes\PedirProrrogacaoAcao;
use Modules\Forja\Services\Motor\Acoes\RascunhoDoGerente;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\Orcamentos\OrcamentoPedidoPeloDono;
use Modules\Forja\Services\Motor\RegrasDoDono;

/**
 * Código curto do cartão no WhatsApp do dono (US-FORJA-014, UC-MOTOR-378 a 389).
 *
 * O cartão mostra um código ("ABC4") no aviso do WhatsApp e na tela. O dono responde, do celular
 * dele, o código para aprovar aquele cartão, ou "desfaz ABC4" para desfazer dentro da janela de
 * desfazer. Regras:
 *
 *  - Só chega aqui mensagem do número reservado para o dono nesta empresa (o Whatsapp confere), e o
 *    usuário tem de ser o dono de agora ({@see DonoDaEmpresa}).
 *  - O código vale só para aquele cartão, só uma vez e só por pouco tempo
 *    (`projectmgmt.motor.codigo_whatsapp_minutos`, padrão 30, de 5 a {@see VALIDADE_MAXIMA}).
 *    Aprovado pelo código, o MESMO código ainda desfaz aquela aprovação enquanto a janela de desfazer
 *    estiver aberta; depois disso morre. Nunca aprova duas vezes.
 *  - O código é preso ao hash do texto do cartão no momento em que foi mostrado ({@see hashDoCartao}):
 *    título, ação, valor e o hash da mensagem exata que sairia. Texto mudou = recusado. A aprovação
 *    passa pela MESMA {@see DecisaoDoDono::decidir} da tela, com o hash da mensagem de agora e
 *    `origem: whatsapp` no recibo; ela confere o hash de novo.
 *  - Cobrança e pagamento NUNCA se aprovam por código ({@see soPeloLink}): a resposta diz que aquele
 *    cartão só se aprova pelo link e manda o link assinado de sempre. Desfazer pelo código continua
 *    valendo para eles: desfazer só impede que algo saia, nunca cobra nem paga.
 *  - Código errado (não existe na empresa, venceu, já usado) N vezes seguidas
 *    (`codigo_whatsapp_erros`, padrão 5) bloqueia os códigos do dono por M minutos
 *    (`codigo_whatsapp_bloqueio_minutos`, padrão 15). Acerto zera a conta.
 *  - Cada tentativa vai para o log (`forja.motor.codigo_whatsapp`) com empresa, usuário, ação e
 *    resultado. Nunca o telefone, nunca o código.
 *
 * Tier 0 (ADR 0093): `business_id` vem do chamador (o número reservado na empresa) e entra em toda
 * consulta; código de outra empresa simplesmente não existe aqui.
 */
final class CodigoDoCartao
{
    public const TABELA = 'forja_motor_codigos_cartao';

    /** Sem 0, O, 1 e I: nada que se confunda lendo no celular. */
    public const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const TAMANHO = 4;

    /** Teto da validade, em minutos (a configuração não passa disso). */
    public const VALIDADE_MAXIMA = 120;

    public const VALIDADE_MINIMA = 5;

    public const APROVAR = 'aprovar';

    public const DESFAZER = 'desfazer';

    /** Resultados que contam como "código errado" para o bloqueio. */
    public const ERRADOS = ['nao_encontrado', 'expirado', 'ja_usado'];

    /** Pagamento: pedir prorrogação ao fornecedor e aprovar o pagamento de um título mexem no que a empresa paga. */
    public const ACOES_DE_PAGAMENTO = [PedirProrrogacaoAcao::ACAO, AprovarPagamentoAcao::ACAO];

    public function __construct(
        private readonly ExecutorDeAcoes $executor,
        private readonly DecisaoDoDono $decisao,
        private readonly DonoDaEmpresa $dono,
    ) {}

    /** A tabela existe e a chave geral está ligada. */
    public static function ligado(): bool
    {
        return (bool) config('projectmgmt.motor.codigo_whatsapp', true) && Schema::hasTable(self::TABELA);
    }

    public static function minutosDeValidade(): int
    {
        return min(self::VALIDADE_MAXIMA, max(self::VALIDADE_MINIMA, (int) config('projectmgmt.motor.codigo_whatsapp_minutos', 30)));
    }

    /**
     * Cobrança ou pagamento: só se aprova pelo link assinado. São as ações de cobrança do motor
     * ({@see RegrasDoDono::ACOES_DE_COBRANCA} e toda {@see AcaoDeCobranca}, que leva link de
     * pagamento), as de pagamento ({@see ACOES_DE_PAGAMENTO}) e qualquer ação que o motor não
     * conhece (na dúvida, pelo link).
     */
    public function soPeloLink(string $acaoTipo): bool
    {
        if (in_array($acaoTipo, RegrasDoDono::ACOES_DE_COBRANCA, true) || in_array($acaoTipo, self::ACOES_DE_PAGAMENTO, true)) {
            return true;
        }
        $acao = $this->executor->acao($acaoTipo);

        return $acao === null || $acao instanceof AcaoDeCobranca;
    }

    /**
     * Hash do texto do cartão: título, ação, valor e o hash da mensagem exata (null quando o cartão não
     * manda mensagem ou a mensagem não ficou pronta). Puro PHP.
     */
    public static function hashDoCartao(Tarefa $t, ?string $preparadoHash): string
    {
        return hash('sha256', implode('|', [
            (int) $t->id,
            (string) $t->acao_tipo,
            trim((string) $t->titulo),
            number_format((float) $t->rs_em_jogo, 2, '.', ''),
            (string) ($preparadoHash ?? ''),
        ]));
    }

    /**
     * O hash da mensagem que o cartão mostraria AGORA (o mesmo que a tela manda na aprovação), ou null
     * quando a ação não manda mensagem nem rascunho, ou a mensagem não ficou pronta.
     */
    public function preparadoAgora(int $businessId, Tarefa $t): ?string
    {
        $acao = $this->executor->acao((string) $t->acao_tipo);
        // O orçamento pela conversa entra: o código prende o valor que o dono viu (UC-JUNICA-64).
        if ($acao === null || ! ($acao instanceof RascunhoDoGerente || $acao instanceof OrcamentoPelaConversaAcao || ExecutorDeAcoes::mandaMensagem($acao))) {
            return null;
        }
        $p = $acao->preparar($businessId, $t);

        return ($p['status'] ?? null) === 'pronto' && isset($p['hash']) ? (string) $p['hash'] : null;
    }

    /**
     * O código do cartão para mostrar ao dono (tela ou aviso), ou null quando não há o que mostrar
     * (chave desligada, avisos no WhatsApp desligados na empresa, cartão já decidido). Reaproveita o
     * código ativo do mesmo cartão com o mesmo texto; senão cria outro.
     *
     * @param  string|null  $preparadoHash  hash da mensagem que o cartão mostra (null = sem mensagem;
     *                                      quem não tem o hash à mão chama {@see paraCartaoAgora})
     * @return array{codigo: string, so_link: bool, expira_em: string}|null
     */
    public function paraCartao(int $businessId, Tarefa $t, ?string $preparadoHash, ?CarbonImmutable $agora = null): ?array
    {
        if ($businessId <= 0 || (int) $t->business_id !== $businessId || $t->status !== Tarefa::PROPOSTA
            || ! self::ligado() || ! AvisoAoDonoNoCelular::ligadoNaEmpresa($businessId)) {
            return null;
        }
        $agora = self::agora($agora);
        $soLink = $this->soPeloLink((string) $t->acao_tipo);
        // Cobrança e pagamento não se aprovam por código: o hash da mensagem não entra, e o mesmo cartão
        // tem o mesmo código na tela e no aviso (serve para desfazer).
        $hash = self::hashDoCartao($t, $soLink ? null : $preparadoHash);

        $ativo = DB::table(self::TABELA)
            ->where('business_id', $businessId)
            ->where('tarefa_id', (int) $t->id)
            ->where('texto_hash', $hash)
            ->whereNull('usado_em')
            ->orderByDesc('id')
            ->first();
        if ($ativo !== null && $ativo->expira_em !== null && Carbon::parse((string) $ativo->expira_em)->greaterThan($agora->copy()->addMinutes(2))) {
            return ['codigo' => (string) $ativo->codigo, 'so_link' => $soLink, 'expira_em' => Carbon::parse((string) $ativo->expira_em)->toIso8601String()];
        }

        $codigo = $this->novoCodigo($businessId, $agora);
        if ($codigo === null) {
            return null;
        }
        $expira = $agora->copy()->addMinutes(self::minutosDeValidade());
        DB::table(self::TABELA)->insert([
            'business_id' => $businessId,
            'tarefa_id'   => (int) $t->id,
            'user_id'     => $this->dono->doNegocio($businessId),
            'codigo'      => $codigo,
            'texto_hash'  => $hash,
            'expira_em'   => $expira,
            'created_at'  => $agora,
            'updated_at'  => $agora,
        ]);

        return ['codigo' => $codigo, 'so_link' => $soLink, 'expira_em' => $expira->toIso8601String()];
    }

    /**
     * Como {@see paraCartao}, montando agora o hash da mensagem do cartão. Se a mensagem não monta
     * (erro do módulo dono), o cartão fica sem código.
     *
     * @return array{codigo: string, so_link: bool, expira_em: string}|null
     */
    public function paraCartaoAgora(int $businessId, Tarefa $t, ?CarbonImmutable $agora = null): ?array
    {
        if (! self::ligado() || ! AvisoAoDonoNoCelular::ligadoNaEmpresa($businessId)) {
            return null;
        }
        try {
            $hash = $this->soPeloLink((string) $t->acao_tipo) ? null : $this->preparadoAgora($businessId, $t);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.codigo_whatsapp.preparar_falhou', ['business_id' => $businessId, 'tarefa_id' => $t->id, 'erro' => $e->getMessage()]);

            return null;
        }

        return $this->paraCartao($businessId, $t, $hash, $agora);
    }

    /**
     * Lê o pedido no texto do dono: só o código (com ou sem "aprova", "ok", "sim") = aprovar;
     * "desfaz", "desfazer", "desfaça", "cancela", "volta" + código = desfazer. Maiúscula, minúscula e
     * acento não importam. O código tem 4 caracteres com ao menos uma letra e um número; palavra
     * comum de 4 letras nunca é lida como código. Null = não é pedido de código.
     *
     * @return array{acao: string, codigo: string}|null
     */
    public static function lerPedido(string $texto): ?array
    {
        $t = Str::upper(Str::ascii($texto));
        $t = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Z0-9\s]+/', ' ', $t)));
        if ($t === '') {
            return null;
        }
        $codigo = '([A-Z0-9]{'.self::TAMANHO.'})';
        if (preg_match('/^(?:(?:POR FAVOR|PFV|PF)\s+)?(?:DESFAZ|DESFAZER|DESFACA|DESFAZE|CANCELA|CANCELAR|CANCELE|VOLTA|VOLTAR)\s+(?:O\s+)?(?:CODIGO\s+)?'.$codigo.'(?:\s+(?:POR FAVOR|PFV|PF))?$/', $t, $m) === 1) {
            return self::pareceCodigo($m[1]) ? ['acao' => self::DESFAZER, 'codigo' => $m[1]] : null;
        }
        if (preg_match('/^(?:(?:APROVA|APROVAR|APROVO|APROVADO|APROVE|OK|SIM)\s+)?(?:O\s+)?(?:CODIGO\s+)?'.$codigo.'$/', $t, $m) === 1) {
            return self::pareceCodigo($m[1]) ? ['acao' => self::APROVAR, 'codigo' => $m[1]] : null;
        }

        return null;
    }

    /** 4 caracteres com ao menos uma letra e um número. */
    public static function pareceCodigo(string $c): bool
    {
        return strlen($c) === self::TAMANHO && preg_match('/[A-Z]/', $c) === 1 && preg_match('/[0-9]/', $c) === 1;
    }

    /** A hora no fuso do app (é assim que as colunas de hora são gravadas e comparadas). */
    private static function agora(?CarbonImmutable $agora): Carbon
    {
        return Carbon::instance(($agora ?? CarbonImmutable::now())->toDateTime())->setTimezone((string) config('app.timezone', 'UTC'));
    }

    public static function chaveDoBloqueio(int $businessId, int $userId): string
    {
        return 'forja-motor-codigo:'.$businessId.':'.$userId;
    }

    /**
     * Usa o código do dono: aprova ou desfaz o cartão, ou diz por que não.
     *
     * @return array{resultado: string, frase: string, so_link?: bool, tarefa_id?: int}
     *   resultado: nao_e_o_dono | desligado | bloqueado | nao_encontrado | expirado | ja_usado | so_link |
     *   ja_decidido | texto_mudou | nao_aprovado | aprovado | desfeito | fora_da_janela
     */
    public function usar(int $businessId, int $userId, string $acao, string $codigo, ?CarbonImmutable $agora = null): array
    {
        $codigo = Str::upper($codigo);
        if ($businessId <= 0 || $userId <= 0 || ! in_array($acao, [self::APROVAR, self::DESFAZER], true)) {
            throw new \InvalidArgumentException('Empresa, usuário e pedido são obrigatórios.');
        }
        if ($this->dono->doNegocio($businessId) !== $userId) {
            return $this->registrar($businessId, $userId, $acao, ['resultado' => 'nao_e_o_dono', 'frase' => '']);
        }
        if (! self::ligado()) {
            return $this->registrar($businessId, $userId, $acao, ['resultado' => 'desligado', 'frase' => 'Os códigos do WhatsApp estão desligados. Abra os cartões pelo link.']);
        }
        $chave = self::chaveDoBloqueio($businessId, $userId);
        $erros = max(1, (int) config('projectmgmt.motor.codigo_whatsapp_erros', 5));
        if (RateLimiter::tooManyAttempts($chave, $erros)) {
            $min = max(1, (int) ceil(RateLimiter::availableIn($chave) / 60));

            return $this->registrar($businessId, $userId, $acao, ['resultado' => 'bloqueado', 'frase' => 'Muitos códigos errados seguidos. Por '.$min.' '.($min === 1 ? 'minuto' : 'minutos').' só aceito decisões pelo link dos cartões.']);
        }

        $agora = self::agora($agora);
        $r = $acao === self::APROVAR ? $this->aprovar($businessId, $userId, $codigo, $agora) : $this->desfazer($businessId, $userId, $codigo, $agora);

        if (in_array($r['resultado'], self::ERRADOS, true)) {
            RateLimiter::hit($chave, max(1, (int) config('projectmgmt.motor.codigo_whatsapp_bloqueio_minutos', 15)) * 60);
        } elseif (in_array($r['resultado'], ['aprovado', 'desfeito'], true)) {
            RateLimiter::clear($chave);
        }

        return $this->registrar($businessId, $userId, $acao, $r);
    }

    /** @return array{resultado: string, frase: string, so_link?: bool, tarefa_id?: int} */
    private function aprovar(int $businessId, int $userId, string $codigo, Carbon $agora): array
    {
        $linha = $this->linha($businessId, $codigo);
        if ($linha === null) {
            return ['resultado' => 'nao_encontrado', 'frase' => 'Não achei o código '.$codigo.'. Confira o código no cartão ou responda "link" para abrir os cartões.'];
        }
        if ($linha->usado_em !== null) {
            return ['resultado' => 'ja_usado', 'frase' => 'O código '.$codigo.' já foi usado.'];
        }
        if ($linha->expira_em === null || ! Carbon::parse((string) $linha->expira_em)->greaterThan($agora)) {
            return ['resultado' => 'expirado', 'frase' => 'O código '.$codigo.' venceu. Responda "link" para abrir os cartões de novo.'];
        }
        $tarefa = Tarefa::query()->where('business_id', $businessId)->whereKey((int) $linha->tarefa_id)->first();
        if ($tarefa === null) {
            return ['resultado' => 'nao_encontrado', 'frase' => 'Não achei o código '.$codigo.'. Confira o código no cartão ou responda "link" para abrir os cartões.'];
        }
        $titulo = AvisoAoDonoNoCelular::rotulo($tarefa);
        if ($this->soPeloLink((string) $tarefa->acao_tipo)) {
            return ['resultado' => 'so_link', 'so_link' => true, 'tarefa_id' => (int) $tarefa->id,
                'frase' => 'Este cartão é de cobrança ou pagamento e só se aprova pelo link: '.$titulo.'. Nada foi aprovado.'];
        }
        if ($tarefa->status !== Tarefa::PROPOSTA) {
            return ['resultado' => 'ja_decidido', 'tarefa_id' => (int) $tarefa->id, 'frase' => 'Este cartão já foi decidido: '.$titulo.'.'];
        }

        try {
            $preparado = $this->preparadoAgora($businessId, $tarefa);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.codigo_whatsapp.preparar_falhou', ['business_id' => $businessId, 'tarefa_id' => $tarefa->id, 'erro' => $e->getMessage()]);

            return ['resultado' => 'nao_aprovado', 'tarefa_id' => (int) $tarefa->id, 'frase' => 'Não deu para conferir o cartão agora: '.$titulo.'. Nada foi aprovado. Responda "link" para abrir os cartões.'];
        }
        if (! hash_equals((string) $linha->texto_hash, self::hashDoCartao($tarefa, $preparado))) {
            $this->marcar($businessId, (int) $linha->id, 'texto_mudou', $agora);

            return ['resultado' => 'texto_mudou', 'tarefa_id' => (int) $tarefa->id,
                'frase' => 'O cartão mudou desde que o código foi mostrado: '.$titulo.'. Nada foi aprovado. Confira o texto novo pelo link.'];
        }

        // Gasta o código e decide na mesma transação: duas mensagens iguais não aprovam duas vezes.
        try {
            $t = DB::transaction(function () use ($businessId, $userId, $linha, $tarefa, $preparado, $agora): ?Tarefa {
                $gastou = DB::table(self::TABELA)->where('business_id', $businessId)->where('id', (int) $linha->id)->whereNull('usado_em')
                    ->update(['usado_em' => $agora, 'usado_para' => self::APROVAR, 'updated_at' => $agora]);
                if ($gastou === 0) {
                    return null;
                }

                return $this->decisao->decidir($businessId, (int) $tarefa->id, DecisaoDoDono::APROVAR, $userId, null, $preparado, null, null, DecisaoDoDono::ORIGEM_WHATSAPP);
            });
        } catch (\InvalidArgumentException|\DomainException $e) {
            $this->marcar($businessId, (int) $linha->id, 'recusado', $agora);

            return ['resultado' => 'nao_aprovado', 'tarefa_id' => (int) $tarefa->id, 'frase' => 'Não aprovei '.$titulo.': '.$e->getMessage()];
        }
        if ($t === null) {
            return ['resultado' => 'ja_usado', 'frase' => 'O código '.$codigo.' já foi usado.'];
        }

        $frase = 'Aprovado: '.$titulo.'.';
        if ((string) $t->acao_tipo === OrcamentoPelaConversaAcao::ACAO) {
            // Como o sim da tela: o orçamento é gravado na hora, em rascunho, com o valor conferido de novo.
            $frase .= ' '.self::orcamentoGravado($businessId, $t, $userId);
        }
        if ($t->desfazer_ate !== null) {
            $hora = $t->desfazer_ate->copy()->setTimezone(AvisoAoDonoNoCelular::fusoDaEmpresa($businessId))->format('H:i');
            $frase .= ' Se mudar de ideia, responda desfaz '.$codigo.' até '.$hora.'.';
        }

        return ['resultado' => 'aprovado', 'tarefa_id' => (int) $t->id, 'frase' => $frase];
    }

    /** O que aconteceu ao gravar o orçamento aprovado pelo código (sem prometer o que não gravou). */
    private static function orcamentoGravado(int $businessId, Tarefa $t, int $userId): string
    {
        try {
            $r = app(OrcamentoPedidoPeloDono::class)->gravarAposSim($businessId, $t, $userId);
        } catch (\Throwable $e) {
            Log::warning('forja.motor.codigo_whatsapp.orcamento_falhou', ['business_id' => $businessId, 'tarefa_id' => $t->id, 'erro' => $e->getMessage()]);

            return 'Não deu para gravar o orçamento agora: ele é gravado na próxima rodada. Nada foi enviado ao cliente.';
        }

        return (string) ($r['motivo'] ?? 'Nada foi gravado.');
    }

    /** @return array{resultado: string, frase: string, tarefa_id?: int} */
    private function desfazer(int $businessId, int $userId, string $codigo, Carbon $agora): array
    {
        $linha = $this->linha($businessId, $codigo);
        if ($linha === null) {
            return ['resultado' => 'nao_encontrado', 'frase' => 'Não achei o código '.$codigo.'. Confira o código no cartão ou responda "link" para abrir os cartões.'];
        }
        // Vale o código que aprovou (na janela de desfazer) ou um código ainda no prazo, de um cartão
        // aprovado pelo link. Código que já desfez, ou que foi recusado, não vale de novo.
        $usadoPara = $linha->usado_para !== null ? (string) $linha->usado_para : null;
        if ($usadoPara !== null && $usadoPara !== self::APROVAR) {
            return ['resultado' => 'ja_usado', 'frase' => 'O código '.$codigo.' já foi usado.'];
        }
        if ($usadoPara === null && ($linha->expira_em === null || ! Carbon::parse((string) $linha->expira_em)->greaterThan($agora))) {
            return ['resultado' => 'expirado', 'frase' => 'O código '.$codigo.' venceu. Responda "link" para abrir os cartões de novo.'];
        }
        $tarefa = Tarefa::query()->where('business_id', $businessId)->whereKey((int) $linha->tarefa_id)->first();
        if ($tarefa === null) {
            return ['resultado' => 'nao_encontrado', 'frase' => 'Não achei o código '.$codigo.'. Confira o código no cartão ou responda "link" para abrir os cartões.'];
        }
        $titulo = AvisoAoDonoNoCelular::rotulo($tarefa);
        try {
            $this->decisao->desfazer($businessId, (int) $tarefa->id, $userId, DecisaoDoDono::ORIGEM_WHATSAPP);
        } catch (\DomainException $e) {
            return ['resultado' => 'fora_da_janela', 'tarefa_id' => (int) $tarefa->id, 'frase' => 'Não dá para desfazer '.$titulo.': '.$e->getMessage()];
        }
        $this->marcar($businessId, (int) $linha->id, self::DESFAZER, $agora);

        return ['resultado' => 'desfeito', 'tarefa_id' => (int) $tarefa->id, 'frase' => 'Desfeito: '.$titulo.'. O cartão voltou para você decidir.'];
    }

    /** O código mais recente com esse texto, na empresa. */
    private function linha(int $businessId, string $codigo): ?object
    {
        return DB::table(self::TABELA)->where('business_id', $businessId)->where('codigo', $codigo)->orderByDesc('id')->first();
    }

    private function marcar(int $businessId, int $id, string $para, Carbon $agora): void
    {
        DB::table(self::TABELA)->where('business_id', $businessId)->where('id', $id)
            ->update(['usado_em' => $agora, 'usado_para' => $para, 'updated_at' => $agora]);
    }

    /**
     * Código novo, único entre os ativos da empresa: os que ainda valem para aprovar e os que aprovaram
     * há pouco (ainda podem desfazer). Null se não achar em 30 tentativas (não deve acontecer).
     */
    private function novoCodigo(int $businessId, Carbon $agora): ?string
    {
        $alfabeto = self::ALFABETO;
        $max = strlen($alfabeto) - 1;
        for ($i = 0; $i < 30; $i++) {
            $c = '';
            for ($j = 0; $j < self::TAMANHO; $j++) {
                $c .= $alfabeto[random_int(0, $max)];
            }
            if (! self::pareceCodigo($c)) {
                continue;
            }
            $emUso = DB::table(self::TABELA)
                ->where('business_id', $businessId)
                ->where('codigo', $c)
                ->where(function ($q) use ($agora) {
                    $q->where(fn ($a) => $a->whereNull('usado_em')->where('expira_em', '>', $agora))
                        ->orWhere(fn ($b) => $b->where('usado_para', self::APROVAR)->where('usado_em', '>', $agora->copy()->subMinutes(DecisaoDoDono::DESFAZER_MAXIMO)));
                })
                ->exists();
            if (! $emUso) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Log de toda tentativa: empresa, usuário, pedido e resultado. Nunca o telefone nem o código.
     *
     * @param  array{resultado: string, frase: string}  $r
     * @return array{resultado: string, frase: string}
     */
    private function registrar(int $businessId, int $userId, string $acao, array $r): array
    {
        Log::info('forja.motor.codigo_whatsapp', ['business_id' => $businessId, 'user_id' => $userId, 'acao' => $acao, 'resultado' => $r['resultado']]);

        return $r;
    }
}
