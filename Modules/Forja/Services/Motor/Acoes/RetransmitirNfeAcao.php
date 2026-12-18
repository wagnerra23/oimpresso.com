<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use App\Contracts\Fiscal\RetransmissaoDeNota;
use App\Services\FeatureFlagService;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Jobs\Motor\RetransmitirNfeJob;
use Modules\Forja\Services\Motor\Fontes\NfeRejeitadaFonte;

/**
 * Fiscal · `corrigir_nfe_rejeitada` (etapa 5 da tela única da Jana, "o sim que executa"): o sim do
 * dono NAQUELE cartão retransmite a NF-e/NFC-e pelo caminho do NfeBrasil ({@see RetransmissaoDeNota},
 * o mesmo do botão Retransmitir do Fiscal: a emissão antiga fica `inutilizada`, nunca apagada, e a
 * nota sai de novo com número novo).
 *
 * O motor NÃO corrige cadastro: não há caminho automático seguro para IE, NCM ou endereço. Por isso
 * o cartão só vira "retransmitir" quando a causa já pode ter sido resolvida, relida no banco:
 *  - `erro_envio` (a nota não chegou à SEFAZ): nada a corrigir no cadastro;
 *  - `rejeitada` por cadastro: só se o cadastro ligado ao código da SEFAZ mudou DEPOIS da rejeição
 *    (cliente, produtos da venda ou a empresa); sem mudança, retransmitir daria a mesma recusa e
 *    queimaria outro número;
 *  - duplicidade (204/539) e uso denegado (301/302) nunca se retransmitem pelo cartão.
 * Fora disso, e com a chave desligada, o cartão segue sendo o recado ao contador
 * ({@see AvisarContadorNfeAcao}), como antes.
 *
 * - Chave por empresa `janaSimCorrigirNfe` (GrowthBook), DESLIGADA por padrão.
 * - Só com o sim do dono: recados não entram no "faz e me avisa", e recibo de degrau ou regra não
 *   retransmite (ExecutorDeAcoes).
 * - A chamada à SEFAZ sai da transação do executor: vai para a fila ({@see RetransmitirNfeJob}, com a
 *   empresa), depois do commit, e uma vez só (o job só age com a tarefa em {@see self::NA_FILA}).
 * - Interna (`chegaAoCliente()` = false): nada sai para cliente nem contador.
 */
final class RetransmitirNfeAcao implements AcaoExecutavel
{
    public const ACAO = NfeRejeitadaFonte::ACAO;

    public const CHAVE = 'janaSimCorrigirNfe';

    public const CANAL = 'interno';

    public const NA_FILA = 'retransmissao_na_fila';

    public const RETRANSMITIDA = 'nota_retransmitida';

    public const RECUSADA_DE_NOVO = 'nota_recusada_de_novo';

    public const NAO_RETRANSMITIDA = 'nao_retransmitida';

    public const NO_SIM = 'A nota sai de novo pelo NfeBrasil na próxima rodada, com número novo; a recusada fica guardada como inutilizada.';

    public const DESLIGADA = 'A retransmissão pelo cartão está desligada nesta empresa.';

    /** cStat que o cartão nunca retransmite (duplicidade e uso denegado). */
    public const NUNCA = [204, 539, 301, 302];

    /** cStat => o cadastro que precisa ter mudado depois da rejeição. Fora daqui: qualquer um dos três. */
    private const CADASTRO_DO_CODIGO = [209 => ['empresa'], 210 => ['cliente'], 233 => ['cliente'], 778 => ['produtos']];

    public function __construct(private readonly NfeRejeitadaFonte $notas) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function chegaAoCliente(): bool
    {
        return false;
    }

