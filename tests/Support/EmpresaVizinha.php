<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Empresa vizinha inventada: uma linha de id conhecido em cada tabela do banco de teste, com uma marca nos textos.
 * Se a marca aparece na resposta de outra empresa, ou se a linha muda, a rota não passou pelo escopo (ADR 0093).
 */
final class EmpresaVizinha
{
    public const EMPRESA = 2;

    public const ID = 777001;

    private const FORA = ['business', 'migrations', 'permissions', 'roles', 'role_has_permissions', 'model_has_roles', 'model_has_permissions',
        'currencies', 'system', 'sessions', 'jobs', 'failed_jobs', 'cache', 'packages'];

    /** Tabelas semeadas que têm empresa: só a marca delas conta como vazamento. @var array<string, true> */
    public array $comEmpresa = [];

    /** @var array<string, list<object>> */
    private array $colunas = [];

    public function semear(): int
    {
        $feitas = 0;
        foreach (DB::select('select table_name t, column_name c, data_type d, is_nullable n, column_default df, character_maximum_length l,
            column_type ct, extra e from information_schema.columns where table_schema = database()') as $col) {
            $this->colunas[$col->t][] = $col;
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $modo = DB::selectOne('select @@session.sql_mode m')->m;
        DB::statement("SET SESSION sql_mode=''");
        foreach ($this->colunas as $tabela => $colunas) {
            $nomes = array_map(fn ($c) => $c->c, $colunas);
            if (in_array($tabela, self::FORA, true) || (! in_array('id', $nomes, true) && ! preg_grep('/_id$/', $nomes))) {
                continue;
            }
            if (in_array('business_id', $nomes, true)) {
                $this->comEmpresa[$tabela] = true;
            }
            $feitas += $this->linha($tabela, $colunas);
        }
        DB::statement('SET SESSION sql_mode=?', [$modo]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        return $feitas;
    }

    /** Impressão digital da linha vizinha numa tabela; muda se alguém mexeu nela. */
    public function digital(string $tabela): ?string
    {
        $nomes = array_map(fn ($c) => $c->c, $this->colunas[$tabela] ?? []);
        $q = DB::table($tabela);
        if (in_array('id', $nomes, true)) {
            $q->whereIn('id', [self::ID, $this->uuid()]);
        } elseif (in_array('business_id', $nomes, true)) {
            $q->where('business_id', self::EMPRESA);
        } else {
            return null;
        }

        return md5((string) json_encode($q->get()));
    }

    private function uuid(): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', self::ID);
    }

    /** @param list<object> $colunas */
    private function linha(string $tabela, array $colunas): int
    {
        $linha = [];
        foreach ($colunas as $c) {
            $valor = $this->valor($tabela, $c);
            if ($valor !== null) {
                $linha[$c->c] = $valor;
            }
        }
        // Coluna JSON com CHECK recusa texto: troca por {} e tenta de novo.
        for ($i = 0; $i < 8; $i++) {
            try {
                return DB::table($tabela)->insertOrIgnore($linha);
            } catch (\Throwable $e) {
                $json = array_filter($colunas, fn ($c) => isset($linha[$c->c]) && $linha[$c->c] !== '{}'
                    && ($c->d === 'json' || str_contains($e->getMessage(), $c->c)) && in_array($c->d, ['json', 'longtext', 'text'], true));
                if ($json === []) {
                    return 0;
                }
                foreach ($json as $c) {
                    $linha[$c->c] = '{}';
                }
            }
        }

        return 0;
    }

    private function valor(string $tabela, object $c): mixed
    {
        $nome = $c->c;
        $inteiro = str_contains($c->d, 'int');
        $obrigatoria = $c->n === 'NO' && $c->df === null;
        $fixos = ['transactions.type' => 'sell', 'transactions.status' => 'final', 'contacts.type' => 'customer', 'products.type' => 'single'];
        if (str_contains($c->e, 'GENERATED') || $nome === 'deleted_at') {
            return null;
        }
        if (isset($fixos["$tabela.$nome"])) {
            return $fixos["$tabela.$nome"];
        }
        if ($nome === 'business_id') {
            return self::EMPRESA;
        }
        if ($nome === 'id') {
            return $inteiro ? self::ID : $this->uuid();
        }
        if ($inteiro) {
            if (preg_match('/(_id|_by|_for)$/', $nome) && ! preg_match('/^(parent_id|return_parent_id|return_id|opening_stock_product_id|tax_id|currency_id|purchase_currency_id|essentials_)/', $nome)) {
                return self::ID;
            }

            return $obrigatoria || in_array($nome, ['is_active', 'ativo', 'active', 'enable_stock'], true) ? 1 : null;
        }
        if (in_array($c->d, ['varchar', 'char', 'text', 'longtext', 'mediumtext', 'tinytext'], true)) {
            $limite = (int) ($c->l ?: 60);
            if (preg_match('/name|nome|ref_no|invoice_no|note|desc|titulo|title|email|mobile|numero|observ|razao|document|sku|text|body|message|content|subject|address|placa/', $nome)
                && ! preg_match('/username|_type$|json|settings/', $nome)) {
                return substr("VIZ7x{$tabela}", 0, $limite);
            }

            return $nome === 'username' ? 'viz7' : ($obrigatoria ? substr("viz7{$tabela}", 0, $limite) : null);
        }
        if ($c->d === 'enum') {
            return $obrigatoria && preg_match("/'([^']*)'/", $c->ct, $m) ? $m[1] : null;
        }
        if (in_array($c->d, ['date', 'datetime', 'timestamp'], true)) {
            return $obrigatoria || in_array($nome, ['created_at', 'updated_at', 'transaction_date', 'paid_on', 'vencimento'], true) ? now()->format('Y-m-d H:i:s') : null;
        }
        if (! $obrigatoria) {
            return null;
        }

        return match ($c->d) { 'json' => '{}', 'time' => '08:00:00', default => 7 };
    }
}
