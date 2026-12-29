<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use App\Services\VivaFibro\NovaEmpresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Superadmin\Entities\Package;
use RuntimeException;

/**
 * Empresa que cobra as mensalidades de outra empresa do grupo, com o mesmo CNPJ ([W] 2026-12-20).
 *
 * Caso de origem: a WR2 (empresa 1) segue com o ERP e não emite NFS-e; uma empresa nova, com a
 * mesma razão social, CNPJ, IE, regime e certificado A1, cobra as mensalidades pela Recorrência e
 * emite a NFS-e. Nasce pelo mesmo caminho das outras empresas ({@see NovaEmpresa}): dono, local e
 * a assinatura de um pacote do Superadmin com Recorrência, Financeiro, NFS-e e Fiscal. Nenhum
 * módulo é ligado por `business_id` no código.
 *
 * Idempotente: a empresa nova é "a outra empresa com o mesmo CNPJ da origem". Se já existe, nada é
 * criado e o id dela volta. Os dados fiscais e o certificado são copiados por SQL e por cópia de
 * arquivo, sem passar o conteúdo pelo PHP: nada de certificado ou senha em memória, log ou saída.
 */
class EmpresaDeCobranca
{
    public const PACOTE_NOME = 'Cobrança recorrente com NFS-e';

    /** Permissões de pacote (Camada 1) que a empresa de cobrança precisa. */
    public const PERMISSOES = ['financeiro_module', 'recurringbilling_module', 'nfse_module', 'fiscal_module'];

    /** Colunas fiscais copiadas da origem, inclusive o certificado legado e a senha dele. */
    public const COLUNAS_FISCAIS = ['razao_social', 'cnpj', 'tax_number_2', 'regime', 'cep', 'certificado', 'senha_certificado'];

    public function __construct(private readonly NovaEmpresa $novaEmpresa) {}

    /**
     * O que existe hoje, sem escrever nada. Só contagens e sim/não, nunca o dado fiscal.
     *
     * @return array{origem: int, origem_tem_cnpj: bool, existente: int|null, pacote: int|null, certificado_ativo: bool, arquivo_do_certificado: bool}
     */
    public function plano(int $origem): array
    {
        $o = $this->origem($origem);
        $cert = $this->certificadoAtivo($origem);

        return [
            'origem' => $origem,
            'origem_tem_cnpj' => $this->digitos((string) $o->cnpj) !== '',
            'existente' => $this->existente($origem),
            'pacote' => $this->pacote()?->id,
            'certificado_ativo' => $cert !== null,
            'arquivo_do_certificado' => $cert !== null && Storage::disk('nfe_certs')->exists($this->caminho($origem, (string) $cert->uuid)),
        ];
    }

