<?php

declare(strict_types=1);

use App\Support\Privacy\PiiRedactor;
use Laravel\Ai\Ai;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Tools\Request as ToolRequest;
use Modules\Jana\Ai\Agents\KbAnswerAgent;
use Modules\Jana\Ai\Agents\ProximaPerguntaAgent;
use Modules\Jana\Ai\Tools\BriefDiario\InadimplenciaTool;
use Modules\Jana\Ai\Tools\BriefDiario\NfeStatusTool;
use Modules\Jana\Ai\Tools\BriefDiario\OportunidadesTool;
use Modules\Jana\Ai\Tools\BriefDiario\TicketsTopTool;
use Modules\Jana\Ai\Tools\BriefDiario\VendasPeriodoTool;
use Modules\Jana\Services\Advisor\ProximaPerguntaService;
use Modules\Jana\Services\Kb\KbAnswerService;

uses(Tests\TestCase::class);

/**
 * L1 da auditoria da Jana (2026-12-22) — PR 3: as demais chamadas ao provedor externo.
 *
 * P5.4 do eixo segurança: brief diário, advisor de próxima pergunta e síntese do KB não
 * passavam por redator nenhum (grep `redact|PiiRedactor` = 0). As tools do brief são
 * também as do chat, então redigir a saída delas cobre os dois caminhos. A tela do Pro
 * lê o `BriefDiarioService` direto e não muda.
 *
 * Dados fictícios: e-mail e CPF de teste (111.444.777-35), não são de ninguém. (pii-allowlist)
 *
 * ⚠️ NÃO RODADO LOCAL: Pest é CT 100/CI only (proibicoes.md §Ambiente).
 */
const DCS_CPF = '111.444.777-35'; // pii-allowlist (CPF de teste)
const DCS_EMAIL = 'contato@exemplo.com.br';

dataset('dcs_tools_brief', [
    'InadimplenciaTool' => [InadimplenciaTool::class],
    'NfeStatusTool'     => [NfeStatusTool::class],
    'OportunidadesTool' => [OportunidadesTool::class],
    'TicketsTopTool'    => [TicketsTopTool::class],
    'VendasPeriodoTool' => [VendasPeriodoTool::class],
]);

it('UC-JANA-L1-09 — a saída da tool %s passa pelo PiiRedactor', function (string $classe) {
    // Espião: registra a chamada e devolve um marcador, para provar que o JSON que vai ao
    // provedor é o que saiu do redator (e não o array cru do service).
    $espiao = new class extends PiiRedactor {
        public int $chamadas = 0;

        public function redactArray(array $data, string $mode = 'placeholder'): array
        {
            $this->chamadas++;

            return ['saiu_do_redator' => true];
        }
    };
    app()->instance(PiiRedactor::class, $espiao);

    $json = (string) (new $classe(98, null))->handle(new ToolRequest([]));

    expect($espiao->chamadas)->toBe(1);
    expect(json_decode($json, true))->toBe(['saiu_do_redator' => true]);
})->with('dcs_tools_brief');

it('UC-JANA-L1-10 — o advisor de próxima pergunta não leva documento ao provedor', function () {
    config([
        'copiloto.advisor_questions.enabled' => true,
        'copiloto.advisor_questions.max_por_persona' => 2,
        'copiloto.advisor_questions.personas' => [
            ['key' => 'eliana', 'label' => 'Fiscal / financeiro', 'foco' => 'inadimplência'],
        ],
    ]);

    $snapshot = ['sources' => [
        'vendas' => ['mes_corrente' => ['total' => 10.0]],
        'inadimplencia' => [
            'total_devido_atrasado' => 5.0,
            'clientes_inadimplentes_count' => 1,
            'top_5_devedores' => [['name' => 'Cliente Teste ' . DCS_EMAIL . ' CPF ' . DCS_CPF, 'devido' => 5.0]],
        ],
        'tickets' => ['total_unread_business' => 0, 'top_5' => []],
        'nfe' => ['rejeitadas_30d' => 0],
        'oportunidades' => ['reativacao_candidatos' => [], 'combo_candidatos' => []],
    ]];

    $svc = new class($snapshot) extends ProximaPerguntaService {
        /** @param array<string,mixed> $snap */
        public function __construct(private array $snap) {}

        protected function snapshot(int $businessId): array
        {
            return $this->snap;
        }
    };

    Ai::fakeAgent(ProximaPerguntaAgent::class, [['blocos' => []]]);

    $svc->gerarBloco(98, 'Empresa Teste ' . DCS_EMAIL);

    ProximaPerguntaAgent::assertPrompted(fn (AgentPrompt $p) => $p->contains('[REDACTED:CPF]'));
    ProximaPerguntaAgent::assertNotPrompted(fn (AgentPrompt $p) => $p->contains(DCS_CPF) || $p->contains(DCS_EMAIL));
});

it('UC-JANA-L1-11 — a síntese do KB não leva documento ao provedor', function () {
    Ai::fakeAgent(KbAnswerAgent::class, ["Resposta: ok\nCitações: -\nConfiança: baixa"]);

    app(KbAnswerService::class)->synthesize(
        'O que fazer com o cliente de CPF ' . DCS_CPF . '?',
        "### Fonte #1\nContato: " . DCS_EMAIL,
    );

    KbAnswerAgent::assertPrompted(fn (AgentPrompt $p) => $p->contains('[REDACTED:CPF]') && $p->contains('[REDACTED:EMAIL]'));
    KbAnswerAgent::assertNotPrompted(fn (AgentPrompt $p) => $p->contains(DCS_CPF) || $p->contains(DCS_EMAIL));
});
