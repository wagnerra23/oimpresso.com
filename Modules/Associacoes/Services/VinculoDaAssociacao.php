<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;

/**
 * Vínculo entre a ficha da associação na federação e a empresa da associação (ADR 0464 D2/D3).
 *
 *  - A rede gera um CÓDIGO DE ADESÃO (vale 7 dias; o banco guarda só o sha256). A associação, na
 *    empresa dela, digita o código: é a adesão (ADR 0463 D2 — visão de rede só por adesão).
 *  - O superadmin pode vincular direto, para suporte (ADR 0464 D6).
 *  - É o ÚNICO lugar que grava `empresa_id` (coluna do #11766): a criação da empresa
 *    ({@see EmpresaDaAssociacao::criar}) também termina aqui.
 *  - Ao vincular, a empresa da associação ganha a ficha dela mesma (cópia de nome, sigla, cidade,
 *    UF, região, CNPJ, fundação e plano), que passa a ser dona das associadas de lá. Se a empresa já tinha
 *    uma ficha (usava o módulo sozinha), ela é reaproveitada; mais de uma = é rede, recusa.
 *  - Desvincular só tira o ponteiro: as associadas continuam na empresa da associação, que é a
 *    controladora delas. Nada se apaga.
 *
 * Toda leitura/escrita aqui filtra a empresa explicitamente (função de duas empresas, sem sessão
 * confiável para a outra): por isso `withoutGlobalScopes()` com o motivo ao lado.
 */
class VinculoDaAssociacao
{
    public const VALIDADE_DIAS = 7;

    /** Gera um código novo (o anterior deixa de valer). Devolve o código em claro, uma vez. */
    public function gerarCodigo(Associacao $ficha): string
    {
        if ($ficha->empresa_id !== null) {
            throw new DomainException('A associação já tem empresa vinculada.');
        }
        $codigo = strtoupper(Str::random(5).'-'.Str::random(5));
        $ficha->forceFill([
            'adesao_codigo_hash' => self::hash($codigo),
            'adesao_expira_em' => now()->addDays(self::VALIDADE_DIAS),
        ])->save();

        return $codigo;
    }

    /** A associação, na empresa dela, digita o código. Devolve a ficha da federação vinculada. */
    public function aderir(int $empresaDaAssociacao, string $codigo): Associacao
    {
        $codigo = strtoupper(trim($codigo));
        /** @var Associacao|null $ficha */
        $ficha = Associacao::withoutGlobalScopes() // SUPERADMIN: o código aponta para a ficha na empresa da federação (ADR 0464 D3).
            ->where('adesao_codigo_hash', self::hash($codigo))
            ->where('adesao_expira_em', '>', now())
            ->whereNull('empresa_id')
            ->first();
        if ($ficha === null) {
            throw new DomainException('Código inválido ou vencido. Peça um código novo à rede.');
        }

        return $this->vincular($ficha, $empresaDaAssociacao);
    }

    /** Vincula a ficha da federação à empresa da associação (adesão ou superadmin). */
    public function vincular(Associacao $ficha, int $empresaDaAssociacao): Associacao
    {
        if ($empresaDaAssociacao <= 0 || ! DB::table('business')->where('id', $empresaDaAssociacao)->exists()) {
            throw new DomainException('Empresa não encontrada.');
        }
        if ($ficha->empresa_id !== null) {
            throw new DomainException('A associação já tem empresa vinculada.');
        }
        if ($empresaDaAssociacao === (int) $ficha->business_id) {
            throw new DomainException('A empresa da rede não pode ser a empresa de uma associação dela.');
        }
        if (DB::table('assoc_associacoes')->where('empresa_id', $empresaDaAssociacao)->exists()) {
            throw new DomainException('Esta empresa já faz parte de uma rede.');
        }
        $fichasProprias = Associacao::withoutGlobalScopes() // SUPERADMIN: conta as fichas da empresa da associação, filtro explícito.
            ->where('business_id', $empresaDaAssociacao)
            ->get();
        if ($fichasProprias->count() > 1 || $fichasProprias->contains(fn (Associacao $a) => $a->empresa_id !== null)) {
            throw new DomainException('Esta empresa é uma rede (tem associações-membro). Use a empresa da associação.');
        }

        DB::transaction(function () use ($ficha, $empresaDaAssociacao, $fichasProprias) {
            $ficha->forceFill([
                'empresa_id' => $empresaDaAssociacao,
                'vinculada_em' => now(),
                'adesao_codigo_hash' => null,
                'adesao_expira_em' => null,
            ])->save();

            if ($fichasProprias->isEmpty()) {
                // SUPERADMIN: cria a ficha própria NA empresa da associação, business_id explícito.
                $propria = Associacao::withoutGlobalScopes()->make([
                    'business_id' => $empresaDaAssociacao,
                    'nome' => $ficha->nome,
                    'sigla' => $ficha->sigla,
                    'cidade' => $ficha->cidade,
                    'regiao' => $ficha->regiao,
                    'cnpj' => $ficha->cnpj,
                    'fundada_em' => $ficha->fundada_em,
                    'situacao' => 'ativa',
                ]);
                // uf/plano não são preenchíveis em massa (o plano é decisão do administrador).
                $propria->forceFill(['uf' => $ficha->uf, 'plano' => $ficha->plano])->save();
            }
        });

        return $ficha->refresh();
    }

    /** Tira o ponteiro. As associadas ficam na empresa da associação (controladora). */
    public function desvincular(Associacao $ficha): void
    {
        $ficha->forceFill(['empresa_id' => null, 'vinculada_em' => null])->save();
    }

    public static function hash(string $codigo): string
    {
        return hash('sha256', strtoupper(trim($codigo)));
    }
}
