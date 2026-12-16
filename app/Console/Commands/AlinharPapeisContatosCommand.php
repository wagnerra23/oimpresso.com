<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-CIDX-46 — alinha `type` e papéis (`is_customer`/`is_supplier`) dos cadastros JÁ gravados.
 *
 * Contexto: ROTA LIVRE, 2026-12-08. A compra e a venda leem `type`; as abas da tela de Clientes
 * leem os papéis. Até o #12126/#12133 vários caminhos gravavam só um dos dois, e os cadastros
 * antigos seguem em desacordo (fornecedor na compra e fora da aba, ou o contrário).
 *
 * Regra — nunca tira um contato de onde ele aparece hoje por engano, só completa:
 *  1. Sem nenhum papel marcado: os papéis saem do `type` (customer/supplier/both). É o cadastro
 *     feito pelo caminho antigo, que não gravava papel.
 *  2. Com algum papel marcado: os papéis valem, e ainda
 *     - `type` supplier/both sem papel de fornecedor ganha o papel (não some da compra);
 *     - `type` both sem papel de cliente ganha o papel.
 *  3. O `type` passa a refletir os papéis de cliente/fornecedor (both/supplier/customer).
 *     Sem nenhum dos dois (só funcionário, representante ou outros) o `type` fica como está.
 *  `lead` e tipos fora de customer/supplier/both não são tocados.
 *
 * Seguro:
 *  - simulação por padrão; grava só com --aplicar;
 *  - idempotente: rodar de novo dá 0 mudanças;
 *  - guarda o antes de cada linha em storage/logs/alinhar-papeis-*.json (só ids e flags, sem
 *    nome nem documento) e --desfazer=<arquivo> volta exatamente ao antes;
 *  - multi-tenant: --business-id limita a uma empresa; cada UPDATE filtra id + business_id.
 *
 * Não toca valor nem estoque.
 *
 * Uso:
 *   php artisan contatos:alinhar-papeis                      # simulação, todas as empresas
 *   php artisan contatos:alinhar-papeis --business-id=4      # simulação, uma empresa
 *   php artisan contatos:alinhar-papeis --aplicar            # grava
 *   php artisan contatos:alinhar-papeis --desfazer=storage/logs/alinhar-papeis-XXXX.json
 */
class AlinharPapeisContatosCommand extends Command
{
    protected $signature = 'contatos:alinhar-papeis
        {--business-id= : Só esta empresa}
        {--aplicar : Grava as mudanças (sem isto é só simulação)}
        {--desfazer= : Arquivo JSON gerado por um --aplicar anterior, para voltar ao antes}
        {--detail : Lista cada contato alterado (id, antes e depois)}';

    protected $description = 'Alinha type e papéis (cliente/fornecedor) dos cadastros já gravados — simulação por padrão';

    private const TIPOS = ['customer', 'supplier', 'both'];

    public function handle(): int
    {
        if (! Schema::hasColumn('contacts', 'is_customer')) {
            $this->error('Colunas de papel ausentes (migration 2026_05_24_200000).');

            return self::FAILURE;
        }

        if ($arquivo = $this->option('desfazer')) {
            return $this->desfazer((string) $arquivo);
        }

        $aplicar = (bool) $this->option('aplicar');
        $biz = $this->option('business-id');

        $q = DB::table('contacts')
            ->whereNull('deleted_at')
            ->whereIn('type', self::TIPOS)
            ->select(['id', 'business_id', 'type', 'is_customer', 'is_supplier', 'is_employee', 'is_representative'])
            ->addSelect(Schema::hasColumn('contacts', 'is_other') ? 'is_other' : DB::raw('0 as is_other'))
            ->orderBy('id');
        if ($biz !== null && $biz !== '') {
            $q->where('business_id', (int) $biz);
        }

        $mudancas = [];
        $q->chunk(1000, function ($linhas) use (&$mudancas) {
            foreach ($linhas as $l) {
                $antes = [
                    'type' => (string) $l->type,
                    'is_customer' => (int) $l->is_customer,
                    'is_supplier' => (int) $l->is_supplier,
                ];
                $depois = self::alinhar($antes, (int) $l->is_employee + (int) $l->is_representative + (int) $l->is_other > 0);
                if ($depois !== $antes) {
                    $mudancas[] = ['id' => (int) $l->id, 'business_id' => (int) $l->business_id, 'antes' => $antes, 'depois' => $depois];
                }
            }
        });

        $this->resumo($mudancas);

        if (! $aplicar) {
            $this->info('Simulação: nada foi gravado. Rode com --aplicar para gravar.');

            return self::SUCCESS;
        }
        if ($mudancas === []) {
            $this->info('Nada a alinhar.');

            return self::SUCCESS;
        }

        $arquivo = storage_path('logs/alinhar-papeis-'.now()->format('Ymd-His').'.json');
        file_put_contents($arquivo, json_encode($mudancas, JSON_PRETTY_PRINT));

        DB::transaction(function () use ($mudancas) {
            foreach ($mudancas as $m) {
                DB::table('contacts')
                    ->where('id', $m['id'])
                    ->where('business_id', $m['business_id'])
                    ->update($m['depois']);
            }
        });

        $this->info(count($mudancas).' contato(s) alinhado(s). Antes guardado em '.$arquivo);

        return self::SUCCESS;
    }

