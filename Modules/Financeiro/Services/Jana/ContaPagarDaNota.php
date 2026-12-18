<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\Contracts\Jana\NotaParaLancar;
use App\Services\Jana\RascunhosAoLado;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Financeiro\Models\Titulo;

/**
 * A conta a pagar que a Jana preencheu com a foto de uma nota (UC-JUNICA-65), aberta na "Nova conta a pagar" da
 * Visão Unificada para a pessoa conferir e salvar. O Salvar é o mesmo `POST /financeiro/unificado`, que valida tudo
 * de novo; até lá nada é gravado em `fin_titulos`.
 *
 * O rascunho fica em `jana_rascunhos` (tipo {@see self::TIPO}, `registro_id` 0: a conta ainda não existe), com UM
 * campo `conta`: fornecedor, valor, vencimento e a observação com o número e a data da nota.
 *
 * O VALOR vem da nota lida e vai para o campo da tela, onde a pessoa confere antes de salvar: é o que está escrito
 * no papel, não uma conta do sistema. Valor fora do que a tela aceita não entra (a pessoa digita).
 */
final class ContaPagarDaNota implements FichaAoLado, NotaParaLancar
{
    public const TIPO = 'conta_pagar_da_nota';

    private const VALOR_MAXIMO = 9999999999.99;

    public function tipo(): string
    {
        return self::TIPO;
    }

    public function disponivelPara(Authorizable $usuario, int $businessId): bool
    {
        return $businessId > 0
            && $usuario->can('financeiro.dashboard.view')
            && in_array('pagar', Titulo::tiposVisiveisPara($usuario), true);
    }

    public function guardar(Authorizable $usuario, int $businessId, array $nota): array
    {
        $userId = self::idDe($usuario);
        if ($userId <= 0 || ! $this->disponivelPara($usuario, $businessId)) {
            return ['ok' => false, 'erro' => 'Você não lança contas a pagar nesta empresa.'];
        }
        $fornecedor = mb_substr(trim((string) ($nota['fornecedor'] ?? '')), 0, 255);
        $valor = round((float) ($nota['valor_total'] ?? 0), 2);
        if ($fornecedor === '' || $valor < 0.01 || $valor > self::VALOR_MAXIMO) {
            return ['ok' => false, 'erro' => 'Não consegui ler o fornecedor e o valor total dessa nota.'];
        }
        $emissao = self::data($nota['emissao'] ?? null);
        $numero = mb_substr(trim((string) ($nota['numero'] ?? '')), 0, 40);
        $observacoes = trim(implode(' ', array_filter([
            'Nota'.($numero !== '' ? " nº {$numero}" : '').($emissao !== null ? ', emitida em '.$emissao->format('d/m/Y') : '').'.',
            mb_substr(trim((string) ($nota['descricao'] ?? '')), 0, 1500),
            'Lida da foto pela Jana.',
        ])));

        $id = app(RascunhosAoLado::class)->guardar($businessId, $userId, self::TIPO, 0, [[
            'campo' => 'conta',
            'fornecedor' => $fornecedor,
            'valor_total' => $valor,
            'vencimento' => self::data($nota['vencimento'] ?? null)?->toDateString(),
            'observacoes' => mb_substr($observacoes, 0, 2000),
        ]], 'Foto de nota');

        return ['ok' => true, 'tipo' => self::TIPO, 'id' => $id];
    }

    /**
     * O rascunho aberto desta pessoa, no formato da "Nova conta a pagar", ou `null` se o id não é o rascunho
     * aberto dela nesta empresa.
     *
     * @return array{id: int, fornecedor: string, valor_total: float, vencimento: string|null, observacoes: string}|null
     */
    public function paraTela(int $businessId, int $userId, int $id): ?array
    {
        if ($businessId <= 0 || $userId <= 0 || $id <= 0) {
            return null;
        }
        $r = app(RascunhosAoLado::class)->aberto($businessId, $userId, self::TIPO, 0);
        if ($r === null || $r['id'] !== $id) {
            return null;
        }
        $c = collect($r['campos'])->firstWhere('campo', 'conta') ?? [];

        return [
            'id' => $id,
            'fornecedor' => (string) ($c['fornecedor'] ?? ''),
            'valor_total' => round((float) ($c['valor_total'] ?? 0), 2),
            'vencimento' => self::data($c['vencimento'] ?? null)?->toDateString(),
            'observacoes' => (string) ($c['observacoes'] ?? ''),
        ];
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if (! $this->disponivelPara($usuario, $businessId)) {
            return null;
        }
        $c = $this->paraTela($businessId, self::idDe($usuario), $id);
        if ($c === null) {
            return null;
        }

        return new Ficha(
            caminho: 'Finanças › Contas a pagar',
            titulo: 'Conta a pagar nova',
            campos: Ficha::campos([
                ['fornecedor', 'Fornecedor', $c['fornecedor']],
                ['valor', 'Valor', Ficha::reais($c['valor_total'])],
                ['vencimento', 'Vencimento', $c['vencimento'] !== null ? CarbonImmutable::parse($c['vencimento'])->format('d/m/Y') : 'Não lido'],
                ['situacao', 'Situação', 'Lida da foto, falta salvar'],
            ]),
            href: "/financeiro/unificado?rascunho={$id}",
            rotuloDoLink: 'Abrir em Contas a pagar',
        );
    }

    private static function idDe(Authorizable $usuario): int
    {
        return $usuario instanceof Authenticatable ? (int) $usuario->getAuthIdentifier() : 0;
    }

    /** `AAAA-MM-DD` de verdade, ou null. */
    private static function data(mixed $v): ?CarbonImmutable
    {
        if (! is_string($v) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $v);
    }
}
