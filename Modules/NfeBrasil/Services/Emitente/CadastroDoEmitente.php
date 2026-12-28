<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Emitente;

use App\Contracts\Enderecos\BuscaCep;
use App\Contracts\Tarefas\ProgramaInstalado;
use App\Support\BR\Cnpj;
use App\Support\BR\Uf;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/**
 * Os dados da empresa que saem na nota (bloco do emitente): CNPJ, razão social, inscrição e endereço, em `business`.
 * Quem usa o programa instalado recebe esses dados dele e aqui só vê: trocar de um lado deixaria os dois diferentes.
 */
final class CadastroDoEmitente
{
    public const FUNCAO = 'cadastro_emitente';

    private const CAMPOS = ['cnpj', 'razao_social', 'ie', 'rua', 'numero', 'bairro', 'cep'];

    public function __construct(private readonly BuscaCep $ceps) {}

    /** @return array<string,mixed>|null null = função desligada */
    public static function ler(int $businessId): ?array
    {
        if (! FuncoesDoFiscal::ligada($businessId, self::FUNCAO)) {
            return null;
        }
        $b = DB::table('business')->where('id', $businessId)->first([...self::CAMPOS, 'cidade_id', 'is_officeimpresso']);
        $cidade = $b->cidade_id ? DB::table('cidades')->where('id', $b->cidade_id)->first(['descricao', 'uf']) : null;
        $dados = array_map(self::preenchido(...), array_intersect_key((array) $b, array_flip(self::CAMPOS)));

        return $dados + [
            'cidade' => $cidade->descricao ?? '',
            'uf' => $cidade->uf ?? '',
            'soLeitura' => self::doPrograma($businessId),
            'completo' => $cidade !== null && ! in_array('', $dados, true),
            'cnpjRepetido' => self::emOutraEmpresa($businessId, $dados['cnpj']),
        ];
    }

    /** A empresa recebe o cadastro do programa instalado? */
    public static function doPrograma(int $businessId): bool
    {
        return (bool) DB::table('business')->where('id', $businessId)->value('is_officeimpresso')
            || app(ProgramaInstalado::class)->usa($businessId);
    }

    /**
     * @param array{cnpj:string,razao_social:string,ie:string,rua:string,numero:string,bairro:string,cep:string} $dados
     * @return list<string> os campos que mudaram
     *
     * @throws ValidationException
     */
    public function salvar(int $businessId, array $dados): array
    {
        if (self::doPrograma($businessId)) {
            self::recusar('cnpj', 'Os dados desta empresa vêm do programa instalado. Altere lá, e eles chegam aqui.');
        }
        $novo = array_map(fn ($v) => trim((string) $v), array_intersect_key($dados, array_flip(self::CAMPOS)));
        if (Cnpj::temLetra($novo['cnpj'])) {
            self::recusar('cnpj', 'CNPJ com letras ainda não emite nota por aqui.');
        }
        $novo['cnpj'] = (string) preg_replace('/\D/', '', $novo['cnpj']);
        if (! Cnpj::valido($novo['cnpj'])) {
            self::recusar('cnpj', 'CNPJ inválido. Confira os números.');
        }
        $novo['ie'] = (string) preg_replace('/\D/', '', $novo['ie']);
        if (strlen($novo['ie']) < 8 || strlen($novo['ie']) > 14) {
            self::recusar('ie', 'Informe a inscrição estadual só com os números. Sem inscrição, a empresa não emite NF-e.');
        }
        $novo['cep'] = (string) preg_replace('/\D/', '', $novo['cep']);
        $lugar = $this->ceps->buscar($novo['cep']);
        if ($lugar === null || ! preg_match('/^\d{7}$/', (string) $lugar['codigo_ibge'])) {
            self::recusar('cep', 'Não achei a cidade deste CEP. Confira o número ou tente de novo daqui a pouco.');
        }

        return DB::transaction(function () use ($businessId, $novo, $lugar) {
            $antes = (array) DB::table('business')->where('id', $businessId)->lockForUpdate()->first([...self::CAMPOS, 'cidade_id']);
            $this->conferirCnpj($businessId, (string) preg_replace('/\D/', '', (string) $antes['cnpj']), $novo['cnpj']);
            $this->conferirUf($businessId, $lugar['uf']);
            $novo['cidade_id'] = $this->cidade($businessId, $lugar);
            DB::table('business')->where('id', $businessId)->update($novo + ['updated_at' => now()]);
            self::alinharRegime($businessId);

            return array_keys(array_filter($novo, fn ($v, $k) => (string) $v !== (string) $antes[$k], ARRAY_FILTER_USE_BOTH));
        });
    }

