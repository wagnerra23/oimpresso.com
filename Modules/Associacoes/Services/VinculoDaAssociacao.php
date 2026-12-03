<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;

/**
 * Vínculo entre a ficha da associação (na empresa da plataforma) e a empresa da associação
 * (ADR 0464 D2 · ADR 0469).
 *
 *  - Só o superadmin vincula: direto pelo id da empresa, ou criando a empresa no dossiê. A adesão
 *    por código (a associação entrando numa "rede") saiu com a ADR 0469; as colunas
 *    `adesao_codigo_hash`/`adesao_expira_em` ficam no banco, vazias, e o vínculo as limpa.
 *  - É o ÚNICO lugar que grava `empresa_id` (coluna do #11766): a criação da empresa
 *    ({@see EmpresaDaAssociacao::criar}) também termina aqui.
 *  - Ao vincular, a empresa da associação ganha a ficha dela mesma (cópia de nome, sigla, cidade,
 *    UF, região, CNPJ, fundação e plano), que passa a ser dona das associadas de lá. Se a empresa já tinha
 *    uma ficha (usava o módulo sozinha), ela é reaproveitada; mais de uma = é a da plataforma, recusa.
 *  - Desvincular só tira o ponteiro: as associadas continuam na empresa da associação, que é a
 *    controladora delas. Nada se apaga.
 *
 * Toda leitura/escrita aqui filtra a empresa explicitamente (função de duas empresas, sem sessão
 * confiável para a outra): por isso `withoutGlobalScopes()` com o motivo ao lado.
 */
class VinculoDaAssociacao
{
    /** Vincula a ficha da plataforma à empresa da associação (superadmin). */
    public function vincular(Associacao $ficha, int $empresaDaAssociacao): Associacao
    {
        if ($empresaDaAssociacao <= 0 || ! DB::table('business')->where('id', $empresaDaAssociacao)->exists()) {
            throw new DomainException('Empresa não encontrada.');
        }
        if ($ficha->empresa_id !== null) {
            throw new DomainException('A associação já tem empresa vinculada.');
        }
        if ($empresaDaAssociacao === (int) $ficha->business_id) {
            throw new DomainException('A empresa da plataforma não pode ser a empresa de uma associação.');
        }
        if (DB::table('assoc_associacoes')->where('empresa_id', $empresaDaAssociacao)->exists()) {
            throw new DomainException('Esta empresa já está vinculada a outra associação.');
        }
        $fichasProprias = Associacao::withoutGlobalScopes() // SUPERADMIN: conta as fichas da empresa da associação, filtro explícito.
            ->where('business_id', $empresaDaAssociacao)
            ->get();
        if ($fichasProprias->count() > 1 || $fichasProprias->contains(fn (Associacao $a) => $a->empresa_id !== null)) {
            throw new DomainException('Esta empresa guarda fichas de várias associações (é a da plataforma). Use a empresa da associação.');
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
}
