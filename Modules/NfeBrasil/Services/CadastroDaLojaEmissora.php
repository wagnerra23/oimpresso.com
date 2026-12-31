<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services;

use App\Services\Loja\CnpjDaLoja;
use App\Support\BR\CodigoDaCidade;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeLocalEmissor;
use Modules\NfeBrasil\Support\LojaEmissora;
use Modules\NfeBrasil\Support\RecusaDaNota;
use RuntimeException;

/**
 * A loja que emite com CNPJ próprio: série, regime, ambiente e endereço (R-NFE-031, R-NFE-053). A mesma gravação serve a
 * tela (Fiscal › Configuração › Lojas que emitem, UC-FCFG-39) e o comando `nfe:loja-emissora`. CNPJ, inscrição, razão
 * social, cidade e estado são os do cadastro da loja. Só muda a loja informada, e só o que foi informado.
 */
final class CadastroDaLojaEmissora
{
    /** Nota que ainda pode ser enviada: a troca de ambiente no meio a mandaria para o outro lado. */
    private const PENDENTES = ['pendente', 'enviando', 'erro_envio', 'contingencia'];

    public function __construct(private readonly NfeService $nfe) {}

    /**
     * @param array<string, string|null> $campos serie_nfe, serie_nfce, crt, logradouro, numero, bairro, cep (nulo ou vazio = não mexe)
     * @param list<'crt'|'serie_nfce'> $limpar o que a pessoa esvaziou na tela: regime volta a ser o da empresa, e a loja deixa de emitir NFC-e
     * @return array{nome:string, serie:string, crt:?int, ambiente:int}
     *
     * @throws RuntimeException diz o que falta; nada fica gravado
     */
    public function gravar(int $businessId, int $lojaId, array $campos, ?int $ambiente = null, bool $refazCidade = false, bool $gravar = true, array $limpar = []): array
    {
        $empresa = DB::table('business')->where('id', $businessId)->first();
        $local = DB::table('business_locations')->where('business_id', $businessId)->where('id', $lojaId)->first(['name', 'city', 'state']);
        if ($empresa === null || $local === null) {
            throw new RuntimeException("A loja {$lojaId} não existe na empresa {$businessId}.");
        }
        if ($ambiente !== null && ! in_array($ambiente, [1, 2], true)) {
            throw new RuntimeException('Ambiente é 1 (produção) ou 2 (homologação).');
        }
        // SUPERADMIN: serve também ao comando, sem sessão; empresa e loja explícitas.
        $linha = NfeLocalEmissor::withoutGlobalScopes()->where('business_id', $businessId)->where('location_id', $lojaId)->first()
            ?? new NfeLocalEmissor(['business_id' => $businessId, 'location_id' => $lojaId, 'ambiente' => 2]);
        $doMomento = (int) ($linha->ambiente ?? $empresa->ambiente ?? 2);
        $novo = $ambiente ?? $doMomento;
        if ($linha->exists && $novo !== $doMomento) {
            // SUPERADMIN: roda também pelo comando, sem sessão; empresa e loja explícitas.
            $pendentes = NfeEmissao::withoutGlobalScopes()->where('business_id', $businessId)->where('location_id', $lojaId)->whereIn('status', self::PENDENTES)->count();
            if ($pendentes > 0) {
                throw new RuntimeException("A loja {$local->name} tem {$pendentes} nota(s) sem resposta da SEFAZ. Resolva antes de trocar o ambiente.");
            }
        }
        $so = fn (string $c): ?string => ($campos[$c] ?? null) === null ? null : (string) preg_replace('/\D/', '', (string) $campos[$c]);
        $linha->fill(array_filter([
            'serie_nfe' => $so('serie_nfe'), 'serie_nfce' => $so('serie_nfce'), 'crt' => $so('crt'), 'logradouro' => $campos['logradouro'] ?? null,
            'numero' => $campos['numero'] ?? null, 'bairro' => $campos['bairro'] ?? null, 'cep' => $so('cep'),
            'cod_municipio' => $refazCidade || (string) $linha->cod_municipio === '' ? CodigoDaCidade::achar((string) $local->state, (string) $local->city) : null,
        ], fn ($v) => $v !== null && $v !== '') + ($ambiente === null ? [] : ['ambiente' => $ambiente]));

        $linha->fill(array_fill_keys($limpar, null));

        DB::beginTransaction();
        try {
            $linha->save();
            // Quem diz se está completo é a mesma conta da emissão.
            $e = $this->nfe->resolverEmitente($empresa, $lojaId, '55');
            if ($linha->serie_nfce !== null) {
                $this->nfe->resolverEmitente($empresa, $lojaId, '65');
            }
        } catch (\Throwable $erro) {
            DB::rollBack();
            throw $erro;
        }
        $gravar ? DB::commit() : DB::rollBack();

        return ['nome' => (string) $local->name, 'serie' => (string) $e['serie'], 'crt' => $e['crt'], 'ambiente' => $novo];
    }

