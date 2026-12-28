<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Estoque\ContagemDaLoja;
use App\Services\Estoque\ContagemInventarioException;
use App\Services\Estoque\ContagemInventarioService;
use Illuminate\Support\Facades\DB;

/**
 * Inventário por RFID (caso G10, chave `inventario_rfid`, UC-VLOJ-566 a 568), por cima da contagem de estoque.
 *
 * A leitora de qualquer marca entrega uma lista de códigos EPC (texto ou CSV). Cada EPC é uma peça: na mesma contagem ele
 * conta uma vez, mesmo lido cem vezes. O que não está ligado a peça nenhuma volta na resposta para a pessoa ligar.
 * Aqui só se soma na contagem; quem mexe no saldo continua sendo a aprovação. Tier 0: empresa sempre explícita.
 */
final class EtiquetasRfid
{
    public const CHAVE = 'inventario_rfid';

    public function __construct(private readonly ContagemDaLoja $loja, private readonly ContagemInventarioService $contagem) {}

    /**
     * Os EPCs de um texto da leitora: um por linha, ou a coluna EPC de um CSV. Repetido sai uma vez.
     *
     * @return list<string>
     */
    public function epcs(string $texto): array
    {
        $achados = [];
        $coluna = null;
        foreach (preg_split('/\R/', $texto) ?: [] as $linha) {
            $celulas = array_map(fn (string $c) => strtoupper((string) preg_replace('/[\s"\'-]+/', '', $c)), preg_split('/[;,\t|]/', $linha) ?: []);
            if ($coluna === null && ($c = array_search('EPC', $celulas, true)) !== false) {
                $coluna = $c;

                continue;
            }
            foreach ($coluna === null ? $celulas : [$celulas[$coluna] ?? ''] as $c) {
                // EPC é hexadecimal, em blocos de 16 bits (24 letras no de 96 bits). Data e potência do sinal não passam.
                if (strlen($c) % 4 === 0 && preg_match('/^[0-9A-F]{16,64}$/', $c) === 1) {
                    $achados[$c] = true;

                    break;
                }
            }
        }

        return array_map('strval', array_keys($achados));
    }

    /**
     * @return array{contadas: int, repetidas: int, pecas: list<array{variation_id: int, nome: string, quantidade: int}>, fora_do_setor: list<array{variation_id: int, nome: string, quantidade: int}>, desconhecidas: list<string>}
     */
    public function ler(int $biz, object $contagem, string $texto, int $userId): array
    {
        $epcs = $this->epcs($texto);
        if ($epcs === []) {
            throw new ContagemInventarioException('sem_epc', 'Não achei código EPC aqui. Cole a lista da leitora ou envie o arquivo dela.');
        }

        return DB::transaction(function () use ($biz, $contagem, $epcs, $userId) {
            // Trava a contagem: duas leitoras ao mesmo tempo não contam a mesma etiqueta duas vezes.
            if (DB::table('estoque_contagens')->where('business_id', $biz)->where('id', $contagem->id)->lockForUpdate()->value('status') !== 'aberta') {
                throw new ContagemInventarioException('nao_aberta', 'Esta contagem não está aberta.');
            }
            $donas = [];
            $lidas = [];
            foreach (array_chunk($epcs, 1000) as $parte) {
                $donas += DB::table('loja_etiquetas_rfid as e')->join('variations as v', 'v.id', '=', 'e.variation_id')->where('e.business_id', $biz)->whereNull('v.deleted_at')
                    ->whereIn('e.epc', $parte)->pluck('e.variation_id', 'e.epc')->map(fn ($v) => (int) $v)->all();
                // Só vale como já lida enquanto o item contado existir: "contar de novo" apaga o item.
                $lidas += DB::table('loja_rfid_lidas as l')->join('estoque_contagem_itens as i', 'i.id', '=', 'l.item_id')->where('l.contagem_id', $contagem->id)
                    ->whereIn('l.epc', $parte)->pluck('l.item_id', 'l.epc')->all();
            }
            $porPeca = [];
            $desconhecidas = [];
            $repetidas = 0;
            foreach ($epcs as $epc) {
                match (true) {
                    ! isset($donas[$epc]) => $desconhecidas[] = $epc,
                    isset($lidas[$epc]) => $repetidas++,
                    default => $porPeca[$donas[$epc]][] = $epc,
                };
            }
            $noSetor = $this->loja->noSetor($biz, $contagem, array_keys($porPeca));
            $nomes = $this->nomes($biz, array_keys($porPeca));
            $contadas = $fora = [];
            foreach ($porPeca as $v => $lista) {
                $linha = ['variation_id' => $v, 'nome' => $nomes[$v] ?? 'Peça', 'quantidade' => count($lista)];
                if (! in_array($v, $noSetor, true)) {
                    $fora[] = $linha;

                    continue;
                }
                $this->contagem->registrar($biz, (int) $contagem->id, $v, (string) count($lista), $userId);
                $item = (int) DB::table('estoque_contagem_itens')->where('contagem_id', $contagem->id)->where('variation_id', $v)->value('id');
                foreach (array_chunk($lista, 500) as $parte) {
                    DB::table('loja_rfid_lidas')->upsert(array_map(fn (string $e) => ['business_id' => $biz, 'contagem_id' => $contagem->id, 'epc' => $e, 'item_id' => $item, 'created_at' => now(), 'updated_at' => now()], $parte),
                        ['contagem_id', 'epc'], ['item_id', 'updated_at']);
                }
                $contadas[] = $linha;
            }

            return ['contadas' => array_sum(array_column($contadas, 'quantidade')), 'repetidas' => $repetidas, 'pecas' => $contadas, 'fora_do_setor' => $fora, 'desconhecidas' => $desconhecidas];
        });
    }

