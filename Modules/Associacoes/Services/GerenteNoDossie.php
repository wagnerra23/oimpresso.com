<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;

/**
 * Dados do Gerente de Associações (plataforma) dentro do Dossiê da associação (US-ASSOC-032 · ADR 0477).
 *
 * A linha de `assoc_mapa` é da empresa da plataforma; o dossiê da associação pode rodar na empresa dela
 * (ficha própria). A leitura é restrita à linha cujo `associacao_id` é a ficha da plataforma vinculada a
 * ESTA empresa (`empresa_id` é único, ADR 0464 D2) — nunca outra.
 *
 * Regra de exposição (pedido do [W] em 2026-12-03):
 *  - todos que abrem o dossiê (superadmin ou associação Premium): liderança, oportunidades e pesquisa de
 *    nível (as leis já estão no bloco "Leis que se aplicam", da mesma Biblioteca). A pesquisa some para a
 *    associação quando o administrador ativou a entidade escolhendo NÃO compartilhar o diagnóstico
 *    (ADR 0477 D5: `interno.cliente.compartilhar_diagnostico = false`);
 *  - só o superadmin: contatos (histórico, próximo passo e pontos de prioridade) e as anotações internas
 *    (`obs`, `obsContato`, `decisao`). Esses campos nem saem do servidor para os outros.
 *
 * Os blocos são os do {@see DossieDaEntidade} (mesma leitura tolerante), com a origem
 * "Gerente de Associações (plataforma)".
 */
class GerenteNoDossie
{
    public const ORIGEM = 'Gerente de Associações (plataforma)';

    /** Blocos que a associação vê; o superadmin vê também `contatos` e `anotacoes`. */
    public const BLOCOS_DA_ASSOCIACAO = ['lideranca', 'oportunidades', 'pesquisa'];

