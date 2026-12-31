<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use Illuminate\Support\Facades\DB;

/**
 * A NF-e do fornecedor de uma compra (US-COM-003, onda 5 do roteiro Devolução V3.2).
 *
 * O vínculo compra ↔ nota já existia em dois lugares, e os dois continuam valendo:
 *  - `transactions.chave_entrada`: a chave de 44 dígitos da compra criada pelo XML (tela antiga
 *    PurchaseXmlController) e a que o cockpit de Compras mostra na coluna "NF-e";
 *  - `nfe_dfe_recebidos.transaction_id`: a nota recebida (NSU da SEFAZ ou upload) ligada à compra
 *    (migração 2026_10_27_000001).
 * O que faltava era a compra lançada À MÃO, que não tinha nenhum dos dois. `vincular` grava a chave
 * na compra e, quando a nota recebida existe, aponta a nota para a compra — sempre os dois juntos.
 *
 * Achar a nota: pela chave (44 dígitos), pelo número da NF-e (os 9 dígitos do nNF dentro da chave),
 * pelas "entradas recentes" ou lendo o XML. O XML só é GUARDADO pelo ImportarXmlEntradaService do
 * NfeBrasil, que segue atrás da chave `nfebrasil.entrada_xml_enabled`; com ela desligada, o arquivo
 * é só lido para achar a nota e a compra.
 *
 * Tier 0 (ADR 0093): toda leitura e escrita filtra `business_id`. Nota emitida para outro CNPJ,
 * compra de outra empresa e chave já ligada a outra compra são recusadas.
 */
final class NotaDoFornecedor
{
    /** Entradas recentes: quantas e de quantos dias. */
    private const RECENTES = 12;

    private const DIAS_RECENTES = 120;

    /**
     * A nota ligada à compra, ou null quando a compra não tem nenhuma.
     *
     * @return array<string, mixed>|null
     */
    public function daCompra(int $businessId, int $compraId): ?array
    {
        $compra = $this->compra($businessId, $compraId);
        $chave = $this->chaveValida((string) ($compra->chave_entrada ?? ''));
        if ($chave === null) {
            $chave = $this->chaveValida((string) (DB::table('nfe_dfe_recebidos')
                ->where('business_id', $businessId)
                ->where('transaction_id', $compraId)
                ->value('chave_44') ?? ''));
        }

        return $chave === null ? null : $this->nota($businessId, $chave, false);
    }

    /**
     * Busca pela chave (44 dígitos) ou pelo número da NF-e (até 9 dígitos). Também acha a compra
     * lançada à mão pelo número de referência, para ela poder ganhar o vínculo.
     *
     * @return array{notas: list<array<string, mixed>>, compras: list<array<string, mixed>>}
     */
    public function buscar(int $businessId, string $termo): array
    {
        $digitos = preg_replace('/\D/', '', $termo) ?? '';
        $texto = trim($termo);
        if ($digitos === '' && $texto === '') {
            throw new DevolucaoCompraRecusada('Informe a chave de acesso ou o número da nota.');
        }

        $chaves = [];
        if (strlen($digitos) === 44) {
            $chaves[] = $digitos;
        } elseif ($digitos !== '' && strlen($digitos) <= 9) {
            $nnf = str_pad(ltrim($digitos, '0') ?: '0', 9, '0', STR_PAD_LEFT);
            $porCompra = DB::table('transactions')
                ->where('business_id', $businessId)
                ->where('type', 'purchase')
                ->whereRaw('CHAR_LENGTH(chave_entrada) = 44')
                ->whereRaw('SUBSTRING(chave_entrada, 26, 9) = ?', [$nnf])
                ->orderByDesc('transaction_date')
                ->limit(20)
                ->pluck('chave_entrada')->all();
            $porNota = DB::table('nfe_dfe_recebidos')
                ->where('business_id', $businessId)
                ->whereRaw('SUBSTRING(chave_44, 26, 9) = ?', [$nnf])
                ->orderByDesc('data_emissao')
                ->limit(20)
                ->pluck('chave_44')->all();
            $chaves = array_merge($porCompra, $porNota);
        } elseif ($digitos !== '') {
            throw new DevolucaoCompraRecusada('A chave de acesso tem 44 dígitos; o número da nota, até 9.');
        }

        $notas = [];
        foreach (array_unique($chaves) as $chave) {
            $nota = $this->nota($businessId, (string) $chave, true);
            if ($nota !== null) {
                $notas[] = $nota;
            }
        }

        // Compra lançada à mão, sem nota: achada pela referência, para a pessoa ligar a nota depois.
        $compras = DB::table('transactions as t')
            ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'purchase')
            ->where('t.ref_no', $texto)
            ->orderByDesc('t.transaction_date')
            ->limit(10)
            ->get(['t.id', 't.ref_no', 't.transaction_date', 't.status', 't.final_total', 't.chave_entrada', 'c.name', 'c.supplier_business_name'])
            ->map(fn ($c) => $this->resumoDaCompra($c))
            ->all();