    /**
     * As lojas da empresa, com o que já emite, o que falta e a série livre para sugerir.
     *
     * @return array{lojas: list<array<string,mixed>>, serieSugerida: string}
     */
    public function listar(int $businessId): array
    {
        $empresa = DB::table('business')->where('id', $businessId)->first();
        $emissoras = NfeLocalEmissor::withoutGlobalScopes()->where('business_id', $businessId)->get()->keyBy('location_id'); // SUPERADMIN: empresa explícita
        $lojas = [];
        foreach (DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get() as $l) {
            /** @var NfeLocalEmissor|null $e */
            $e = $emissoras->get($l->id);
            $cnpj = (string) preg_replace('/\D/', '', (string) $l->cnpj);
            $cert = NfeCertificadoDaLoja::daLoja($businessId, (int) $l->id);
            $incompleta = null;
            if ($e !== null) {
                try {
                    $this->nfe->resolverEmitente($empresa, (int) $l->id, $e->serie_nfe !== null ? '55' : '65');
                } catch (RuntimeException $erro) {
                    $incompleta = RecusaDaNota::daLoja($businessId, $erro->getMessage());
                }
            }
            $lojas[] = [
                'id' => (int) $l->id, 'nome' => (string) $l->name, 'cnpj' => strlen($cnpj) === 14 ? CnpjDaLoja::escrito($cnpj) : null,
                'cidade' => trim("{$l->city}/{$l->state}", '/'),
                // O que só se preenche no cadastro da loja.
                'faltaNoCadastro' => array_keys(array_filter(['CNPJ' => strlen($cnpj) !== 14 || trim($cnpj, '0') === '', 'inscrição estadual' => trim((string) $l->inscricao_estadual) === '',
                    'estado' => preg_match('/^[A-Za-z]{2}$/', trim((string) $l->state)) !== 1, 'cidade' => CodigoDaCidade::achar((string) $l->state, (string) $l->city) === null])),
                'emissora' => $e === null ? null : ['serie_nfe' => $e->serie_nfe, 'serie_nfce' => $e->serie_nfce, 'crt' => $e->crt, 'ambiente' => (int) ($e->ambiente ?? $empresa->ambiente ?? 2), 'incompleta' => $incompleta],
                'endereco' => ['logradouro' => (string) ($e->logradouro ?? ''), 'numero' => (string) ($e->numero ?? ''), 'bairro' => (string) ($e->bairro ?? ''), 'cep' => (string) ($e->cep ?? '' ?: preg_replace('/\D/', '', (string) $l->zip_code))],
                'outroTitular' => LojaEmissora::outroTitular($businessId, (int) $l->id),
                'certificado' => $cert === null ? null : ['validoAte' => $cert->valido_ate->format('d/m/Y'), 'vencido' => $cert->valido_ate->isBefore(today())],
            ];
        }
        $usadas = $emissoras->flatMap(fn (NfeLocalEmissor $e): array => [(int) $e->serie_nfe, (int) $e->serie_nfce])
            ->push((int) NfeService::serieDoNegocio($empresa, '55'), (int) NfeService::serieDoNegocio($empresa, '65'))->all();

        return ['lojas' => $lojas, 'serieSugerida' => (string) (collect(range(2, 889))->first(fn (int $s): bool => ! in_array($s, $usadas, true)) ?? '')];
    }
}
