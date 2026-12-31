<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Support;

use App\Services\Loja\CnpjDaLoja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Models\NfeEmissao;
use RuntimeException;

/**
 * R-NFE-053 · A loja que emite com CNPJ próprio (`nfe_locais_emissores`), vista de fora da emissão: eventos da nota, notas
 * recebidas, transporte. Empresa sem loja emissora cai sempre no "null = a empresa", como antes. Tier 0: empresa explícita.
 */
final class LojaEmissora
{
    /** @return array<int, object{location_id:int, nome:string, cnpj:string, uf:string, ambiente:?int}> */
    public static function todas(int $businessId): array
    {
        if (! Schema::hasTable('nfe_locais_emissores')) {
            return [];
        }

        return DB::table('nfe_locais_emissores as e')->join('business_locations as l', fn ($j) => $j->on('l.id', '=', 'e.location_id')->on('l.business_id', '=', 'e.business_id'))
            ->where('e.business_id', $businessId)->orderBy('e.location_id')
            ->get(['e.location_id', 'e.ambiente', 'l.name', 'l.razao_social', 'l.cnpj', 'l.state'])
            ->mapWithKeys(fn (object $l) => [(int) $l->location_id => (object) [
                'location_id' => (int) $l->location_id, 'nome' => (string) ($l->razao_social ?: $l->name),
                'cnpj' => (string) preg_replace('/\D/', '', (string) $l->cnpj), 'uf' => strtoupper(trim((string) $l->state)),
                'ambiente' => $l->ambiente !== null ? (int) $l->ambiente : null,
            ]])->all();
    }

    /** A loja dona deste CNPJ. null = é da empresa, ou de ninguém daqui. */
    public static function doCnpj(int $businessId, ?string $cnpj): ?int
    {
        $cnpj = (string) preg_replace('/\D/', '', (string) $cnpj);
        if (strlen($cnpj) !== 14 || $cnpj === CnpjDoEmitente::resolver($businessId)) {
            return null;
        }
        foreach (self::todas($businessId) as $id => $loja) {
            if ($loja->cnpj === $cnpj) {
                return $id;
            }
        }

        return null;
    }

    /** O CNPJ é da empresa ou de uma loja emissora dela? */
    public static function ehNosso(int $businessId, ?string $cnpj): bool
    {
        $cnpj = (string) preg_replace('/\D/', '', (string) $cnpj);

        return strlen($cnpj) === 14 && ($cnpj === CnpjDoEmitente::resolver($businessId) || self::doCnpj($businessId, $cnpj) !== null);
    }

    /** A loja tem CNPJ de outra raiz, que o certificado da empresa não assina? */
    public static function outroTitular(int $businessId, int $locationId): bool
    {
        $loja = (string) preg_replace('/\D/', '', (string) DB::table('business_locations')->where('business_id', $businessId)->where('id', $locationId)->value('cnpj'));
        $empresa = CnpjDoEmitente::resolver($businessId);

        return strlen($loja) === 14 && trim($loja, '0') !== '' && $empresa !== null && ! CnpjDaLoja::mesmoTitular($loja, $empresa);
    }

    /**
     * Quem fala com a SEFAZ pela nota que já existe: CNPJ, UF e ambiente da loja que a emitiu. Vazio = a empresa.
     *
     * @return array{cnpj?:string, uf?:string, razao_social?:string, ambiente?:int}
     */
    public static function daNota(NfeEmissao $nota): array
    {
        $loja = $nota->getAttribute('location_id');

        return ($loja === null ? [] : self::emitente((int) $nota->business_id, (int) $loja));
    }

    /**
     * @return array{cnpj:string, uf:string, razao_social:string, ambiente?:int}
     *
     * @throws RuntimeException a loja saiu do cadastro de emissoras ou está sem CNPJ ou estado
     */
    public static function emitente(int $businessId, int $locationId): array
    {
        $l = self::todas($businessId)[$locationId] ?? throw new RuntimeException("A loja {$locationId} não está cadastrada como emissora.");
        if (strlen($l->cnpj) !== 14 || preg_match('/^[A-Z]{2}$/', $l->uf) !== 1) {
            throw new RuntimeException("A loja {$l->nome} está sem CNPJ ou estado no cadastro.");
        }

        return ['cnpj' => $l->cnpj, 'uf' => $l->uf, 'razao_social' => $l->nome] + ($l->ambiente !== null ? ['ambiente' => $l->ambiente] : []);
    }
}
