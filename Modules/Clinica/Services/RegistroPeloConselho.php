<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Clinica\Contracts\RegistroProfissional;

/**
 * Conselho conferido pela porta única do C3 (`ConferenciaDoConselho`, ADR 0472 · #11838). Enquanto o
 * C3 não está no main, a classe não existe e a resposta é sempre "não escreve" (falha fechada):
 * a clínica nasce, o paciente chega, o profissional lê o que foi liberado, mas não escreve no
 * prontuário até o registro dele ser conferido.
 */
final class RegistroPeloConselho implements RegistroProfissional
{
    public const CONFERENCIA_C3 = 'Modules\\LinhaCuidado\\Services\\Profissional\\ConferenciaDoConselho';

    public static function c3Presente(): bool
    {
        return class_exists(self::CONFERENCIA_C3);
    }

    public static function conselhoDa(string $profissao): string
    {
        return (string) (config('clinica.profissoes.'.$profissao.'.conselho') ?? '');
    }

    public function cadastrar(int $businessId, Authenticatable $user, string $profissao, string $numero, string $uf): string
    {
        if (! self::c3Presente()) {
            return 'pendente';
        }
        $c3 = app(self::CONFERENCIA_C3);
        $registro = $c3->cadastrar($businessId, (int) $user->getAuthIdentifier(), self::conselhoDa($profissao), $numero, $uf, $user);

        return (string) $registro->situacao;
    }

    public function podeEscrever(Authenticatable $user, string $profissao, int $businessId): bool
    {
        if (! self::c3Presente() || self::conselhoDa($profissao) === '') {
            return false;
        }

        return (bool) app(self::CONFERENCIA_C3)->podeEscreverNaProfissao($user, $profissao, $businessId);
    }

    public function motivo(Authenticatable $user, string $profissao, int $businessId): string
    {
        if (! self::c3Presente()) {
            return 'A conferência do seu conselho ainda não está disponível: você lê o que o paciente liberou, mas ainda não escreve no prontuário.';
        }

        return (string) app(self::CONFERENCIA_C3)->motivo($user, $profissao, $businessId);
    }
}