    /** A chave da empresa. Sem resposta do GrowthBook = desligada. */
    public static function ligadaNaEmpresa(int $businessId): bool
    {
        if ($businessId <= 0) {
            return false;
        }
        try {
            return app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId]);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * O cartão "retransmitir", ou `dispensada` com o porquê de não dar (e então o cartão segue sendo o
     * recado ao contador). Relê a nota e o cadastro no banco, da própria empresa.
     */
    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $id = (int) ($exp['emissao_id'] ?? 0);
        $venda = (int) ($exp['transaction_id'] ?? 0);
        if (! self::ligadaNaEmpresa($businessId)) {
            return $this->dispensada(self::DESLIGADA);
        }
        if (($exp['tabela'] ?? '') !== 'nfe_emissoes' || $venda <= 0) {
            return $this->dispensada('Só NF-e e NFC-e de venda se retransmitem pelo cartão.');
        }
        $s = $this->notas->situacao($businessId, 'nfe_emissoes', $id, $venda);
        if ($s === null || $s['corrigida'] || ! in_array($s['status'], ['rejeitada', 'erro_envio'], true)) {
            return $this->dispensada('A nota não está mais recusada nesta empresa.');
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (fila, sem sessão)
        $nota = DB::table('nfe_emissoes')->where('business_id', $businessId)->where('id', $id)->first(['numero', 'serie', 'modelo', 'cstat', 'motivo', 'valor_total', 'updated_at']);
        $doVenda = DB::table('transactions')->where('business_id', $businessId)->where('id', $venda)->first(['contact_id']);
        if ($nota === null || $doVenda === null) {
            return $this->dispensada('A nota ou a venda não está mais nesta empresa.');
        }
        $cstat = $nota->cstat !== null && ctype_digit((string) $nota->cstat) ? (int) $nota->cstat : null;
        $rotulo = (string) $nota->modelo === '65' ? 'NFC-e' : 'NF-e';
        $numero = ($nota->serie !== null ? $nota->serie.'-' : '').$nota->numero;
        $valor = 'R$ '.number_format((float) $nota->valor_total, 2, ',', '.');

        if ($s['status'] === 'erro_envio') {
            $abre = sprintf('Enviar de novo a %s nº %s, de %s, que não chegou à SEFAZ (erro no envio).', $rotulo, $numero, $valor);
        } else {
            if ($cstat !== null && in_array($cstat, self::NUNCA, true)) {
                return $this->dispensada('Duplicidade ou uso denegado na SEFAZ: a nota não se retransmite pelo cartão.');
            }
            $mudou = $this->cadastroMudou($businessId, $venda, (int) ($doVenda->contact_id ?? 0), (string) $nota->updated_at, self::CADASTRO_DO_CODIGO[$cstat] ?? ['cliente', 'produtos', 'empresa']);
            if ($mudou === null) {
                return $this->dispensada('O cadastro não mudou desde a rejeição: retransmitir daria a mesma recusa.');
            }
            $abre = sprintf('Retransmitir a %s nº %s, de %s, rejeitada pela SEFAZ%s. O cadastro %s mudou depois da rejeição.', $rotulo, $numero, $valor, $cstat !== null ? ' (código '.$cstat.')' : '', $mudou);
        }
        $mensagem = $abre."\n".self::NO_SIM;

        return [
            'acao'         => self::ACAO,
            'status'       => 'pronto',
            'motivo'       => null,
            'canal'        => self::CANAL,
            'destinatario' => null,
            'mensagem'     => $mensagem,
            'campos'       => ['tabela' => 'nfe_emissoes', 'emissao_id' => $id, 'numero' => $numero, 'status' => $s['status'], 'cstat' => $cstat],
            'texto_livre'  => false,
            'alvo_id'      => $id,
            'hash'         => hash('sha256', self::ACAO.'|retransmitir|nfe_emissoes:'.$id.'|'.$s['status'].'|'.$mensagem),
            'preparado_em' => Carbon::now()->toIso8601String(),
        ];
    }

