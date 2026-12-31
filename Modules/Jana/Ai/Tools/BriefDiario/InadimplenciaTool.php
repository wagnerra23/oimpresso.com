<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\BriefDiario;

use App\Support\Privacy\PiiRedactor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Modules\Jana\Services\BriefDiarioService;
use Stringable;

/**
 * Tool BriefDiarioAgent — fonte 2/5: inadimplência por bucket de dias.
 *
 * Buckets: em_dia / 0_30 / 30_60 / 60_90 / mais_90.
 * Retorna count + total devido + top 5 devedores.
 *
 * ADR 0141 — Tier 0 mecânico via constructor.
 *
 * @see memory/decisions/0141-agents-tool-use-pattern-claude-code.md
 */
class InadimplenciaTool implements Tool, DeclaraPermissao
{
    public function __construct(
        private readonly int $businessId,
        private readonly ?int $userId, // a pessoa da conversa; null só no resumo do sistema, sem ninguém lendo
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna inadimplência consolidada do business: buckets por dias de atraso '
            .'(em_dia, 0-30, 30-60, 60-90, +90 dias), total devido atrasado, quantidade '
            .'de clientes inadimplentes, e top 5 maiores devedores. Use quando precisar '
            .'alertar sobre cobrança ou citar nomes específicos de clientes com risco.';
    }

    public function handle(Request $request): Stringable|string
    {
        $service = new BriefDiarioService($this->businessId, $this->userId);
        $data = $service->inadimplenciaBuckets();

        // L1 auditoria Jana (P5.4): a saída da tool vai ao provedor externo; a tela
        // do Pro lê o mesmo service direto e segue vendo o dado sem máscara.
        return json_encode(app(PiiRedactor::class)->redactArray($data), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Permissão Spatie que o dado desta tool exige (UC-JCHAT-09).
     *
     * Gateia a TABELA lida: `transactions` — contas a receber vencidas (BriefDiarioService::inadimplenciaBuckets).
     * DECLARA, não enforça — o porquê está em DeclaraPermissao (o brief
     * diário roda headless e um can() aqui estouraria no cron).
     */
    public function permission(): string
    {
        return 'financeiro.access';
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
