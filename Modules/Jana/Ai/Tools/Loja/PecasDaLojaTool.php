<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Loja;

use App\BusinessLocation;
use App\Services\Loja\MaisVendidas;
use App\Services\Loja\PerguntasDeVenda;
use App\Services\Loja\RegrasDaLoja;
use App\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Stringable;

/**
 * Tool do chat da Jana: "o que mais vendeu no fim de semana, por tamanho?" respondido com o vendido e o saldo de verdade
 * (UC-VLOJ-577 e 578). A conta é a da tela Mais vendidas, e a tool só existe com a chave dela (`mais_vendidas_por_tamanho`).
 *
 * Tier 0 ([ADR 0141]): `businessId` e `userId` vêm da conversa (constructor), nunca do pedido. As lojas são as que a pessoa
 * pode ver; a permissão é a do relatório de estoque, conferida a cada pergunta. Só leitura.
 */
class PecasDaLojaTool implements DeclaraPermissao, Tool
{
    public function __construct(private readonly int $businessId, private readonly int $userId) {}

    public static function disponivel(int $businessId): bool
    {
        return app(RegrasDaLoja::class)->ligada($businessId, MaisVendidas::REGRA);
    }

    public function description(): Stringable|string
    {
        return 'Diz quais peças venderam e quanto há em estoque, por peça, tamanho, cor, coleção ou categoria, no período pedido. '
            .'Use quando a pessoa perguntar o que mais vendeu, que tamanho vende mais, como vai uma coleção, ou se tem uma peça ou tamanho '
            .'(ex.: "o que mais vendeu no fim de semana, por tamanho?", "tem calça 42?"). Responda com os números que vierem.';
    }

    public function handle(Request $request): Stringable|string
    {
        $usuario = User::query()->where('business_id', $this->businessId)->find($this->userId);
        $resposta = $usuario === null || ! $usuario->can($this->permission()) || ! self::disponivel($this->businessId)
            ? ['ok' => false, 'erro' => 'Não consigo ver as vendas por peça por aqui.'] : $this->ver($usuario, $request->all());

        return json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $pedido @return array<string, mixed> */
    private function ver(User $usuario, array $pedido): array
    {
        $texto = fn (string $campo): ?string => is_string($pedido[$campo] ?? null) && trim($pedido[$campo]) !== '' ? mb_substr(trim($pedido[$campo]), 0, 80) : null;
        $permitidas = $usuario->permitted_locations($this->businessId);
        $lojas = BusinessLocation::query()->where('business_id', $this->businessId)->when($permitidas !== 'all', fn ($q) => $q->whereIn('id', (array) $permitidas))->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n);
        if (($loja = $texto('loja')) !== null) {
            $achadas = $lojas->filter(fn (string $n) => mb_stripos($n, $loja) !== false);
            if ($achadas->isEmpty()) {
                return ['ok' => false, 'erro' => 'Não achei essa loja entre as que você vê.', 'lojas' => $lojas->values()->all()];
            }
            $lojas = $achadas;
        }
        $por = in_array($pedido['agrupar_por'] ?? null, PerguntasDeVenda::AGRUPAR, true) ? (string) $pedido['agrupar_por'] : 'peca';
        [$de, $ate] = PerguntasDeVenda::periodo((string) ($texto('periodo') ?? ''), $texto('de'), $texto('ate'));
        $r = app(PerguntasDeVenda::class)->responder($this->businessId, array_map('intval', $lojas->keys()->all()), $de, $ate, $por, ['peca' => $texto('peca'), 'tamanho' => $texto('tamanho'), 'colecao' => $texto('colecao')]);

        return ['ok' => true, 'periodo' => $de->format('d/m/Y').' a '.$ate->format('d/m/Y'), 'lojas' => $lojas->values()->all(), 'agrupado_por' => $por, 'total' => $r['total'], 'linhas' => $r['linhas'], 'outras_linhas' => $r['outras'],
            'lembrete' => 'Diga o período e use só estes números: "vendidas" já desconta o devolvido, "valor" é em reais e "saldo" é o estoque de agora. Se não vier linha, diga que não achou, sem supor o motivo.'];
    }

    public function permission(): string
    {
        return 'stock_report.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'periodo' => $schema->string()->enum(PerguntasDeVenda::PERIODOS)->description('O período da pergunta. Sem período dito, ultimos_7_dias.'),
            'de' => $schema->string()->description('Começo, AAAA-MM-DD, só quando a pessoa disser datas.'),
            'ate' => $schema->string()->description('Fim, AAAA-MM-DD, junto com "de".'),
            'agrupar_por' => $schema->string()->enum(PerguntasDeVenda::AGRUPAR)->description('Como somar. "por tamanho" = tamanho; "qual peça e tamanho" = peca_e_tamanho.'),
            'peca' => $schema->string()->description('Parte do nome da peça, se a pessoa disser (ex.: calça).'),
            'tamanho' => $schema->string()->description('O tamanho, se a pessoa disser (ex.: 42, GG).'),
            'colecao' => $schema->string()->description('Parte do nome da coleção, se a pessoa disser.'),
            'loja' => $schema->string()->description('Parte do nome da loja, se a pessoa disser.'),
        ];
    }
}
