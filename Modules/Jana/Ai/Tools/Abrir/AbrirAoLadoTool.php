<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Abrir;

use App\Contracts\Jana\EncontraAoLado;
use App\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Modules\Jana\Services\Ai\RegistrosCitados;
use Modules\Jana\Services\Modulos\EncontrarAoLado;
use Stringable;

/**
 * Tool do chat da Jana: a pessoa pede um registro ("mostra a OS 123") e a tela dele abre ao lado da
 * conversa (RUNBOOK-tela-unica §8 · UC-JUNICA-31).
 *
 * O módulo dono acha ({@see EncontraAoLado}) e a ficha confere de novo ({@see EncontrarAoLado}). Um só:
 * devolve `abrir`, e a conversa abre a tela sozinha ({@see RegistrosCitados}). Mais de um: devolve a lista
 * curta em `registros` (viram botões) e manda perguntar qual; nunca escolhe. Nenhum: "não encontrei", sem
 * dizer se não existe, é de outra empresa ou a pessoa não pode ver. Abrir não muda nada.
 *
 * Tier 0 ([ADR 0141]): `businessId` e `userId` vêm da conversa (constructor), nunca do pedido.
 */
class AbrirAoLadoTool implements Tool, DeclaraPermissao
{
    public function __construct(
        private readonly int $businessId,
        private readonly int $userId,
    ) {}

    /** Telas ao lado ligadas e algum módulo que acha registro pelo pedido. */
    public static function disponivel(int $businessId): bool
    {
        return RegistrosCitados::ligada($businessId) && EncontrarAoLado::modulos() !== [];
    }

    public function description(): Stringable|string
    {
        $tipos = array_map(fn (EncontraAoLado $m) => $m->comoPedir(), EncontrarAoLado::modulos());

        return 'Abre ao lado da conversa a tela de um registro que a pessoa pediu para ver (ex.: "mostra a OS 123", '
            .'"abre a OS do João"). Passe o tipo e o pedido com as palavras dela. Tipos: '.implode('; ', $tipos).'. '
            .'Se vier um só, a tela já abriu: diga isso em uma frase. Se vierem vários, pergunte qual, citando a lista; '
            .'nunca escolha por ela. Se não encontrar, diga só que não encontrou. Abrir não muda nada no registro.';
    }

    public function handle(Request $request): Stringable|string
    {
        $tipo = is_string($request['tipo'] ?? null) ? $request['tipo'] : '';
        $pedido = is_scalar($request['pedido'] ?? null) ? mb_substr((string) $request['pedido'], 0, 80) : '';

        return json_encode($this->abrir($tipo, $pedido), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public function abrir(string $tipo, string $pedido): array
    {
        $usuario = User::query()->where('business_id', $this->businessId)->find($this->userId);
        if ($usuario === null || ! RegistrosCitados::ligada($this->businessId)) {
            return ['ok' => false, 'erro' => 'Não encontrei.'];
        }
        $achados = app(EncontrarAoLado::class)->procurar($usuario, $this->businessId, $tipo, $pedido);
        if ($achados === []) {
            return ['ok' => false, 'erro' => 'Não encontrei.'];
        }
        $registros = array_map(fn (array $a) => ['tipo' => $a['tipo'], 'id' => $a['id']], $achados);
        if (count($achados) === 1) {
            return [
                'ok' => true,
                'aberto' => $achados[0]['titulo'],
                'abrir' => $registros[0],
                'lembrete' => 'A tela já abriu ao lado. Diga isso em uma frase.',
            ];
        }

        return [
            'ok' => true,
            'varios' => array_column($achados, 'titulo'),
            'registros' => $registros,
            'lembrete' => 'Há mais de um. Pergunte qual, citando a lista; os botões para abrir já aparecem na conversa.',
        ];
    }

    /** O dado é o do módulo dono, que confere a permissão da pessoa da conversa (hoje: a OS e o orçamento da gráfica; cada achador confere a sua). */
    public function permission(): string
    {
        return 'comvis.os.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tipo' => $schema->string()->description('Tipo do registro (ex.: "os_grafica").')->required(),
            'pedido' => $schema->string()->description('O que a pessoa pediu, com as palavras dela (ex.: "OS 123", "do João").')->required(),
        ];
    }
}