    /**
     * Decide o estado alinhado de um contato. Pura — testável sem banco.
     *
     * @param  array{type:string,is_customer:int,is_supplier:int}  $a
     * @return array{type:string,is_customer:int,is_supplier:int}
     */
    public static function alinhar(array $a, bool $temOutroPapel): array
    {
        $type = $a['type'];
        if (! in_array($type, self::TIPOS, true)) {
            return $a;
        }

        $cli = $a['is_customer'] === 1;
        $forn = $a['is_supplier'] === 1;

        if (! $cli && ! $forn && ! $temOutroPapel) {
            $cli = in_array($type, ['customer', 'both'], true);
            $forn = in_array($type, ['supplier', 'both'], true);
        } else {
            $forn = $forn || in_array($type, ['supplier', 'both'], true);
            $cli = $cli || $type === 'both';
        }

        $novoType = match (true) {
            $cli && $forn => 'both',
            $forn => 'supplier',
            $cli => 'customer',
            default => $type,
        };

        return ['type' => $novoType, 'is_customer' => (int) $cli, 'is_supplier' => (int) $forn];
    }

    /** @param  list<array{id:int,business_id:int,antes:array,depois:array}>  $mudancas */
    private function resumo(array $mudancas): void
    {
        $porEmpresa = [];
        foreach ($mudancas as $m) {
            $chave = sprintf('%s/%d/%d → %s/%d/%d',
                $m['antes']['type'], $m['antes']['is_customer'], $m['antes']['is_supplier'],
                $m['depois']['type'], $m['depois']['is_customer'], $m['depois']['is_supplier']);
            $porEmpresa[$m['business_id']][$chave] = ($porEmpresa[$m['business_id']][$chave] ?? 0) + 1;
        }

        $this->line('Contatos a alinhar: '.count($mudancas).' (formato tipo/cliente/fornecedor)');
        $linhas = [];
        foreach ($porEmpresa as $biz => $grupos) {
            foreach ($grupos as $chave => $n) {
                $linhas[] = [$biz, $chave, $n];
            }
        }
        if ($linhas !== []) {
            $this->table(['empresa', 'antes → depois', 'contatos'], $linhas);
        }

        if ($this->option('detail')) {
            foreach ($mudancas as $m) {
                $this->line(json_encode($m));
            }
        }
    }

    private function desfazer(string $arquivo): int
    {
        $caminho = is_file($arquivo) ? $arquivo : base_path($arquivo);
        if (! is_file($caminho)) {
            $this->error("Arquivo não encontrado: {$arquivo}");

            return self::FAILURE;
        }
        $mudancas = json_decode((string) file_get_contents($caminho), true);
        if (! is_array($mudancas)) {
            $this->error('Arquivo inválido.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($mudancas) {
            foreach ($mudancas as $m) {
                DB::table('contacts')
                    ->where('id', (int) $m['id'])
                    ->where('business_id', (int) $m['business_id'])
                    ->update($m['antes']);
            }
        });
        $this->info(count($mudancas).' contato(s) voltaram ao estado anterior.');

        return self::SUCCESS;
    }
}
