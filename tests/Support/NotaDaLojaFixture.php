<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\NfeService;

/**
 * Cadastro fiscal fictício para os casos UC-VLOJ-650 a 669. Nada fala com a SEFAZ: `semSefaz` troca só o `emitir` do NfeService por um
 * dublê que grava a emissão e guarda o que recebeu; a prévia do XML continua a de verdade.
 */
final class NotaDaLojaFixture
{
    /** @var list<array<string, mixed>> o que cada transmissão mandaria */
    public static array $enviadas = [];

    /** CNPJ fictício com dígito verificador certo: a mesma raiz é o mesmo titular. */
    public static function cnpj(string $raiz, string $ordem): string
    {
        $n = $raiz.$ordem;
        foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
            $soma = 0;
            foreach ($pesos as $i => $p) {
                $soma += $p * (int) $n[$i];
            }
            $n .= $soma % 11 < 2 ? 0 : 11 - $soma % 11;
        }

        return $n;
    }

    /** @param  array<int, bool>  $empresas  empresa => tem o pacote fiscal */
    public static function pacote(array $empresas): void
    {
        $util = \Mockery::mock(ModuleUtil::class)->makePartial();
        $util->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm, $cb = null) => $perm === 'fiscal_module' ? ($empresas[(int) $biz] ?? false) : true);
        app()->instance(ModuleUtil::class, $util);
    }

    /** Empresa com CNPJ, regime (1 Simples, 3 normal) e tributação com NCM padrão. */
    public static function empresa(int $biz, string $cnpj, int $regime = 1): void
    {
        DB::table('business')->where('id', $biz)->update(['cnpj' => $cnpj, 'razao_social' => 'Loja Ficticia Ltda', 'ie' => '250000001', 'regime' => $regime, 'rua' => 'Rua Um', 'numero' => '10', 'bairro' => 'Centro',
            'cep' => '88700000', 'ncm_padrao' => null]);
        DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $biz], ['regime' => $regime === 3 ? 'lucro_presumido' : 'simples', 'reforma_tributaria_modo' => 'legacy',
            'tributacao_default' => json_encode(['ncm_default' => '61091000']), 'created_at' => now(), 'updated_at' => now()]);
        // Loja sem CNPJ próprio emite pela empresa, e o estado da empresa é o da primeira loja.
        DB::table('business_locations')->where('id', DB::table('business_locations')->where('business_id', $biz)
            ->whereNotIn('id', DB::table('nfe_locais_emissores')->where('business_id', $biz)->pluck('location_id'))->min('id'))->update(['state' => 'SC', 'cnpj' => null]);
        self::cidade($biz);
    }

    /** Loja com CNPJ próprio, cadastrada como emissora. */
    public static function loja(int $biz, int $loja, string $cnpj, string $uf, string $serie, bool $emissora = true): void
    {
        DB::table('business_locations')->where('id', $loja)->update(['cnpj' => $cnpj, 'razao_social' => 'Loja Ficticia '.$serie, 'inscricao_estadual' => '25000000'.substr($serie, -1), 'state' => $uf, 'city' => 'Tubarao']);
        if ($emissora) {
            DB::table('nfe_locais_emissores')->insert(['business_id' => $biz, 'location_id' => $loja, 'serie_nfe' => $serie, 'serie_nfce' => $serie, 'logradouro' => 'Rua Dois', 'numero' => '20', 'bairro' => 'Centro',
                'cod_municipio' => '4218707', 'cep' => '88700000', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private static function cidade(int $biz): void
    {
        if (! DB::table('cidades')->where('descricao', 'TUBARAO')->exists()) {
            DB::table('cidades')->insert(['business_id' => $biz, 'descricao' => 'TUBARAO', 'uf' => 'SC', 'officeimpresso_codigo' => '4218707']);
        }
        // A chave estrangeira de `business.cidade_id` aponta para `cities`; a emissão lê `cidades` pelo mesmo número.
        $id = (int) DB::table('cidades')->where('descricao', 'TUBARAO')->value('id');
        if (! DB::table('cities')->where('id', $id)->exists()) {
            DB::table('cities')->insert(['id' => $id, 'nome' => 'TUBARAO', 'uf' => 'SC', 'officeimpresso_codigo' => '4218707']);
        }
        DB::table('business')->where('id', $biz)->update(['cidade_id' => $id]);
    }

    public static function semSefaz(string $status = 'autorizada'): void
    {
        self::$enviadas = [];
        $duble = \Mockery::mock(NfeService::class, [app(\Modules\NfeBrasil\Services\CertificadoService::class)])->makePartial();
        $duble->shouldReceive('emitir')->andReturnUsing(function (int $biz, array $dados) use ($status) {
            self::$enviadas[] = $dados;
            $numero = 900000 + count(self::$enviadas) + (int) NfeEmissao::where('business_id', $biz)->max('id');

            return NfeEmissao::create(['business_id' => $biz, 'modelo' => '55', 'serie' => (string) ($dados['serie'] ?? '1'), 'numero' => $numero, 'status' => $status, 'motivo' => $status === 'autorizada' ? null : 'Recusa de teste',
                'chave_44' => $status === 'autorizada' ? str_pad((string) $numero, 44, '4', STR_PAD_LEFT) : null, 'valor_total' => $dados['valor_total'], 'emitido_em' => now(), 'metadata' => $dados['metadata'], 'tp_emis' => 1]);
        });
        app()->instance(NfeService::class, $duble);
    }
}
