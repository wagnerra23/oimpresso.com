<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Rascunho;

use App\Contracts\Jana\PreencheAoLado;
use App\Services\FeatureFlagService;
use App\Services\Jana\RascunhosAoLado;
use App\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Modules\Jana\Services\Ai\RegistrosCitados;
use Stringable;

/**
 * Tool do chat da Jana: preencher uma mudança num registro e esperar a pessoa salvar na tela ao lado
 * (RUNBOOK-tela-unica §8 etapa 2 · UC-JUNICA-34/35).
 *
 * O módulo dono confere a proposta com a permissão e a regra da tela ({@see PreencheAoLado}); a tool
 * só guarda o rascunho ({@see RascunhosAoLado}) e devolve o registro em `registros`, que a conversa
 * oferece para abrir ao lado ({@see RegistrosCitados}). NADA do registro é gravado aqui: quem grava é a
 * pessoa, no Salvar da tela.
 *
 * Tier 0 ([ADR 0141]): `businessId` e `userId` vêm da conversa (constructor). O schema não tem campo de
 * empresa nem de usuário; a permissão é a da pessoa da conversa, conferida pelo módulo.
 */
class PreencherAoLadoTool implements Tool, DeclaraPermissao
{
    /** Chave por empresa, além das telas ao lado ({@see RegistrosCitados::ligada}). */
    public const CHAVE = 'useJanaRascunhoAoLado';

    public function __construct(
        private readonly int $businessId,
        private readonly int $userId,
    ) {}

    /** Ligada para a empresa: esta chave e as telas ao lado. */
    public static function ligada(int $businessId): bool
    {
        return RegistrosCitados::ligada($businessId)
            && app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId]);
    }

    public function description(): Stringable|string
    {
        $tipos = array_map(fn (PreencheAoLado $p) => "{$p->tipo()} ({$p->campos()})", self::modulos());

        return 'Preenche uma mudança num registro e abre a tela dele ao lado da conversa, com o antes e o '
            .'depois marcados, para a pessoa conferir e tocar em Salvar. Use quando a pessoa pedir para mudar '
            .'um registro (ex.: "manda a OS 12 para produção"). Passe o tipo, o número do registro como ela '
            .'falou e cada campo com o valor novo. Tipos e campos aceitos: '.implode('; ', $tipos).'. '
            .'NADA é gravado por esta ferramenta: nunca diga que mudou ou salvou; diga que preencheu e que '
            .'ela confere e salva na tela ao lado. Se a ferramenta devolver um erro, repasse com as palavras dela.';
    }

    public function handle(Request $request): Stringable|string
    {
        $tipo = is_string($request['tipo'] ?? null) ? $request['tipo'] : '';
        $referencia = is_scalar($request['registro'] ?? null) ? mb_substr((string) $request['registro'], 0, 40) : '';
        $pedido = [];
        foreach ((array) ($request['mudancas'] ?? []) as $m) {
            if (is_array($m) && is_string($m['campo'] ?? null) && is_scalar($m['valor'] ?? null)) {
                $pedido[$m['campo']] = (string) $m['valor'];
            }
        }
        $motivo = is_string($request['motivo'] ?? null) ? $request['motivo'] : null;

        return json_encode($this->preencher($tipo, $referencia, $pedido, $motivo), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, string>  $pedido
     * @return array<string, mixed>
     */
    public function preencher(string $tipo, string $referencia, array $pedido, ?string $motivo): array
    {
        $usuario = User::query()->where('business_id', $this->businessId)->find($this->userId);
        $modulo = collect(self::modulos())->first(fn (PreencheAoLado $p) => $p->tipo() === $tipo);
        if ($usuario === null || $modulo === null || ! self::ligada($this->businessId)) {
            return ['ok' => false, 'erro' => 'Não consigo preencher esse tipo de registro por aqui.'];
        }
        $id = $modulo->achar($this->businessId, $referencia);
        if ($id === null) {
            return ['ok' => false, 'erro' => "Não achei um registro só com \"{$referencia}\". Pergunte o número completo."];
        }
        $proposta = $modulo->propor($usuario, $this->businessId, $id, $pedido);
        if (! $proposta['ok']) {
            return ['ok' => false, 'erro' => $proposta['erro']];
        }

        $rascunho = app(RascunhosAoLado::class)->guardar($this->businessId, $this->userId, $tipo, $id, $proposta['campos'], $motivo);

        return [
            'ok' => true,
            'rascunho' => $rascunho,
            'mudancas' => array_map(fn (array $c) => "{$c['rotulo']}: {$c['de_rotulo']} → {$c['para_rotulo']}", $proposta['campos']),
            'registros' => [['tipo' => $tipo, 'id' => $id]],
            // O que a tela não sabe desfazer depois de salvo (UC-JUNICA-38): a Jana avisa antes do Salvar.
            'sem_volta' => array_values(array_filter(array_map(fn (array $c) => $c['sem_volta'] ?? null, $proposta['campos']))),
            'lembrete' => 'Nada foi gravado. Diga o que você preencheu e que a pessoa confere e toca em Salvar na tela ao lado. '
                .'Se houver `sem_volta`, diga isso antes: depois de salvo, não tem como desfazer.',
        ];
    }

    /** O dado é o do módulo dono, que confere a permissão da pessoa da conversa (hoje: a etapa da OS). */
    public function permission(): string
    {
        return 'comvis.os.update_status';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tipo' => $schema->string()->description('Tipo do registro (ex.: "os_grafica").')->required(),
            'registro' => $schema->string()->description('Número do registro como a pessoa falou (ex.: "12", "OS-2026-00012").')->required(),
            'mudancas' => $schema->array()->items($schema->object([
                'campo' => $schema->string()->description('Campo a mudar (ex.: "etapa").')->required(),
                'valor' => $schema->string()->description('Valor novo, com o código do campo (ex.: "producao").')->required(),
            ]))->required(),
            'motivo' => $schema->string()->description('Uma frase dizendo por que, com as palavras da pessoa.')->nullable(),
        ];
    }

    /** @return list<PreencheAoLado> */
    private static function modulos(): array
    {
        return array_values(array_filter(iterator_to_array(app()->tagged(PreencheAoLado::TAG), false), fn ($p) => $p instanceof PreencheAoLado));
    }
}
