<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Quem pediu, aprovou, recebeu, mudou e excluiu cada documento de compra (US-ESTOQUE-012). Só acrescenta: não há tela nem
 * código que mude ou apague linha, e cada uma leva o selo da anterior. Se alguém mexer no banco, `conferir` acusa onde.
 */
final class TrilhaDeCompras
{
    private const TIPOS = ['purchase_requisition', 'purchase_order', 'purchase'];

    private const CAMPOS = ['status', 'final_total', 'contact_id', 'location_id', 'transaction_date', 'delivery_date', 'pedido_encerrado_em'];

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    public function doDocumento(Transaction $t, string $acao): void
    {
        if (! in_array($t->type, self::TIPOS, true)) {
            return;
        }
        $dados = [];
        if ($acao === 'mudou') {
            foreach (array_intersect(array_keys($t->getChanges()), self::CAMPOS) as $campo) {
                $dados[$campo] = [$t->getOriginal($campo) === null ? null : (string) $t->getOriginal($campo), $t->getAttribute($campo) === null ? null : (string) $t->getAttribute($campo)];
                // Datas e valores voltam do banco em outro formato: só o que mudou de verdade entra.
                if ($dados[$campo][0] === $dados[$campo][1] || (is_numeric($dados[$campo][0]) && is_numeric($dados[$campo][1]) && abs((float) $dados[$campo][0] - (float) $dados[$campo][1]) < 0.00005)) {
                    unset($dados[$campo]);
                }
            }
            if ($dados === []) {
                return;
            }
        }
        if ($t->getAttribute('type') === 'purchase' && (($acao === 'criou' && $t->status === 'received') || ($dados['status'][1] ?? null) === 'received')) {
            $acao = 'recebeu';
        }
        $this->anotar((int) $t->business_id, (int) $t->id, $acao, $dados + ['total' => (string) round((float) $t->final_total, 4)], auth()->id() === null ? (int) $t->created_by : (int) auth()->id(), (string) $t->ref_no);
    }

    /** O que o documento pede: produto, quantidade e preço. Serve à trilha e à alçada, que olham o mesmo. @return list<string> */
    public static function itens(int $documentoId): array
    {
        return DB::table('purchase_lines as l')->join('variations as v', 'v.id', '=', 'l.variation_id')->where('l.transaction_id', $documentoId)->orderBy('v.sub_sku')->orderBy('l.id')
            ->get(['v.sub_sku', 'l.variation_id', 'l.quantity', 'l.purchase_price_inc_tax'])
            ->map(fn ($l) => ($l->sub_sku ?: "#{$l->variation_id}").': '.rtrim(rtrim((string) $l->quantity, '0'), '.').' x '.rtrim(rtrim((string) $l->purchase_price_inc_tax, '0'), '.'))->all();
    }

    /** Troca de item, quantidade ou preço deixa linha mesmo quando o total ficou igual. @param list<string>|null $antes nulo = regra desligada */
    public function itensMudaram(Transaction $t, ?array $antes): void
    {
        $agora = $antes === null || $antes === [] ? [] : self::itens((int) $t->id);
        if ($antes !== null && $antes !== [] && $agora !== $antes) {
            $this->anotar((int) $t->business_id, (int) $t->id, 'mudou', ['itens' => [implode('; ', array_diff($antes, $agora)), implode('; ', array_diff($agora, $antes))]], auth()->id() === null ? (int) $t->created_by : (int) auth()->id(), (string) $t->ref_no);
        }
    }

    /** @return list<string>|null os itens antes da edição, só para quem usa a trilha */
    public function antesDeMudar(Transaction $t): ?array
    {
        return $t->exists && ! $t->wasRecentlyCreated && $this->regras->ligada((int) $t->business_id, 'trilha_de_compras') ? self::itens((int) $t->id) : null;
    }

    /** @param array<string, mixed> $dados */
    public function anotar(int $empresa, int $documentoId, string $acao, array $dados, int $usuario, ?string $numero = null): void
    {
        if (! $this->regras->ligada($empresa, 'trilha_de_compras')) {
            return;
        }
        DB::transaction(function () use ($empresa, $documentoId, $acao, $dados, $usuario, $numero): void {
            DB::table('business')->where('id', $empresa)->lockForUpdate()->value('id'); // uma corrente por empresa, sem duas pontas
            $linha = ['business_id' => $empresa, 'transaction_id' => $documentoId, 'acao' => $acao, 'dados' => json_encode($dados, JSON_UNESCAPED_UNICODE),
                'documento' => mb_substr($numero ?? (string) DB::table('transactions')->where('id', $documentoId)->value('ref_no'), 0, 40), 'created_by' => $usuario, 'created_at' => now()->format('Y-m-d H:i:s')];
            $linha['anterior'] = (string) (DB::table('compras_trilha')->where('business_id', $empresa)->orderByDesc('id')->value('selo') ?? str_repeat('0', 64));
            $linha['selo'] = $this->selo($linha);
            $id = DB::table('compras_trilha')->insertGetId($linha);
            // A ponta da corrente fica à parte: sem ela, apagar as últimas linhas deixaria o resto inteiro e ninguém veria.
            $ponta = DB::table('compras_trilha_ponta')->where('business_id', $empresa);
            $ponta->exists() ? $ponta->update(['ultima' => $id, 'selo' => $linha['selo']]) : DB::table('compras_trilha_ponta')->insert(['business_id' => $empresa, 'ultima' => $id, 'selo' => $linha['selo']]);
        });
    }

    /** A primeira linha que não bate com o selo, a última se foi apagada, ou nulo se a corrente está inteira. */
    public function conferir(int $empresa): ?int
    {
        $anterior = str_repeat('0', 64);
        foreach (DB::table('compras_trilha')->where('business_id', $empresa)->orderBy('id')->lazy(1000) as $l) {
            if ($l->anterior !== $anterior || $l->selo !== $this->selo((array) $l)) {
                return (int) $l->id;
            }
            $anterior = $l->selo;
        }
        $ponta = DB::table('compras_trilha_ponta')->where('business_id', $empresa)->first();

        return $ponta !== null && $ponta->selo !== $anterior ? (int) $ponta->ultima : null;
    }

    private function selo(array $l): string
    {
        // O MySQL reordena as chaves do JSON: ordenar antes deixa o texto igual na ida e na volta.
        $dados = json_decode((string) $l['dados'], true) ?? [];
        ksort($dados);

        return hash('sha256', implode('|', [$l['business_id'], $l['transaction_id'], $l['documento'], $l['acao'], json_encode($dados), $l['created_by'], $l['created_at'], $l['anterior']]));
    }
}
