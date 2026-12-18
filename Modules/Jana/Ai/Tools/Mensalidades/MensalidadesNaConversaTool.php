<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Mensalidades;

use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Modules\Jana\Services\Ai\RegistrosCitados;
use Modules\Jana\Services\Modulos\FichasAoLado;
use Stringable;

/**
 * Tool do chat da Jana: "como estão as mensalidades?" é respondido na conversa (UC-JUNICA-81):
 * assinaturas ativas, faturas do mês (pagas, em aberto, vencidas), pagas sem NFS-e e assinaturas sem
 * nota configurada. Só leitura.
 *
 * Os números são os da ficha `mensalidades` do RecurringBilling ({@see FichasAoLado}), que confere o
 * pacote `recurringbilling_module` da empresa e a permissão `recurringbilling.access` da pessoa; sem
 * eles, a resposta é a mesma de quem não tem acesso. A Jana não lê `rb_*`.
 *
 * Tier 0 (ADR 0141): `businessId` e `userId` vêm da conversa (constructor), nunca do pedido.
 */
class MensalidadesNaConversaTool implements Tool, DeclaraPermissao
{
    public function __construct(
        private readonly int $businessId,
        private readonly int $userId,
    ) {}

    /** Telas ao lado ligadas na empresa e o RecurringBilling conectado (a ficha `mensalidades`). */
    public static function disponivel(int $businessId): bool
    {
        if (! RegistrosCitados::ligada($businessId)) {
            return false;
        }
        foreach (app()->tagged(FichaAoLado::TAG) as $f) {
            if ($f instanceof FichaAoLado && $f->tipo() === 'mensalidades') {
                return true;
            }
        }

        return false;
    }

    public function description(): Stringable|string
    {
        return 'Diz como estão as mensalidades (cobrança recorrente) da empresa no mês: quantas assinaturas ativas, '
            .'quantas faturas pagas, em aberto e vencidas (com o valor), quais faturas pagas estão sem NFS-e e quais '
            .'assinaturas não têm nota configurada. Use quando a pessoa perguntar das mensalidades, assinaturas, faturas '
            .'recorrentes ou notas das mensalidades. Mês no formato AAAA-MM; sem mês dito, o mês atual. Só consulta.';
    }

    public function handle(Request $request): Stringable|string
    {
        $mes = is_string($request['mes'] ?? null) ? $request['mes'] : '';
        $usuario = User::query()->where('business_id', $this->businessId)->find($this->userId);
        $resposta = $usuario === null ? self::semAcesso() : $this->ver($usuario, $mes);

        return json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public function ver(Authorizable $usuario, string $mes = ''): array
    {
        $id = preg_match('/^(\d{4})-(\d{2})$/', $mes, $m) === 1 ? (int) ($m[1].$m[2]) : (int) Carbon::now()->format('Ym');
        $ficha = app(FichasAoLado::class)->abrir($usuario, $this->businessId, 'mensalidades', $id);
        if ($ficha === null) {
            return self::semAcesso();
        }

        return [
            'ok' => true,
            'titulo' => $ficha->titulo,
            'numeros' => array_column($ficha->campos, 'valor', 'rotulo'),
            'registros' => [['tipo' => 'mensalidades', 'id' => $id]],
            'lembrete' => 'Responda aqui na conversa, em até quatro frases, com estes números exatamente como vieram. '
                .'Se houver faturas pagas sem NFS-e ou assinaturas sem nota, diga quais. Não invente número que não veio '
                .'e não diga que emitiu, cobrou ou mudou nada: esta consulta só lê.',
        ];
    }

    /** @return array<string, mixed> */
    private static function semAcesso(): array
    {
        return ['ok' => false, 'erro' => 'Não consigo ver as mensalidades por aqui.'];
    }

    /** A ficha confere o pacote da empresa e `recurringbilling.access` para a pessoa da conversa. */
    public function permission(): string
    {
        return 'recurringbilling.access';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mes' => $schema->string()->description('Mês no formato AAAA-MM (ex.: 2026-12). Vazio = mês atual.'),
        ];
    }
}
