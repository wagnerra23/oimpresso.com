<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Caixa;

use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Modules\Jana\Services\Ai\RegistrosCitados;
use Modules\Jana\Services\Modulos\FichasAoLado;
use Stringable;

/**
 * Tool do chat da Jana: "como está o caixa da semana?" é respondido na conversa, com os números
 * (UC-JUNICA-73, como no protótipo jana-unica-page.jsx: saldo, o que entra e sai, o dia mais apertado).
 *
 * Os números são os da ficha do caixa do módulo dono ({@see FichasAoLado}, tipo `caixa`), a mesma conta
 * de `/financeiro/fluxo` e da tela ao lado (UC-JUNICA-20): a Jana não faz outra conta de caixa. A ficha
 * confere a permissão do fluxo de caixa; sem ela, a resposta é a mesma de quem não tem acesso.
 *
 * Devolve o caixa em `registros`, e a conversa oferece "Abrir ao lado"; não abre sozinha. A série dia a
 * dia da mesma ficha vai em `grafico`, e a conversa a desenha dentro da resposta (UC-JUNICA-74).
 *
 * Tier 0 ([ADR 0141]): `businessId` e `userId` vêm da conversa (constructor), nunca do pedido.
 */
class CaixaNaConversaTool implements Tool, DeclaraPermissao
{
    public function __construct(
        private readonly int $businessId,
        private readonly int $userId,
    ) {}

    /**
     * Telas ao lado ligadas na empresa (a mesma chave da tool de abrir: a resposta traz o botão "Abrir ao
     * lado") e algum módulo conectado que mostre o caixa (hoje, o Financeiro).
     */
    public static function disponivel(int $businessId): bool
    {
        if (! RegistrosCitados::ligada($businessId)) {
            return false;
        }
        foreach (app()->tagged(FichaAoLado::TAG) as $f) {
            if ($f instanceof FichaAoLado && $f->tipo() === 'caixa') {
                return true;
            }
        }

        return false;
    }

    public function description(): Stringable|string
    {
        return 'Diz como está o caixa da empresa: o saldo nas contas hoje, quanto entra e quanto sai nos próximos dias, '
            .'o dia mais apertado, o saldo no fim do prazo e o total em aberto a receber e a pagar. Use quando a pessoa perguntar do '
            .'caixa, do saldo, do que entra e sai ou do que tem a receber e a pagar (ex.: "como está o caixa da semana?", "quanto tenho a receber?", "quanto entra nos próximos 15 dias?"). Prazo em dias, '
            .'de 7 a 30; sem prazo dito, 7. Responda na conversa com os números que vierem, sem abrir tela.';
    }

    public function handle(Request $request): Stringable|string
    {
        $dias = is_numeric($request['dias'] ?? null) ? (int) $request['dias'] : 7;
        $usuario = User::query()->where('business_id', $this->businessId)->find($this->userId);
        $resposta = $usuario === null ? self::semAcesso() : $this->ver($usuario, $dias);

        return json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public function ver(Authorizable $usuario, int $dias): array
    {
        $dias = max(7, min(30, $dias));
        $ficha = app(FichasAoLado::class)->abrir($usuario, $this->businessId, 'caixa', $dias);
        if ($ficha === null) {
            return self::semAcesso();
        }

        return [
            'ok' => true,
            'titulo' => $ficha->titulo,
            'numeros' => array_column($ficha->campos, 'valor', 'rotulo'),
            'registros' => [['tipo' => 'caixa', 'id' => $dias]],
            'lembrete' => 'Responda aqui na conversa, em até três frases, com estes números exatamente como vieram: '
                .'o saldo, o que entra e o que sai, e o dia mais apertado; ou, se a pergunta foi essa, o total a receber e a pagar. Não invente número que não veio. '
                .'Não diga que abriu tela nem descreva o gráfico: ele já aparece embaixo da resposta.',
        ] + (count($ficha->serie) > 1 ? ['grafico' => ['titulo' => 'Saldo previsto, dia a dia', 'serie' => $ficha->serie]] : []);
    }

    /** @return array<string, mixed> */
    private static function semAcesso(): array
    {
        return ['ok' => false, 'erro' => 'Não consigo ver o caixa por aqui.'];
    }

    /** A ficha do caixa confere `financeiro.dashboard.view` para a pessoa da conversa. */
    public function permission(): string
    {
        return 'financeiro.dashboard.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'dias' => $schema->integer()->description('Quantos dias à frente, de 7 a 30 (a semana = 7, o mês = 30).'),
        ];
    }
}
