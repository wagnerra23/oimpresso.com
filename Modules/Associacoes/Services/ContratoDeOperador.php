<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\AceiteContratoOperador;
use Modules\Associacoes\Entities\Associacao;

/**
 * Termo de operador LGPD entre a plataforma e cada associação (US-ASSOC-006 · ADR 0463 D1 · ADR 0469 D1).
 *
 * Mecanismo, não texto jurídico: o termo tem versão, o aceite guarda quem aceitou, quando, a versão e o
 * hash do texto aceito, e uma versão nova pede aceite de novo sem apagar o anterior. O texto abaixo
 * é MINUTA: reproduz só o que as ADRs já decidem (a associação é controladora, a plataforma é
 * operadora, a plataforma só lê números) e está marcado para revisão jurídica. Nenhuma cláusula nova.
 */
final class ContratoDeOperador
{
    public const VERSAO = '2026-12-04-minuta';

    public const AVISO_MINUTA = 'MINUTA — revisão jurídica pendente.';

    /** @return list<string> os parágrafos do termo, copiados das ADRs 0463 D1 e 0469 D1/D4/D6 */
    public static function texto(): array
    {
        return [
            self::AVISO_MINUTA,
            'A associação é a controladora dos dados dos seus associados. A plataforma (oimpresso) é a operadora: opera o sistema para a associação (ADR 0463 D1 e ADR 0469 D1).',
            'Cada associação é uma empresa própria no sistema; os dados de uma não aparecem para outra (ADR 0463 D1 e ADR 0464).',
            'A plataforma vê de cada associação só números somados (associados ativos, planos, pendências), nunca nome de associado nem dado de saúde (ADR 0469 D4).',
            'A plataforma entra na empresa da associação só para suporte, pelo Modo Suporte, e o acesso fica registrado (ADR 0469 D6 e ADR 0305).',
        ];
    }

    public static function hash(): string
    {
        return hash('sha256', self::VERSAO."\n".implode("\n", self::texto()));
    }

    /** @return array{versao: string, aceito: bool, aceito_em: string|null, aceito_por: string|null, versao_aceita: string|null} */
    public function situacao(int $businessId, int $associacaoId): array
    {
        /** @var AceiteContratoOperador|null $ultimo */
        $ultimo = AceiteContratoOperador::withoutGlobalScopes() // SUPERADMIN: leitura pela empresa explícita (tela da plataforma lê várias).
            ->where('business_id', $businessId)->where('associacao_id', $associacaoId)
            ->orderByDesc('aceito_em')->first();

        return [
            'versao' => self::VERSAO,
            'aceito' => $ultimo !== null && $ultimo->versao === self::VERSAO,
            'aceito_em' => $ultimo?->aceito_em?->format('Y-m-d H:i'),
            'aceito_por' => $ultimo?->aceito_por_nome,
            'versao_aceita' => $ultimo?->versao,
        ];
    }

    /** Aceita a versão atual. Aceitar de novo a mesma versão não duplica (fica o primeiro aceite). */
    public function aceitar(Associacao $a, Authenticatable $user): AceiteContratoOperador
    {
        $nome = trim(((string) $user->getAttribute('first_name')).' '.((string) $user->getAttribute('last_name')));

        return AceiteContratoOperador::withoutGlobalScopes() // SUPERADMIN: associação já alcançada pelo controller.
            ->firstOrCreate(
                ['business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->id, 'versao' => self::VERSAO],
                [
                    'texto_sha256' => self::hash(),
                    'aceito_por' => (int) $user->getAuthIdentifier(),
                    'aceito_por_nome' => $nome !== '' ? $nome : 'Usuário '.(int) $user->getAuthIdentifier(),
                    'aceito_em' => now(),
                ],
            );
    }

    /**
     * Situação por ficha da plataforma, para a tela de empresas: o aceite mora na empresa da associação.
     *
     * @param  array<int, int|null>  $empresaPorFicha  id da ficha => empresa_id da associação
     * @return array<int, array{aceito: bool, aceito_em: string|null, versao_aceita: string|null}>
     */
    public function porFicha(array $empresaPorFicha): array
    {
        $empresas = array_values(array_filter(array_map('intval', array_values($empresaPorFicha))));
        if ($empresas === []) {
            return [];
        }
        $ultimos = AceiteContratoOperador::withoutGlobalScopes() // SUPERADMIN: só a plataforma chama (tela de empresas), e só lê data/versão.
            ->whereIn('business_id', $empresas)->orderBy('aceito_em')->get(['business_id', 'versao', 'aceito_em'])
            ->keyBy('business_id');
        $out = [];
        foreach ($empresaPorFicha as $ficha => $empresa) {
            $u = $empresa !== null ? ($ultimos[(int) $empresa] ?? null) : null;
            $out[(int) $ficha] = [
                'aceito' => $u !== null && $u->versao === self::VERSAO,
                'aceito_em' => $u?->aceito_em?->format('Y-m-d'),
                'versao_aceita' => $u?->versao,
            ];
        }

        return $out;
    }

    /** A ficha da associação na empresa atual (a empresa da associação tem uma só). */
    public function fichaDaEmpresa(int $businessId): ?Associacao
    {
        /** @var Associacao|null $a */
        $a = Associacao::query()->where('business_id', $businessId)->orderBy('id')->first();

        return $a;
    }

    public function nomeDaAssociacao(int $businessId, int $id): ?string
    {
        $n = DB::table('assoc_associacoes')->where('business_id', $businessId)->where('id', $id)->value('nome');

        return is_string($n) ? $n : null;
    }
}