    /**
     * Liga etiquetas a uma peça. Etiqueta que já é de outra só muda com `$trocar`.
     *
     * @return array{ligadas: int, nome: string}
     */
    public function ligar(int $biz, string $codigo, string $texto, bool $trocar, int $userId): array
    {
        $epcs = $this->epcs($texto);
        if ($epcs === []) {
            throw new ContagemInventarioException('sem_epc', 'Não achei código EPC aqui.');
        }
        $v = $this->contagem->resolverCodigo($biz, $codigo) ?? throw new ContagemInventarioException('codigo_desconhecido', "Código {$codigo} não encontrado. Confira a etiqueta da peça.");
        DB::transaction(function () use ($biz, $epcs, $v, $trocar, $userId) {
            $outras = 0;
            foreach (array_chunk($epcs, 1000) as $parte) {
                $outras += DB::table('loja_etiquetas_rfid')->where('business_id', $biz)->whereIn('epc', $parte)->where('variation_id', '<>', $v)->lockForUpdate()->count();
            }
            if ($outras > 0 && ! $trocar) {
                throw new ContagemInventarioException('ja_ligada', $outras === 1 ? '1 destas etiquetas já é de outra peça.' : "{$outras} destas etiquetas já são de outra peça.");
            }
            foreach (array_chunk($epcs, 500) as $parte) {
                DB::table('loja_etiquetas_rfid')->upsert(array_map(fn (string $e) => ['business_id' => $biz, 'epc' => $e, 'variation_id' => $v, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()], $parte),
                    ['business_id', 'epc'], ['variation_id', 'created_by', 'updated_at']);
            }
        });

        return ['ligadas' => count($epcs), 'nome' => $this->nomes($biz, [$v])[$v] ?? $codigo];
    }

    /** @param list<int> $ids @return array<int, string> */
    private function nomes(int $biz, array $ids): array
    {
        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereIn('v.id', $ids)->get(['v.id', 'p.name', 'p.type', 'v.name as grade'])
            ->mapWithKeys(fn (object $v) => [(int) $v->id => trim($v->name.' '.($v->type === 'variable' ? $v->grade : ''))])->all();
    }
}