    public function linhaDaAssociacao(Associacao $a): ?object
    {
        if (! Schema::hasTable('assoc_mapa') || ! Schema::hasColumn('assoc_mapa', 'associacao_id')) {
            return null;
        }
        // Ficha da plataforma: a linha do mapa é da mesma empresa (business_id explícito, ADR 0093).
        $linha = DB::table('assoc_mapa')->where('business_id', (int) $a->business_id)->where('associacao_id', (int) $a->id)->first();
        if ($linha !== null) {
            return $linha;
        }

        $plataforma = Associacao::withoutGlobalScopes() // SUPERADMIN: só a ficha da plataforma vinculada a esta empresa (empresa_id único, ADR 0464 D2); lê id, empresa e CNPJ.
            ->where('empresa_id', (int) $a->business_id)
            ->first(['id', 'business_id', 'cnpj']);
        if ($plataforma === null || (int) $plataforma->business_id === (int) $a->business_id) {
            return null;
        }
        $da = (string) preg_replace('/\D/', '', (string) $a->cnpj);
        $dp = (string) preg_replace('/\D/', '', (string) $plataforma->cnpj);
        if (strlen($da) === 14 && strlen($dp) === 14 && $da !== $dp) {
            return null;
        }

        // SUPERADMIN: linha do mapa da plataforma restrita ao associacao_id da ficha vinculada; os campos internos são filtrados em blocos().
        return DB::table('assoc_mapa')
            ->where('business_id', (int) $plataforma->business_id)
            ->where('associacao_id', (int) $plataforma->id)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $linha  linha de `assoc_mapa`
     * @return array{entidade_id: int|null, origem: string, completo: bool, blocos: list<array<string, mixed>>}
     */
    public static function blocos(array $linha, bool $superadmin, ?CarbonImmutable $hoje = null): array
    {
        $interno = EntidadesDaPlataforma::json($linha['interno'] ?? null);
        // Catálogo vazio: aqui só interessam os blocos do Gerente, não a prontidão (o dossiê da associação tem a dele).
        $montado = DossieDaEntidade::montar($linha, [], null, $hoje, ['oportunidades' => [], 'documentos' => []]);
        $porChave = [];
        foreach ($montado['blocos'] as $b) {
            $porChave[$b['chave']] = $b;
        }

        $cliente = is_array($interno['cliente'] ?? null) ? $interno['cliente'] : [];
        $compartilhaPesquisa = $superadmin || ($cliente['compartilhar_diagnostico'] ?? true) !== false;
        $blocos = [self::lideranca($interno), $superadmin ? $porChave['oportunidades'] : self::semReservadas($porChave['oportunidades'])];
        if ($compartilhaPesquisa) {
            $blocos[] = $porChave['pesquisa'];
        }
        if ($superadmin) {
            $blocos[] = $porChave['contatos'];
            $blocos[] = self::anotacoes($interno, $linha['decisao'] ?? null);
        }

        return [
            'entidade_id' => $superadmin && isset($linha['id']) ? (int) $linha['id'] : null,
            'origem' => self::ORIGEM,
            'completo' => $superadmin,
            // Mesma origem em todos; o texto "por você" e os convites para editar a ficha são da tela da plataforma.
            'blocos' => array_map(fn ($b) => [
                'origem' => 'origem: '.self::ORIGEM,
                'meta' => str_replace(' por você', '', (string) $b['meta']),
                'vazio' => $superadmin ? $b['vazio'] : 'Nada levantado no Gerente.',
            ] + $b, $blocos),
        ];
    }

    /**
     * Texto marcado "não divulgar" no Gerente (ex.: `recursos` da AGFESC) é da plataforma. Fora do
     * superadmin, a oportunidade sai inteira e fica só o aviso de que existe ([W] 2026-12-03: o dossiê
     * vira PDF levado a financiadores). Sem acento e sem caixa: "NÃO DIVULGAR", "nao-divulgar"…
     */
    public static function reservado(?string $texto): bool
    {
        $t = (string) preg_replace('/[^a-z]+/', ' ', mb_strtolower(Str::ascii((string) $texto)));

        return str_contains(' '.$t.' ', ' nao divulgar ');
    }

    /** @param array<string, mixed> $bloco @return array<string, mixed> */
    private static function semReservadas(array $bloco): array
    {
        $linhas = [];
        $reservadas = 0;
        foreach ((array) ($bloco['linhas'] ?? []) as $l) {
            $texto = implode(' ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $l));
            if (self::reservado($texto)) {
                $reservadas++;

                continue;
            }
            $linhas[] = $l;
        }
        if ($reservadas > 0) {
            $linhas[] = ['titulo' => $reservadas === 1 ? '1 oportunidade reservada, veja com a plataforma' : $reservadas.' oportunidades reservadas, veja com a plataforma',
                'sub' => null, 'selo' => 'reservada', 'variante' => 'neutral'];
        }

        return ['linhas' => $linhas] + $bloco;
    }

    /** @param array<string, mixed> $interno @return array<string, mixed> */
    private static function lideranca(array $interno): array
    {
        $lider = PrioridadeDaEntidade::texto(is_scalar($interno['lider'] ?? null) ? $interno['lider'] : null);
        $conhecida = PrioridadeDaEntidade::liderancaIdentificada($lider);
        $linhas = $lider !== null
            ? [['titulo' => 'Liderança', 'sub' => $lider, 'selo' => $conhecida ? 'conhecida' : 'a confirmar', 'variante' => $conhecida ? 'neutral' : 'warning']]
            : [];

        return ['chave' => 'lideranca', 'titulo' => 'Liderança', 'meta' => $lider !== null ? 'levantada' : 'não levantada', 'origem' => 'ficha da entidade',
            'linhas' => $linhas, 'vazio' => 'A liderança não foi levantada no Gerente.', 'nota' => null];
    }

    /** Só superadmin: observações e decisão internas. @param array<string, mixed> $interno @return array<string, mixed> */
    private static function anotacoes(array $interno, mixed $decisao): array
    {
        $linhas = [];
        foreach (['obs' => 'Observações', 'obsContato' => 'Observação do contato'] as $k => $rotulo) {
            $t = is_scalar($interno[$k] ?? null) ? PrioridadeDaEntidade::texto($interno[$k]) : null;
            if ($t !== null) {
                $linhas[] = ['titulo' => $rotulo, 'sub' => $t, 'selo' => 'interno', 'variante' => 'neutral'];
            }
        }
        if (is_string($decisao) && $decisao !== '') {
            $linhas[] = ['titulo' => 'Decisão', 'sub' => $decisao === 'nao_contatar' ? 'Não contatar' : ($decisao === 'descartada' ? 'Descartada' : $decisao), 'selo' => 'fora da fila', 'variante' => 'warning'];
        }

        return ['chave' => 'anotacoes', 'titulo' => 'Anotações internas', 'meta' => 'só o administrador vê', 'origem' => 'anotações internas',
            'linhas' => $linhas, 'vazio' => 'Nenhuma anotação interna.', 'nota' => null];
    }
}
