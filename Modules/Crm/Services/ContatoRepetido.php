<?php

declare(strict_types=1);

namespace Modules\Crm\Services;

use App\Contact;

/**
 * Acha o contato que já existe na empresa pelo telefone, e-mail ou CPF/CNPJ, sem depender de como
 * o número foi digitado: "(48) 99999-0000", "48 99999 0000" e "+55 48 99999-0000" são o mesmo.
 *
 * Tier 0 (ADR 0093): `$businessId` é sempre recebido e filtrado; nunca procura em outra empresa.
 */
final class ContatoRepetido
{
    /** Só os números, sem o 55 do Brasil; vazio quando é curto demais para ser telefone de verdade. */
    public static function telefone(?string $bruto): string
    {
        $n = preg_replace('/\D+/', '', (string) $bruto) ?? '';
        if (strlen($n) > 11 && str_starts_with($n, '55')) {
            $n = substr($n, 2);
        }

        return strlen($n) >= 8 ? $n : '';
    }

    public static function documento(?string $bruto): string
    {
        $n = preg_replace('/[^0-9A-Z]+/', '', mb_strtoupper((string) $bruto)) ?? '';

        return in_array(strlen($n), [11, 14], true) ? $n : '';
    }

    /**
     * @param  list<string>  $tipos  tipos de contato que contam
     */
    public function achar(int $businessId, ?string $telefone, ?string $email, ?string $documento = null, array $tipos = ['customer', 'both', 'lead']): ?Contact
    {
        $fone = self::telefone($telefone);
        $email = mb_strtolower(trim((string) $email));
        $doc = self::documento($documento);
        if ($fone === '' && $email === '' && $doc === '') {
            return null;
        }
        $limpo = fn (string $col) => "REGEXP_REPLACE(COALESCE({$col}, ''), '[^0-9]', '')";

        // SUPERADMIN: também roda em rota pública sem sessão; o filtro de empresa é o where explícito.
        return Contact::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->whereIn('type', $tipos)
            ->where(function ($q) use ($fone, $email, $doc, $limpo) {
                if ($email !== '') {
                    $q->orWhere('email', $email);
                }
                if ($fone !== '') {
                    foreach (['mobile', 'landline', 'alternate_number'] as $col) {
                        $q->orWhereRaw($limpo($col).' IN (?, ?)', [$fone, '55'.$fone]);
                    }
                }
                if ($doc !== '') {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(UPPER(COALESCE(tax_number, '')), '.', ''), '/', ''), '-', '') = ?", [$doc]);
                }
            })
            ->orderByRaw("CASE type WHEN 'lead' THEN 1 ELSE 0 END")
            ->orderBy('id')
            ->first();
    }

    /**
     * A linha da planilha já é um contato da empresa? Documento ou e-mail igual basta; telefone igual
     * só conta com o mesmo nome, porque duas empresas podem dividir o telefone.
     *
     * @param  array<string, mixed>  $linha
     */
    public function jaImportado(int $businessId, array $linha): bool
    {
        $tipos = ['customer', 'supplier', 'both', 'lead'];
        $texto = fn (string $c): string => trim((string) ($linha[$c] ?? ''));
        if ($this->achar($businessId, null, $texto('email'), $texto('tax_number'), $tipos) !== null) {
            return true;
        }
        $nome = preg_replace('/\s+/', ' ', mb_strtolower($texto('name'))) ?? '';
        $mesmo = $this->achar($businessId, $texto('mobile'), null, null, $tipos);

        return $mesmo !== null && $nome !== ''
            && (preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $mesmo->name))) ?? '') === trim($nome);
    }
}