        return ['notas' => $notas, 'compras' => $compras];
    }

    /**
     * Entradas recentes: as notas recebidas e as compras com chave, mais novas primeiro.
     *
     * @return list<array<string, mixed>>
     */
    public function recentes(int $businessId): array
    {
        $desde = now()->subDays(self::DIAS_RECENTES);
        $datas = [];
        DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'purchase')
            ->whereRaw('CHAR_LENGTH(chave_entrada) = 44')
            ->where('transaction_date', '>=', $desde)
            ->orderByDesc('transaction_date')
            ->limit(self::RECENTES)
            ->get(['chave_entrada', 'transaction_date'])
            ->each(function ($r) use (&$datas) {
                $datas[(string) $r->chave_entrada] = (string) $r->transaction_date;
            });
        DB::table('nfe_dfe_recebidos')
            ->where('business_id', $businessId)
            ->where('data_emissao', '>=', $desde)
            ->orderByDesc('data_emissao')
            ->limit(self::RECENTES)
            ->get(['chave_44', 'data_emissao'])
            ->each(function ($r) use (&$datas) {
                $chave = (string) $r->chave_44;
                $datas[$chave] = max($datas[$chave] ?? '', (string) $r->data_emissao);
            });
        arsort($datas);

        $notas = [];
        foreach (array_slice(array_keys($datas), 0, self::RECENTES) as $chave) {
            $nota = $this->nota($businessId, (string) $chave, false);
            if ($nota !== null) {
                $notas[] = $nota;
            }
        }

        return $notas;
    }

    /**
     * Liga a NF-e à compra (compra lançada à mão, ou nota recebida que ainda não tinha compra).
     * Grava a chave na compra e aponta a nota recebida para ela. Idempotente.
     *
     * @return array<string, mixed> a nota, já com a compra
     */
    public function vincular(int $businessId, int $compraId, string $chaveDigitada): array
    {
        $chave = $this->chaveValida($chaveDigitada);
        if ($chave === null) {
            throw new DevolucaoCompraRecusada('A chave de acesso precisa ter 44 dígitos.');
        }

        return DB::transaction(function () use ($businessId, $compraId, $chave) {
            $compra = DB::table('transactions')
                ->where('business_id', $businessId)
                ->where('type', 'purchase')
                ->where('id', $compraId)
                ->lockForUpdate()
                ->first(['id', 'ref_no', 'contact_id', 'chave_entrada']);
            if ($compra === null) {
                abort(404);
            }

            $atual = $this->chaveValida((string) ($compra->chave_entrada ?? ''));
            $dfeDaCompra = DB::table('nfe_dfe_recebidos')->where('business_id', $businessId)->where('transaction_id', $compraId)->value('chave_44');
            foreach ([$atual, $this->chaveValida((string) ($dfeDaCompra ?? ''))] as $existente) {
                if ($existente !== null && $existente !== $chave) {
                    throw new DevolucaoCompraRecusada('Esta compra já está ligada à NF-e nº '.$this->numeroDaChave($existente).'.');
                }
            }

            $outraCompra = DB::table('transactions')
                ->where('business_id', $businessId)
                ->where('type', 'purchase')
                ->where('chave_entrada', $chave)
                ->where('id', '<>', $compraId)
                ->value('ref_no');
            if ($outraCompra !== null) {
                throw new DevolucaoCompraRecusada("Esta NF-e já está ligada à compra {$outraCompra}.");
            }
            $dfe = DB::table('nfe_dfe_recebidos')->where('business_id', $businessId)->where('chave_44', $chave)->lockForUpdate()->first(['id', 'transaction_id']);
            if ($dfe !== null && $dfe->transaction_id !== null && (int) $dfe->transaction_id !== $compraId) {
                $ref = DB::table('transactions')->where('business_id', $businessId)->where('id', $dfe->transaction_id)->value('ref_no');
                throw new DevolucaoCompraRecusada('Esta NF-e já está ligada à compra '.($ref ?? '#'.$dfe->transaction_id).'.');
            }

            // O CNPJ do emitente está dentro da chave (posições 7 a 20). Fornecedor com CNPJ
            // cadastrado diferente: é nota de outro fornecedor.
            $cnpjFornecedor = preg_replace('/\D/', '', (string) DB::table('contacts')
                ->where('business_id', $businessId)->where('id', $compra->contact_id)->value('tax_number')) ?? '';
            if (strlen($cnpjFornecedor) === 14 && $cnpjFornecedor !== substr($chave, 6, 14)) {
                throw new DevolucaoCompraRecusada('A NF-e é de outro fornecedor: o CNPJ da nota não é o do fornecedor desta compra.');
            }

            DB::table('transactions')->where('business_id', $businessId)->where('id', $compraId)->update(['chave_entrada' => $chave]);
            if ($dfe !== null && $dfe->transaction_id === null) {
                DB::table('nfe_dfe_recebidos')->where('business_id', $businessId)->where('id', $dfe->id)->update(['transaction_id' => $compraId, 'updated_at' => now()]);
            }

            return $this->nota($businessId, $chave, false) ?? [];
        });
    }

    /**
     * Lê o XML de uma NF-e de entrada para achar a nota e a compra. Guarda a nota recebida só com a
     * entrada por XML ligada (ImportarXmlEntradaService); desligada, só lê.
     *
     * @return array{nota: array<string, mixed>, guardada: bool, aviso: ?string}
     */
    public function lerXml(int $businessId, string $xml): array
    {
        try {
            $lida = \Modules\NfeBrasil\Services\Entrada\LeitorNfeEntrada::ler($xml);
        } catch (\InvalidArgumentException $e) {
            throw new DevolucaoCompraRecusada($e->getMessage());
        }
        $chave = $this->chaveValida((string) $lida['chave_44']);
        if ($chave === null) {
            throw new DevolucaoCompraRecusada('A chave de acesso da nota não tem 44 dígitos.');
        }
        $cnpjEmpresa = \Modules\NfeBrasil\Support\CnpjDoEmitente::resolver($businessId);
        if ($cnpjEmpresa === null) {
            throw new DevolucaoCompraRecusada('A empresa não tem CNPJ cadastrado — preencha em Fiscal › Configuração.');
        }
        if (! \Modules\NfeBrasil\Support\LojaEmissora::ehNosso($businessId, (string) $lida['cnpj_destinatario'])) {
            throw new DevolucaoCompraRecusada('Esta nota foi emitida para outro CNPJ, não para esta empresa.');
        }

        $guardada = DB::table('nfe_dfe_recebidos')->where('business_id', $businessId)->where('chave_44', $chave)->exists();
        $aviso = null;
        if (! $guardada) {
            if (config('nfebrasil.entrada_xml_enabled')) {
                try {
                    app(\Modules\NfeBrasil\Services\Entrada\ImportarXmlEntradaService::class)->importar($businessId, $xml);
                    $guardada = true;
                } catch (\Modules\NfeBrasil\Services\Entrada\EntradaXmlRecusadaException $e) {
                    throw new DevolucaoCompraRecusada($e->getMessage());
                }
            } else {
                $aviso = 'A nota foi lida, mas não foi guardada: a entrada por XML está desligada nesta instalação.';
            }
        }

        $nota = $this->nota($businessId, $chave, true) ?? $this->notaDoXml($businessId, $chave, $lida);

        return ['nota' => $nota, 'guardada' => $guardada, 'aviso' => $aviso];
    }

    // ── Peças ──────────────────────────────────────────────────────────────────────────────────

    /**
     * A nota pela chave, com a compra ligada (ou as compras candidatas do mesmo fornecedor).
     * Null quando nem a compra nem as notas recebidas da empresa conhecem a chave.
     *
     * @return array<string, mixed>|null
     */
    private function nota(int $businessId, string $chave, bool $comCandidatas): ?array
    {
        $dfe = DB::table('nfe_dfe_recebidos')
            ->where('business_id', $businessId)
            ->where('chave_44', $chave)
            ->first(['id', 'nome_emitente', 'cnpj_emitente', 'valor_total', 'data_emissao', 'transaction_id', 'origem']);
        $compra = DB::table('transactions as t')
            ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'purchase')
            ->where(function ($q) use ($chave, $dfe) {
                $q->where('t.chave_entrada', $chave);
                if ($dfe !== null && $dfe->transaction_id !== null) {
                    $q->orWhere('t.id', (int) $dfe->transaction_id);
                }
            })
            ->orderBy('t.id')
            ->first(['t.id', 't.ref_no', 't.transaction_date', 't.status', 't.final_total', 't.chave_entrada', 'c.name', 'c.supplier_business_name']);
        if ($dfe === null && $compra === null) {
            return null;
        }

        $cnpj = (string) ($dfe->cnpj_emitente ?? substr($chave, 6, 14));
        $fornecedor = $dfe->nome_emitente ?? trim(($compra->supplier_business_name ?? '') ?: ($compra->name ?? ''));

        return [
            'chave' => $chave,
            'numero' => $this->numeroDaChave($chave),
            'serie' => (string) (int) substr($chave, 22, 3),
            'cnpj' => $cnpj,
            'fornecedor' => $fornecedor !== '' ? $fornecedor : null,
            'emissao' => $dfe?->data_emissao ? substr((string) $dfe->data_emissao, 0, 10) : ($compra ? substr((string) $compra->transaction_date, 0, 10) : null),
            'valor' => $dfe !== null ? round((float) $dfe->valor_total, 2) : null,
            'valor_texto' => $dfe !== null ? $this->dinheiro((float) $dfe->valor_total) : null,
            'recebida' => $dfe !== null,
            'compra' => $compra === null ? null : $this->resumoDaCompra($compra),
            'candidatas' => ($compra === null && $comCandidatas) ? $this->candidatas($businessId, $cnpj) : [],
        ];
    }

    /**
     * Nota lida do XML sem estar guardada (entrada por XML desligada).
     *
     * @param  array<string, mixed>  $lida
     * @return array<string, mixed>
     */
    private function notaDoXml(int $businessId, string $chave, array $lida): array
    {
        $cnpj = preg_replace('/\D/', '', (string) $lida['cnpj_emitente']) ?? '';
        $emissao = $lida['data_emissao'] ?? null;

        return [
            'chave' => $chave,
            'numero' => $this->numeroDaChave($chave),
            'serie' => (string) (int) substr($chave, 22, 3),
            'cnpj' => $cnpj,
            'fornecedor' => (string) $lida['nome_emitente'] ?: null,
            'emissao' => $emissao instanceof \DateTimeInterface ? $emissao->format('Y-m-d') : null,
            'valor' => round((float) $lida['valor_total'], 2),
            'valor_texto' => $this->dinheiro((float) $lida['valor_total']),
            'recebida' => false,
            'compra' => null,
            'candidatas' => $this->candidatas($businessId, $cnpj),
        ];
    }

    /**
     * Compras recebidas do fornecedor (CNPJ do cadastro igual ao da nota) que ainda não têm nota:
     * as que podem ganhar o vínculo.
     *
     * @return list<array<string, mixed>>
     */
    private function candidatas(int $businessId, string $cnpj): array
    {
        if (strlen($cnpj) !== 14) {
            return [];
        }

        return DB::table('transactions as t')
            ->join('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $businessId)
            ->where('c.business_id', $businessId)
            ->where('t.type', 'purchase')
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(c.tax_number, '.', ''), '/', ''), '-', ''), ' ', '') = ?", [$cnpj])
            ->where(function ($q) {
                $q->whereNull('t.chave_entrada')->orWhereRaw('CHAR_LENGTH(t.chave_entrada) <> 44');
            })
            ->whereNotExists(function ($q) use ($businessId) {
                $q->from('nfe_dfe_recebidos as d')->where('d.business_id', $businessId)->whereColumn('d.transaction_id', 't.id');
            })
            ->orderByDesc('t.transaction_date')
            ->limit(10)
            ->get(['t.id', 't.ref_no', 't.transaction_date', 't.status', 't.final_total', 't.chave_entrada', 'c.name', 'c.supplier_business_name'])
            ->map(fn ($c) => $this->resumoDaCompra($c))
            ->all();
    }

    /** @return array<string, mixed> */
    private function resumoDaCompra(object $c): array
    {
        $fornecedor = trim((string) (($c->supplier_business_name ?? '') ?: ($c->name ?? '')));

        return [
            'id' => (int) $c->id,
            'ref_no' => (string) ($c->ref_no ?? ''),
            'data' => substr((string) $c->transaction_date, 0, 10),
            'status' => (string) $c->status,
            'recebida' => $c->status === 'received',
            'fornecedor' => $fornecedor !== '' ? $fornecedor : null,
            'total' => round((float) $c->final_total, 2),
            'total_texto' => $this->dinheiro((float) $c->final_total),
            'tem_nota' => $this->chaveValida((string) ($c->chave_entrada ?? '')) !== null,
        ];
    }

    /** Valor já formatado (num_f da empresa): a tela não formata dinheiro. */
    private function dinheiro(float $valor): string
    {
        return app(\App\Utils\Util::class)->num_f($valor, true);
    }

    private function compra(int $businessId, int $compraId): object
    {
        $compra = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'purchase')
            ->where('id', $compraId)
            ->first(['id', 'chave_entrada']);
        if ($compra === null) {
            abort(404);
        }

        return $compra;
    }

    private function chaveValida(string $texto): ?string
    {
        $digitos = preg_replace('/\D/', '', $texto) ?? '';

        return strlen($digitos) === 44 ? $digitos : null;
    }

    /** nNF: 9 dígitos na posição 26 da chave, sem os zeros à esquerda. */
    private function numeroDaChave(string $chave): string
    {
        return (string) (int) substr($chave, 25, 9);
    }
}