    /**
     * Cria a empresa (ou devolve a que já existe).
     *
     * @param  array{nome: string, cidade: string, uf: string, usuario: string, email: string|null}  $dados
     * @return array{business_id: int, criada: bool, pacote_criado: bool, certificado_copiado: bool}
     */
    public function criar(int $origem, array $dados, int $criadoPor): array
    {
        $o = $this->origem($origem);
        if ($this->digitos((string) $o->cnpj) === '') {
            throw new RuntimeException('A empresa de origem não tem CNPJ gravado.');
        }
        if (($ja = $this->existente($origem)) !== null) {
            return ['business_id' => $ja, 'criada' => false, 'pacote_criado' => false, 'certificado_copiado' => false];
        }

        $pacote = $this->pacote();
        $pacoteCriado = false;
        if ($pacote === null) {
            $pacote = $this->criarPacote($criadoPor);
            $pacoteCriado = true;
        }

        $cert = $this->certificadoAtivo($origem);
        $arquivoNovo = null;

        try {
            $business = DB::transaction(function () use ($o, $origem, $dados, $criadoPor, $pacote, $cert, &$arquivoNovo) {
                $nova = $this->novaEmpresa->criar(
                    ['nome' => $dados['nome'], 'documento' => null, 'uf' => $dados['uf'], 'cidade' => $dados['cidade']],
                    [
                        'nome' => $dados['nome'],
                        'email' => $dados['email'],
                        'usuario' => $dados['usuario'],
                        // Ninguém vê esta senha: o superadmin entra pela conta dele e troca o dono.
                        'senha' => Str::random(48),
                    ],
                    $criadoPor,
                    $pacote,
                );
                $novo = (int) $nova['business']->id;

                $sets = implode(', ', array_map(fn (string $c) => "n.`{$c}` = o.`{$c}`", self::COLUNAS_FISCAIS));
                DB::update("UPDATE business n JOIN business o ON o.id = ? SET {$sets}, n.cidade_id = ? WHERE n.id = ?", [
                    $origem, $this->cidadeId($dados['cidade'], $dados['uf'], $o->cidade_id), $novo,
                ]);

                if ($cert !== null) {
                    $uuid = (string) Str::uuid();
                    $disco = Storage::disk('nfe_certs');
                    $de = $this->caminho($origem, (string) $cert->uuid);
                    if (! $disco->exists($de)) {
                        throw new RuntimeException('O arquivo do certificado ativo da origem não está no disco.');
                    }
                    $arquivoNovo = $this->caminho($novo, $uuid);
                    $disco->copy($de, $arquivoNovo);
                    DB::insert(
                        'INSERT INTO nfe_certificados (business_id, uuid, cnpj_titular, valido_ate, encrypted_password, ativo, created_at, updated_at)
                         SELECT ?, ?, cnpj_titular, valido_ate, encrypted_password, 1, NOW(), NOW() FROM nfe_certificados WHERE id = ?',
                        [$novo, $uuid, (int) $cert->id],
                    );
                }

                return $nova['business'];
            });
        } catch (\Throwable $e) {
            if ($arquivoNovo !== null) {
                Storage::disk('nfe_certs')->delete($arquivoNovo);
            }
            throw $e;
        }

        $this->novaEmpresa->depoisDeCriar($business);

        return ['business_id' => (int) $business->id, 'criada' => true, 'pacote_criado' => $pacoteCriado, 'certificado_copiado' => $cert !== null];
    }

    /** A outra empresa com o mesmo CNPJ da origem; null se ainda não existe. */
    public function existente(int $origem): ?int
    {
        $cnpj = $this->digitos((string) $this->origem($origem)->cnpj);
        if ($cnpj === '') {
            return null;
        }
        $id = DB::table('business')
            ->where('id', '<>', $origem)
            ->whereRaw("REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = ?", [$cnpj])
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function pacote(): ?Package
    {
        return Package::query()->where('name', self::PACOTE_NOME)->where('is_active', 1)->orderBy('id')->first();
    }

    private function criarPacote(int $criadoPor): Package
    {
        /** @var Package $p */
        $p = Package::query()->create([
            'name' => self::PACOTE_NOME,
            'description' => 'Empresa que cobra mensalidades pela Recorrência e emite NFS-e.',
            'location_count' => 0,
            'user_count' => 0,
            'product_count' => 0,
            'invoice_count' => 0,
            'interval' => 'years',
            'interval_count' => 10,
            'trial_days' => 0,
            'price' => 0,
            'custom_permissions' => array_fill_keys(self::PERMISSOES, 1),
            'created_by' => $criadoPor,
            'sort_order' => 0,
            'is_active' => 1,
            'is_private' => 1,
            'is_one_time' => 0,
            'enable_custom_link' => 0,
        ]);

        return $p;
    }

    private function origem(int $origem): object
    {
        $o = DB::table('business')->where('id', $origem)->first(['id', 'cnpj', 'cidade_id']);
        if ($o === null) {
            throw new RuntimeException('Empresa de origem não encontrada.');
        }

        return $o;
    }

    private function certificadoAtivo(int $origem): ?object
    {
        return DB::table('nfe_certificados')->where('business_id', $origem)->where('ativo', 1)
            ->whereNull('deleted_at')->orderByDesc('id')->first(['id', 'uuid']);
    }

    /** A cidade informada na tabela de cidades; sem ela, fica a da origem. */
    private function cidadeId(string $cidade, string $uf, mixed $daOrigem): ?int
    {
        $id = DB::table('cities')->where('uf', $uf)->whereNull('business_id')
            ->whereRaw('LOWER(nome) = ?', [mb_strtolower($cidade)])->value('id');

        return $id !== null ? (int) $id : ($daOrigem === null ? null : (int) $daOrigem);
    }

    private function caminho(int $businessId, string $uuid): string
    {
        return sprintf('%d/cert/%s.pfx.enc', $businessId, $uuid);
    }

    private function digitos(string $s): string
    {
        return (string) preg_replace('/\D/', '', $s);
    }
}
