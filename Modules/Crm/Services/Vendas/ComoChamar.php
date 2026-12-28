<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Por qual nome começar a mensagem pronta (US-CRM-105): quem decide a compra ou a pessoa do cadastro. */
final class ComoChamar
{
    /** Primeira palavra que diz ser empresa, sem acento. */
    private const DE_EMPRESA = ['a', 'o', 'grafica', 'oficina', 'loja', 'clinica', 'auto', 'autocenter', 'mecanica', 'comercial', 'comunicacao', 'padaria', 'mercado', 'supermercado', 'restaurante', 'lanchonete', 'farmacia', 'drogaria', 'distribuidora',
        'industria', 'construtora', 'imobiliaria', 'escritorio', 'associacao', 'instituto', 'escola', 'academia', 'studio', 'estudio', 'atelie', 'confeccoes', 'moda', 'modas', 'malharia', 'transportadora', 'transportes', 'posto', 'hotel', 'pousada',
        'pizzaria', 'salao', 'barbearia', 'pet', 'agropecuaria', 'materiais', 'moveis', 'marcenaria', 'metalurgica', 'serralheria', 'grupo', 'empresa', 'consultorio', 'laboratorio', 'papelaria', 'copiadora', 'editora', 'agencia', 'bar', 'casa', 'centro', 'condominio', 'igreja', 'prefeitura'];

    /** Vazio quando o cadastro é o nome de uma empresa, ou não dá para saber: “Oi!” serve, “Oi, Gráfica!” não. */
    public static function primeiroNome(int $businessId, int $dealId, ?int $contactId): string
    {
        $decide = trim((string) DB::table('crm_negocio_pessoas')->where('business_id', $businessId)->where('deal_id', $dealId)->where('papel', 'decide')->orderBy('id')->value('nome'));
        if ($decide !== '') {
            return Str::before($decide, ' ');
        }
        $c = $contactId === null ? null : DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->first(['name', 'supplier_business_name', 'cpf_cnpj', 'tax_number']);
        if ($c === null) {
            return '';
        }
        $nome = trim((string) $c->name);
        $primeiro = Str::before($nome, ' ');
        $documento = strlen(preg_replace('/\D+/', '', (string) ($c->cpf_cnpj ?: $c->tax_number)) ?? '');
        $doRotulo = trim((string) $c->supplier_business_name) !== '' && trim((string) $c->supplier_business_name) !== $nome; // a empresa está no campo dela; o nome é da pessoa
        $empresa = ! $doRotulo && ($documento === 14 || trim((string) $c->supplier_business_name) === $nome && $nome !== ''
            || preg_match('/\b(ltda|eireli|epp|mei|s\/?a|cia)\b\.?/iu', $nome) === 1 || in_array(Str::lower(Str::ascii($primeiro)), self::DE_EMPRESA, true));

        return $empresa || preg_match('/^(whatsapp|cliente)$|\d/iu', $primeiro) === 1 ? '' : $primeiro;
    }
}
