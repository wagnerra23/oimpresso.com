<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use App\Support\BR\CodigoDaCidade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Support\ArquivoFiscal;

/** Cidades com código do IBGE que não é do estado: na tabela, nos cadastros e nas notas. Sem --gravar, só lê. */
class ConferirCidadesCommand extends Command
{
    protected $signature = 'fiscal:conferir-cidades {--gravar : corrige as linhas da tabela de cidades, depois de mostrar e perguntar}';

    protected $description = 'Mostra as cidades com código que não é do estado e quantas notas saíram assim';

    public function handle(): int
    {
        $linhas = $this->linhasErradas();
        $this->info(count($linhas) . ' linha(s) da tabela de cidades com código que não é do estado.');
        if ($linhas !== []) {
            $this->table(['Linha', 'Empresa', 'Cidade', 'Estado', 'Código de hoje', 'Código certo'], $linhas);
        }
        $this->porEmpresa('Clientes e fornecedores com código que não é do estado', $this->contatos());
        $this->porEmpresa('Notas com cidade que não é do estado', $this->notas());

        $certas = array_filter($linhas, fn (array $l) => $l['certo'] !== null);
        if (! $this->option('gravar') || $certas === []) {
            return self::SUCCESS;
        }
        if (! $this->confirm('Gravar o código certo em ' . count($certas) . ' linha(s)?')) {
            return self::SUCCESS;
        }
        DB::transaction(function () use ($certas) {
            foreach ($certas as $l) {
                DB::table('cidades')->where('id', $l['id'])->where('officeimpresso_codigo', $l['codigo'])
                    ->update(['officeimpresso_codigo' => (int) $l['certo'], 'updated_at' => now()]);
            }
        });
        $this->info('Gravado. Para desfazer, use os códigos da coluna "Código de hoje".');

        return self::SUCCESS;
    }

    /** @return list<array{id:int,empresa:int,cidade:string,uf:string,codigo:int,certo:?string}> */
    private function linhasErradas(): array
    {
        return DB::table('cidades')->whereNull('deleted_at')->whereNotNull('officeimpresso_codigo')->orderBy('id')
            ->get(['id', 'business_id', 'descricao', 'uf', 'officeimpresso_codigo'])
            ->reject(fn ($c) => CodigoDaCidade::doEstado($c->officeimpresso_codigo, $c->uf))
            ->map(fn ($c) => ['id' => (int) $c->id, 'empresa' => (int) $c->business_id, 'cidade' => (string) $c->descricao, 'uf' => (string) $c->uf,
                'codigo' => (int) $c->officeimpresso_codigo, 'certo' => CodigoDaCidade::achar($c->uf, $c->descricao)])
            ->values()->all();
    }

    /** @return array<string,int> "empresa|" => quantos */
    private function contatos(): array
    {
        $total = [];
        DB::table('contacts')->whereNull('deleted_at')->where('city_code', '<>', '')->whereRaw("state REGEXP '^[A-Za-z]{2}$'")
            ->orderBy('id')->select(['id', 'business_id', 'state', 'city_code'])->chunkById(1000, function ($contatos) use (&$total) {
                foreach ($contatos as $c) {
                    if (! CodigoDaCidade::doEstado($c->city_code, $c->state)) {
                        $total["{$c->business_id}|"] = ($total["{$c->business_id}|"] ?? 0) + 1;
                    }
                }
            });

        return $total;
    }

    /** @return array<string,int> "empresa|situação" => quantas */
    private function notas(): array
    {
        $total = [];
        DB::table('nfe_emissoes')->whereNull('deleted_at')->orderBy('id')->select(['id', 'business_id', 'status', 'motivo', 'xml_path'])
            ->chunkById(200, function ($notas) use (&$total) {
                foreach ($notas as $n) {
                    $xml = $n->xml_path ? (string) ArquivoFiscal::ler($n->xml_path) : '';
                    // Sem o arquivo, vale o que a SEFAZ respondeu.
                    $errada = $xml === '' ? preg_match('/c[óo]digo.{0,5}munic[íi]pio/iu', (string) $n->motivo) === 1 : $this->foraDoEstado($xml);
                    if ($errada) {
                        $chave = "{$n->business_id}|{$n->status}";
                        $total[$chave] = ($total[$chave] ?? 0) + 1;
                    }
                }
            });

        return $total;
    }

    private function foraDoEstado(string $xml): bool
    {
        preg_match_all('#<ender(?:Emit|Dest)>.*?<cMun>(\d+)</cMun>.*?<UF>([A-Z]{2})</UF>#s', $xml, $partes, PREG_SET_ORDER);
        foreach ($partes as [, $codigo, $uf]) {
            if ($uf !== 'EX' && ! CodigoDaCidade::doEstado($codigo, $uf)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string,int> $total */
    private function porEmpresa(string $titulo, array $total): void
    {
        $this->info($titulo . ': ' . array_sum($total) . '.');
        if ($total !== []) {
            ksort($total, SORT_NATURAL);
            $this->table(['Empresa', 'Situação', 'Quantos'], array_map(fn ($k, $v) => [...explode('|', $k), $v], array_keys($total), $total));
        }
    }
}