    /** Dentro da transação do executor: só põe na fila, depois do commit. A SEFAZ é com o job. */
    public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return ['status' => 'dispensada', 'motivo' => (string) ($preparado['motivo'] ?? 'Não havia nota a retransmitir.')];
        }
        if (! self::ligadaNaEmpresa($businessId)) {
            return ['status' => ExecutorDeAcoes::PREPARADA_SEM_ENVIO, 'motivo' => self::DESLIGADA];
        }
        RetransmitirNfeJob::dispatch($businessId, (int) $t->id, (int) $preparado['alvo_id'])->afterCommit();

        return ['status' => self::NA_FILA, 'motivo' => self::NO_SIM, 'canal' => self::CANAL];
    }

    /**
     * O job: relê a tarefa (só age em {@see self::NA_FILA}, uma vez), a chave e a nota, e retransmite.
     * Escreve só o `execucao` da própria tarefa.
     */
    public function retransmitirAgora(int $businessId, int $tarefaId, int $emissaoId): ?string
    {
        $t = Tarefa::query()->where('business_id', $businessId)->whereKey($tarefaId)->first();
        if ($t === null || (ExecutorDeAcoes::json($t->getAttribute('execucao'))['status'] ?? null) !== self::NA_FILA) {
            return null;
        }
        $p = $this->preparar($businessId, $t);
        if (($p['status'] ?? null) !== 'pronto' || (int) ($p['alvo_id'] ?? 0) !== $emissaoId) {
            return $this->anotar($businessId, $t, self::NAO_RETRANSMITIDA, 'Nada foi retransmitido: '.lcfirst((string) ($p['motivo'] ?? 'a nota mudou.')));
        }
        // Marca antes de falar com a SEFAZ: um job repetido lê outro status e não retransmite de novo.
        $this->anotar($businessId, $t, 'retransmitindo', 'Retransmitindo a nota pelo NfeBrasil.');
        $r = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => app(RetransmissaoDeNota::class)->retransmitir($businessId, $emissaoId));
        if (! $r['retransmitida']) {
            return $this->anotar($businessId, $t, self::NAO_RETRANSMITIDA, (string) ($r['motivo'] ?? 'A retransmissão não foi feita.'));
        }
        if ($r['status'] === 'autorizada') {
            return $this->anotar($businessId, $t, self::RETRANSMITIDA, 'Nota retransmitida e autorizada pela SEFAZ'.($r['numero'] !== null ? ': nº '.$r['numero'] : '').'.');
        }

        return $this->anotar($businessId, $t, self::RECUSADA_DE_NOVO, 'A SEFAZ recusou de novo'.($r['cstat'] !== null ? ' (código '.$r['cstat'].')' : '').($r['motivo'] !== null ? ': '.$r['motivo'] : '').'. O motor propõe outro cartão.');
    }

    /**
     * Qual cadastro mudou depois da rejeição ("do cliente", "dos produtos", "da empresa"), ou null.
     *
     * @param  list<string>  $quais
     */
    private function cadastroMudou(int $businessId, int $venda, int $cliente, string $desde, array $quais): ?string
    {
        if ($desde === '') {
            return null;
        }
        if (in_array('cliente', $quais, true) && $cliente > 0 && Schema::hasColumn('contacts', 'updated_at')
            && DB::table('contacts')->where('business_id', $businessId)->where('id', $cliente)->where('updated_at', '>', $desde)->exists()) {
            return 'do cliente';
        }
        if (in_array('produtos', $quais, true) && Schema::hasColumn('transaction_sell_lines', 'product_id') && Schema::hasColumn('products', 'updated_at')
            && DB::table('transaction_sell_lines as l')
                ->join('transactions as v', 'v.id', '=', 'l.transaction_id')
                ->join('products as p', 'p.id', '=', 'l.product_id')
                ->where('v.business_id', $businessId)
                ->where('p.business_id', $businessId)
                ->where('l.transaction_id', $venda)
                ->where('p.updated_at', '>', $desde)
                ->exists()) {
            return 'dos produtos';
        }
        if (in_array('empresa', $quais, true) && Schema::hasColumn('business', 'updated_at')
            && DB::table('business')->where('id', $businessId)->where('updated_at', '>', $desde)->exists()) {
            return 'da empresa';
        }

        return null;
    }

    private function anotar(int $businessId, Tarefa $t, string $status, string $motivo): string
    {
        $exec = ExecutorDeAcoes::json($t->getAttribute('execucao'));
        Tarefa::query()->where('business_id', $businessId)->whereKey($t->getKey())->update([
            'execucao'   => json_encode(array_merge($exec, ['status' => $status, 'motivo' => mb_substr($motivo, 0, 300), 'em' => Carbon::now()->toIso8601String()]), JSON_UNESCAPED_UNICODE),
            'updated_at' => Carbon::now(),
        ]);

        return $status;
    }

    /** @return array<string, mixed> */
    private function dispensada(string $motivo): array
    {
        return ['acao' => self::ACAO, 'status' => 'dispensada', 'motivo' => $motivo, 'canal' => self::CANAL, 'destinatario' => null, 'mensagem' => null, 'campos' => [], 'hash' => null, 'preparado_em' => Carbon::now()->toIso8601String()];
    }
}
