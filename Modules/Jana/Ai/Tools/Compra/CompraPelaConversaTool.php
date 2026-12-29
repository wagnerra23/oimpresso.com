<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Compra;

use App\Services\Jana\CompraNovaDaJana;
use App\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Ai\Tools\Rascunho\PreencherAoLadoTool;
use Modules\Jana\Contracts\DeclaraPermissao;
use Stringable;

/**
 * Tool do chat da Jana: a compra pedida na conversa ("compra 2 rolos de lona da Lonas do Sul"), preenchida na tela de
 * compra ao lado para a pessoa conferir e salvar (UC-JUNICA-36: estoque · UC-PURCRE-22).
 *
 * A Jana só passa o que a pessoa FALOU: o fornecedor e, por item, o produto e a quantidade. Quem acha os nomes no
 * cadastro e guarda o rascunho é {@see CompraNovaDaJana::pelaConversa}; o custo e o total são os da tela (regra
 * mestre de valor e estoque). `abrir` leva o rascunho e a conversa abre a compra ao lado. Nada é gravado nem enviado
 * ao fornecedor por aqui: a compra só nasce no Salvar da tela.
 *
 * Tier 0 ([ADR 0141]): `businessId` e `userId` vêm da conversa (constructor). O schema não tem campo de empresa, de
 * usuário nem de preço; se o LLM mandar, a tool ignora.
 */
class CompraPelaConversaTool implements Tool, DeclaraPermissao
{
    public function __construct(
        private readonly int $businessId,
        private readonly int $userId,
    ) {}

    /** As mesmas chaves da Jana que preenche ao lado ({@see PreencherAoLadoTool::ligada}). */
    public static function ligada(int $businessId): bool
    {
        return PreencherAoLadoTool::ligada($businessId);
    }

    public function description(): Stringable|string
    {
        return 'Preenche uma compra de mercadoria e abre a tela de compra ao lado da conversa, para a pessoa conferir '
            .'e tocar em Salvar compra. Use quando a pessoa pedir para comprar ou repor um produto (ex.: "compra 2 rolos '
            .'de lona da Lonas do Sul"). Passe só o que ela falou: o fornecedor (se disse) e, por item, o produto e a '
            .'quantidade. NUNCA passe nem invente preço: o custo é o do cadastro, na tela. Se a ferramenta devolver uma '
            .'pergunta, repasse. NADA é gravado nem enviado ao fornecedor: diga que preencheu e que ela confere e salva.';
    }

    public function handle(Request $request): Stringable|string
    {
        $itens = [];
        foreach ((array) ($request['itens'] ?? []) as $i) {
            if (is_array($i)) {
                // Só os campos falados; qualquer preço ou empresa que o LLM mande fica de fora.
                $itens[] = ['produto' => mb_substr((string) ($i['produto'] ?? ''), 0, 120), 'quantidade' => $i['quantidade'] ?? 1];
            }
        }
        $fornecedor = is_string($request['fornecedor'] ?? null) ? mb_substr($request['fornecedor'], 0, 150) : '';
        $usuario = User::query()->where('business_id', $this->businessId)->find($this->userId);

        return json_encode($this->pedir($usuario, $fornecedor, $itens), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<array<string, mixed>>  $itens
     * @return array<string, mixed>
     */
    public function pedir(?User $usuario, string $fornecedor, array $itens): array
    {
        if ($usuario === null || ! self::ligada($this->businessId)) {
            return ['ok' => false, 'erro' => 'Não consigo preencher compra por aqui.'];
        }
        $r = app(CompraNovaDaJana::class)->pelaConversa($usuario, $this->businessId, $fornecedor, $itens, 'Pedido na conversa');
        if (! $r['ok']) {
            return ['ok' => false, 'pergunta' => $r['pergunta']];
        }

        return [
            'ok' => true,
            'fornecedor' => $r['fornecedor'],
            'itens' => $r['itens'],
            'abrir' => ['tipo' => CompraNovaDaJana::TIPO, 'id' => $r['id']],
            'lembrete' => 'Nada foi gravado. Diga o que preencheu e que a pessoa confere o custo e toca em Salvar compra na tela ao lado. '
                .'Não diga valor: ele é o do cadastro, na tela. Nada é enviado ao fornecedor.',
        ];
    }

    /** O dado é o das compras: quem cria compra. O serviço confere de novo, para esta pessoa. */
    public function permission(): string
    {
        return 'purchase.create';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'fornecedor' => $schema->string()
                ->description('Nome do fornecedor como a pessoa falou (ex.: "Lonas do Sul"). Vazio se ela não disse.')
                ->nullable(),
            'itens' => $schema->array()->items($schema->object([
                'produto' => $schema->string()->description('Nome do produto como a pessoa falou (ex.: "lona 440g").')->required(),
                'quantidade' => $schema->number()->description('Quantas unidades (2 rolos → 2). Vazio = 1.')->nullable(),
            ]))->required(),
        ];
    }
}
