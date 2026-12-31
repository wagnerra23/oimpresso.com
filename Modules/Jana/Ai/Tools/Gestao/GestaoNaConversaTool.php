<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Gestao;

use App\Services\Gestao\FuncoesDaGestao;
use App\Services\Gestao\LucroPorCliente;
use App\Services\Gestao\Metas;
use App\Services\Gestao\PainelDoDono;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Stringable;

/**
 * Tool do chat da Jana: "quanto lucrei?", "por que o mês mudou?", "como estão as metas?" e "quem
 * esqueceu de bater o ponto?", com os números das telas de Gestão.
 *
 * A conta é a do serviço da tela, nunca outra. Cada assunto confere a função ligada na empresa e a
 * permissão da pessoa da conversa; sem uma delas, a resposta é que não dá para ver por aqui.
 * Só leitura: o ponto esquecido vem com a justificativa sugerida, e quem pede é a pessoa.
 *
 * Tier 0 (ADR 0141): `businessId` e `userId` vêm da conversa, nunca do pedido.
 */
class GestaoNaConversaTool implements Tool, DeclaraPermissao
{
    public const ASSUNTOS = ['lucro', 'o_que_mudou', 'vendas', 'metas', 'ponto_esquecido'];

    public function __construct(
        private readonly int $businessId,
        private readonly int $userId,
    ) {}

    /** Só na empresa que ligou alguma função que esta tool lê. */
    public static function disponivel(int $businessId): bool
    {
        $f = app(FuncoesDaGestao::class)->todas($businessId);

        return $f['lucro_cliente'] || $f['painel'] || $f['metas'];
    }

    public function description(): Stringable|string
    {
        return 'Consulta a gestão da empresa. Assuntos: lucro (receita e lucro do mês, por cliente), o_que_mudou (por que o mês está '
            .'diferente do anterior, com os lançamentos), vendas (vendido no mês, ritmo e previsão), metas (quanto falta), '
            .'ponto_esquecido (dia com marcação faltando e a justificativa sugerida). Mês no formato AAAA-MM; sem mês, o atual. '
            .'Cite os números e os lançamentos exatamente como vierem.';
    }

    public function handle(Request $request): Stringable|string
    {
        $assunto = (string) ($request['assunto'] ?? '');
        $mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($request['mes'] ?? '')) ? (string) $request['mes'] : null;

        return json_encode($this->ver($assunto, $mes), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public function ver(string $assunto, ?string $mes): array
    {
        $u = User::query()->where('business_id', $this->businessId)->find($this->userId);
        $funcoes = app(FuncoesDaGestao::class)->todas($this->businessId);
        $agora = CarbonImmutable::now();
        $de = $mes ? CarbonImmutable::parse("{$mes}-01") : $agora->startOfMonth();
        // Mês passado inteiro; o atual, até hoje.
        $dia = $de->isSameMonth($agora) ? $agora : $de->endOfMonth();
        $painel = app(PainelDoDono::class);
        if ($u === null) {
            return self::semAcesso();
        }

        $dados = match ($assunto) {
            'lucro' => $funcoes['lucro_cliente'] && $u->can('profit_loss_report.view') && app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve($this->businessId, $u) ? $this->lucro($u, $de, $dia) : null,
            'o_que_mudou' => $funcoes['painel'] && $u->can('profit_loss_report.view') && PainelDoDono::somaTudo($u) ? ['mudou' => $painel->oQueMudou($this->businessId, $dia, PainelDoDono::lojasDe($u))] : null,
            'vendas' => $funcoes['painel'] && $u->can('dashboard.data') ? $painel->vendas($this->businessId, $dia, PainelDoDono::lojasDe($u)) : null,
            'metas' => $funcoes['metas'] ? ['metas' => array_map(fn ($m) => array_intersect_key($m, array_flip(['titulo', 'de', 'alvo', 'realizado', 'falta', 'pct', 'no_ritmo', 'previsao'])), app(Metas::class)->doMes($u, $de))] : null,
            'ponto_esquecido' => $funcoes['painel'] ? ['dias' => $painel->equipeHoje($u, $agora)['marcacao_faltando']] : null,
            default => null,
        };

        return $dados === null ? self::semAcesso() : ['ok' => true, 'periodo' => ['de' => $de->toDateString(), 'ate' => $dia->toDateString()]] + $dados;
    }

    /** @return array<string, mixed> */
    private function lucro(User $u, CarbonImmutable $de, CarbonImmutable $ate): array
    {
        $r = app(LucroPorCliente::class)->noPeriodo($this->businessId, $de, $ate, null, PainelDoDono::lojasDe($u), $u->can('essentials.view_all_payroll'));
        $linha = fn (array $c) => ['cliente' => $c['nome'], 'receita' => $c['receita'], 'lucro' => $c['lucro']];

        return [
            'receita' => $r['receita'], 'lucro' => $r['lucro'],
            'maiores_lucros' => array_map($linha, array_slice($r['clientes'], 0, 5)),
            'no_prejuizo' => array_map($linha, array_slice(array_values(array_filter($r['clientes'], fn ($c) => $c['prejuizo'])), 0, 5)),
            'lembrete' => 'É o lucro das vendas e mensalidades menos o custo do vendido, as horas e os custos diretos. Despesas gerais não entram.'
                .($r['so_vendas'] ? ' Aqui só entram as vendas das lojas desta pessoa, sem mensalidade, horas nem custo direto.' : '')
                .($r['custo_das_horas'] || $r['so_vendas'] ? '' : ' O custo das horas ficou de fora, porque esta pessoa não vê a folha.'),
        ];
    }

    /** @return array<string, mixed> */
    private static function semAcesso(): array
    {
        return ['ok' => false, 'erro' => 'Não consigo ver isso por aqui: a função não está ligada ou você não tem acesso.'];
    }

    /** O assunto mais restrito; `ver` confere o de cada um para a pessoa da conversa. */
    public function permission(): string
    {
        return 'profit_loss_report.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'assunto' => $schema->string()->enum(self::ASSUNTOS)->description('O que consultar.')->required(),
            'mes' => $schema->string()->description('Mês AAAA-MM. Em branco, o mês atual.'),
        ];
    }
}