    /**
     * O código do regime na nota (CRT) acompanha o regime escolhido na Tributação. Sem isto a empresa do Lucro
     * Presumido ou Real criada no online sairia como Simples. O 2 (Simples acima do limite do estado) é mantido.
     * Presumido e Real só existem por escolha. "Simples" também é o valor de nascença do campo: só rebaixa o
     * regime normal (3) quando a pessoa troca o regime ($trocou).
     */
    public static function alinharRegime(int $businessId, bool $trocou = false): void
    {
        if (! FuncoesDoFiscal::ligada($businessId, self::FUNCAO) || self::doPrograma($businessId)) {
            return;
        }
        $regime = NfeBusinessConfig::withoutGlobalScopes()->where('business_id', $businessId)->value('regime'); // SUPERADMIN: empresa explícita
        [$de, $para] = match ($regime) {
            'lucro_presumido', 'lucro_real' => [$trocou ? [1, 2] : [1], 3],
            'simples', 'mei' => [$trocou ? [3] : [], 1],
            default => [[], 0],
        };
        if ($de !== []) {
            DB::table('business')->where('id', $businessId)->whereIn('regime', $de)->update(['regime' => $para]);
        }
    }

    private function conferirCnpj(int $businessId, string $atual, string $novo): void
    {
        if ($atual !== $novo && trim($atual, '0') !== '' && self::temNota($businessId)) {
            self::recusar('cnpj', 'Esta empresa já tem nota com o CNPJ atual. Outro CNPJ é outra empresa.');
        }
        $titular = (string) preg_replace('/\D/', '', (string) NfeCertificado::withoutGlobalScopes() // SUPERADMIN: empresa explícita
            ->where('business_id', $businessId)->where('ativo', true)->whereNull('deleted_at')->orderByDesc('id')->value('cnpj_titular'));
        if (strlen($titular) === 14 && substr($titular, 0, 8) !== substr($novo, 0, 8)) {
            self::recusar('cnpj', 'O certificado desta empresa é de outro CNPJ. A SEFAZ recusaria a nota.');
        }
    }

    /** Só a recusada e o rascunho ficam de fora: a em contingência, no meio do envio, denegada ou inutilizada já usou o CNPJ na SEFAZ. */
    private static function temNota(int $businessId): bool
    {
        return NfeEmissao::withoutGlobalScopes()->where('business_id', $businessId)->where('status', '!=', 'rejeitada')->exists() // SUPERADMIN: empresa explícita
            || DB::table('nfse_emissoes')->where('business_id', $businessId)->whereNotIn('status', ['rascunho', 'erro', 'rejected'])->exists();
    }

    private static function emOutraEmpresa(int $businessId, string $cnpj): bool
    {
        $numeros = (string) preg_replace('/\D/', '', $cnpj);

        return strlen($numeros) === 14 && DB::table('business')->where('id', '!=', $businessId) // SUPERADMIN: só diz se existe, sem dizer qual
            ->whereRaw("REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = ?", [$numeros])->exists();
    }

    /** A nota lê o estado da primeira loja, em sigla. Vazio é preenchido, nome por extenso vira a sigla, outro estado é recusado. */
    private function conferirUf(int $businessId, string $uf): void
    {
        $loja = DB::table('business_locations')->where('business_id', $businessId)->orderBy('id')->first(['id', 'state']);
        $daLoja = trim((string) ($loja->state ?? ''));
        if ($daLoja !== '' && Uf::sigla($daLoja) !== $uf) {
            self::recusar('cep', "A loja principal está em {$daLoja} e este CEP é de {$uf}. Acerte o estado em Locais ou confira o CEP.");
        }
        if ($loja !== null && $daLoja !== $uf) {
            DB::table('business_locations')->where('id', $loja->id)->where('business_id', $businessId)->update(['state' => $uf]);
        }
    }

    /**
     * `business.cidade_id` aponta para `cities`, e a nota lê `cidades` pelo mesmo número: a cidade precisa existir
     * nas duas. A linha é da própria empresa, porque apagar a dona da linha apaga a linha.
     *
     * @param array<string,?string> $lugar
     */
    private function cidade(int $businessId, array $lugar): int
    {
        $id = DB::table('cidades')->join('cities', 'cities.id', '=', 'cidades.id')->where('cidades.business_id', $businessId)
            ->where('cidades.officeimpresso_codigo', (int) $lugar['codigo_ibge'])->whereNull('cidades.deleted_at')->value('cidades.id');
        if ($id !== null) {
            return (int) $id;
        }
        $id = 1 + max((int) DB::table('cidades')->lockForUpdate()->max('id'), (int) DB::table('cities')->lockForUpdate()->max('id'));
        $datas = ['created_at' => now(), 'updated_at' => now()];
        DB::table('cities')->insert($datas + ['id' => $id, 'nome' => mb_substr($lugar['cidade'], 0, 40), 'uf' => $lugar['uf'], 'officeimpresso_codigo' => $lugar['codigo_ibge'], 'business_id' => $businessId]);
        DB::table('cidades')->insert($datas + ['id' => $id, 'descricao' => mb_substr($lugar['cidade'], 0, 50), 'uf' => $lugar['uf'], 'officeimpresso_codigo' => (int) $lugar['codigo_ibge'], 'business_id' => $businessId]);

        return $id;
    }

    /** As colunas nascem com enfeite ("*" e só zeros), que não é dado. */
    private static function preenchido(mixed $v): string
    {
        return trim((string) $v, " *0-./") === '' ? '' : trim((string) $v);
    }

    private static function recusar(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => $texto]);
    }
}
