<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\PurchaseLine;
use App\Scopes\ScopeByBusiness;
use App\Transaction;
use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Quando e de onde a mercadoria sai na devolução ao fornecedor (Devolução V3.2, onda 7 · decisão 1).
 *
 * Decisão do Luiz (2026-12-11): "O momento de saída de um material desses é via nota fiscal. Emitiu a
 * nota, baixou do estoque." E a mercadoria pode estar em outro local (ex.: o local "garantia", onde
 * entrou a peça quebrada do cliente), então cada item escolhe o local de onde sai.
 *
 *  - compra COM NF-e do fornecedor (e a NF-e de devolução de compra ligada): concluir separa a
 *    mercadoria (o saldo da compra já conta) e a ocorrência fica "a expedir"; o estoque sai quando a
 *    NF-e de devolução é AUTORIZADA (estado "expedida") e volta se ela for cancelada;
 *  - compra SEM nota (decisão da onda 6: "faz os lançamentos para que possa sair o produto do
 *    estoque"): o estoque sai ao concluir, e a ocorrência já nasce "expedida".
 *
 * Saída por local diferente do da compra: a mercadoria passa por uma transferência de estoque até o
 * local da compra e sai de lá (TransferenciaDaExpedicao), para o saldo físico e os lotes baterem nos
 * dois locais. Sem saldo no local escolhido, a devolução é recusada ao concluir e antes de emitir.
 *
 * Saída registrada à mão (`registrarSaida`): a nota foi emitida fora daqui, ou a mercadoria saiu sem
 * nota. O estoque sai na hora e a ocorrência não emite mais NF-e por aqui.
 *
 * O acerto no Financeiro acompanha a mercadoria: compra com NF-e lança a parcela ou o crédito quando
 * o estoque sai, e desfaz se a nota for cancelada. Nota rejeitada: nada foi lançado.
 *
 * Sem a chave (`compras.devolucao_expedicao`), tudo como na onda 5: sai ao concluir, do local da compra.
 *
 * Quem chama `sincronizar()`: a emissão pela gaveta e pelo "emitir ao concluir", o cancelamento da
 * NF-e pela gaveta, o evento NFeAutorizada (consulta do recibo em outra tela) e a abertura da gaveta
 * (rede de segurança para a nota autorizada ou cancelada por outro caminho). Idempotente: só mexe no
 * estoque quando o estado da nota e o da ocorrência discordam.
 *
 * Tier 0 (ADR 0093): `business_id` explícito; o local de saída é conferido contra a empresa.
 */
final class ExpedicaoDaDevolucaoCompra
{
    /** Saída à mão: a NF-e de devolução foi emitida fora deste sistema. */
    public const SAIDA_NOTA_EXTERNA = 'nota_externa';

    /** Saída à mão sem NF-e de devolução (ex.: recusada na entrega, voltou com a nota do fornecedor). */
    public const SAIDA_SEM_NOTA = 'sem_nota';

    public const SAIU_A_MAO = 'A saída desta devolução foi registrada à mão: a NF-e de devolução não é emitida por aqui.';

    public function __construct(
        private readonly ProductUtil $productUtil,
        private readonly TransferenciaDaExpedicao $transferencia,
        private readonly FinanceiroDaDevolucaoCompra $financeiro,
    ) {
    }

    /** A chave da onda 7 está ligada para esta empresa? Lista vazia = todas. Ou a empresa ligou `acerto_da_devolucao`. */
    public static function ligadaPara(int $businessId): bool
    {
        if (app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada($businessId, 'acerto_da_devolucao')) {
            return true;
        }
        if (! config('compras.devolucao_expedicao')) {
            return false;
        }
        $empresas = (array) config('compras.devolucao_expedicao_business_ids', []);

        return $empresas === [] || in_array($businessId, $empresas, true);
    }

    /**
     * Como a mercadoria desta compra vai sair: null (chave desligada: como antes), `conclusao` (sem
     * nota, ou sem a NF-e de devolução de compra ligada) ou `nota` (sai com a NF-e autorizada).
     */
    public function modo(int $businessId, Transaction $compra): ?string
    {
        if (! self::ligadaPara($businessId)) {
            return null;
        }
        $nfe = class_exists(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)
            && \Modules\NfeBrasil\Services\DevolucaoCompraService::ligadaPara($businessId);
        if ($nfe && app(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)->chaveDaCompra($businessId, (int) $compra->id) !== null) {
            return DevolucaoOcorrencia::EXPEDICAO_NOTA;
        }

        return DevolucaoOcorrencia::EXPEDICAO_CONCLUSAO;
    }

    /**
     * Confere os locais de saída pedidos (purchase_line_id → location_id): cada um tem de ser um
     * local desta empresa. Linha sem local fica com o local da compra.
     *
     * @param  array<int|string, mixed>  $locais
     * @return array<int, int> purchase_line_id → location_id
     */
    public function conferirLocais(int $businessId, array $locais): array
    {
        $pedidos = [];
        foreach ($locais as $linha => $local) {
            if ((int) $linha > 0 && (int) $local > 0) {
                $pedidos[(int) $linha] = (int) $local;
            }
        }
        if ($pedidos === []) {
            return [];
        }
        $daEmpresa = DB::table('business_locations')
            ->where('business_id', $businessId)
            ->whereIn('id', array_values(array_unique($pedidos)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        foreach ($pedidos as $local) {
            if (! in_array($local, $daEmpresa, true)) {
                throw new DevolucaoCompraRecusada('O local de saída escolhido não é desta empresa.');
            }
        }

        return $pedidos;
    }

    /**
     * Tira (sinal −1, a mercadoria sai) ou devolve (+1) ao estoque os itens da ocorrência. A saída é
     * sempre no local da compra, onde está o lote devolvido; o item que sai de outro local é
     * transferido para lá antes, e volta para o local de onde saiu quando a saída é desfeita.
     */
    public function moverEstoque(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $compra, int $sinal): void
    {
        $localDaCompra = (int) $compra->location_id;
        $usuario = (int) ($ocorrencia->created_by ?? $compra->created_by);
        $itens = $this->itensASair($businessId, $ocorrencia, $compra);

        if ($sinal < 0) {
            foreach ($this->porOutroLocal($itens, $localDaCompra) as $local => $doLocal) {
                $this->transferencia->conferirSaldo($businessId, $local, $doLocal, (int) $ocorrencia->id, false);
                $movimento = $this->transferencia->transferir($businessId, $local, $localDaCompra, $doLocal, $usuario, "Devolução {$ocorrencia->numero}: saída para o fornecedor");
                $this->transferencia->passarVendas($businessId, $movimento, $doLocal);
                $this->marcarMovimento($businessId, array_column($doLocal, 'item_id'), $movimento);
            }
        }

        foreach ($itens as $item) {
            // decreaseProductQuantity tira (novo − antigo): saída = (q, 0); volta = (0, q).
            $this->productUtil->decreaseProductQuantity(
                $item['product_id'],
                $item['variation_id'],
                $localDaCompra,
                $sinal < 0 ? $item['quantidade'] : 0,
                $sinal < 0 ? 0 : $item['quantidade']
            );
        }

        if ($sinal > 0) {
            foreach (array_unique(array_filter(array_column($itens, 'movimento'))) as $movimento) {
                $daTransferencia = array_values(array_filter($itens, fn (array $i) => $i['movimento'] === $movimento));
                $this->transferencia->devolverVendas($businessId, $movimento, $daTransferencia);
                $this->transferencia->desfazer($businessId, $movimento, $usuario, "Devolução {$ocorrencia->numero}: a saída foi desfeita");
            }
            $this->marcarMovimento($businessId, array_column($itens, 'item_id'), null);
        }
    }

    /**
     * Recusa agora, antes de concluir ou de emitir a NF-e, a saída que o local escolhido não
     * comporta: depois da nota autorizada não há mais como recusar.
     */
    public function conferirSaida(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $compra, bool $contarReservas): void
    {
        foreach ($this->porOutroLocal($this->itensASair($businessId, $ocorrencia, $compra), (int) $compra->location_id) as $local => $doLocal) {
            $this->transferencia->conferirSaldo($businessId, $local, $doLocal, (int) $ocorrencia->id, $contarReservas);
        }
    }

    /**
     * A linha pode voltar ao fornecedor mesmo já vendida? Só quando a peça está em outro local (o
     * cliente devolveu e ela foi para a garantia): lá o saldo é conferido, e os lotes são acertados na
     * transferência (TransferenciaDaExpedicao::passarVendas).
     */
    public function aceitaVendido(int $businessId, Transaction $compra, PurchaseLine $linha, ?int $local): bool
    {
        return self::ligadaPara($businessId)
            && $local !== null
            && $local !== (int) $compra->location_id
            && $this->transferencia->controlaEstoque($businessId, (int) $linha->product_id);
    }

    /**
     * Registra à mão a saída de uma devolução "a expedir": `nota_externa` (a NF-e de devolução foi
     * emitida fora daqui: pede a chave) ou `sem_nota` (pede o motivo). O estoque sai agora e o acerto
     * é lançado; para voltar atrás, cancela-se a devolução.
     *
     * @param  array{tipo?:string|null, chave?:string|null, motivo?:string|null}  $saida
     */
    public function registrarSaida(int $businessId, int $ocorrenciaId, array $saida, int $userId): DevolucaoOcorrencia
    {
        $tipo = (string) ($saida['tipo'] ?? '');
        $motivo = mb_substr(trim((string) ($saida['motivo'] ?? '')), 0, 255);
        $chave = null;
        if ($tipo === self::SAIDA_NOTA_EXTERNA) {
            $chave = $this->chaveDaNota((string) ($saida['chave'] ?? ''));
        } elseif ($tipo !== self::SAIDA_SEM_NOTA) {
            throw new DevolucaoCompraRecusada('Diga como a mercadoria saiu: com a nota emitida em outro lugar ou sem nota.');
        } elseif (mb_strlen($motivo) < 5) {
            throw new DevolucaoCompraRecusada('Diga por que a mercadoria saiu sem a NF-e de devolução.');
        }

        return DB::transaction(function () use ($businessId, $ocorrenciaId, $tipo, $chave, $motivo, $userId) {
            // A mesma trava do concluir: duas devoluções não registram a mesma chave ao mesmo tempo.
            DB::table('business')->where('id', $businessId)->lockForUpdate()->first();
            $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
                ->lockForUpdate()
                ->findOrFail($ocorrenciaId);
            if (! $o->contaNoAcumulado() || $o->expedicao !== DevolucaoOcorrencia::EXPEDICAO_NOTA || $o->expedida_em !== null) {
                throw new DevolucaoCompraRecusada("A {$o->numero} não está a expedir.");
            }
            $nota = $this->notaValendo($businessId, $ocorrenciaId);
            if ($nota !== null) {
                throw new DevolucaoCompraRecusada("A {$o->numero} já tem a NF-e de devolução nº {$nota->numero} ({$nota->status}): o estoque sai com ela.");
            }
            $compra = Transaction::where('business_id', $businessId)->where('type', 'purchase')->findOrFail($o->origem_transaction_id);
            if ($chave !== null) {
                $this->conferirChave($businessId, $compra, $o, $chave);
            }

            $this->moverEstoque($businessId, $o, $compra, -1);
            $o->fill([
                'estado' => DevolucaoOcorrencia::ESTADO_EXPEDIDA,
                'expedicao' => DevolucaoOcorrencia::EXPEDICAO_MANUAL,
                'expedida_em' => now(),
                'saida_manual' => ['tipo' => $tipo, 'chave' => $chave, 'motivo' => $motivo === '' ? null : $motivo, 'por' => $userId, 'em' => now()->toIso8601String()],
            ])->save();
            $this->financeiro->aplicarNaSaida($businessId, $o, $userId);
            Log::info('DevolucaoCompra.saida_manual', ['business_id' => $businessId, 'ocorrencia_id' => $ocorrenciaId, 'tipo' => $tipo]);

            return $o;
        });
    }

    /** Chave de acesso de uma NF-e (modelo 55) com o dígito verificador certo. */
    private function chaveDaNota(string $texto): string
    {
        $chave = preg_replace('/\D/', '', $texto) ?? '';
        $ok = strlen($chave) === 44 && substr($chave, 20, 2) === '55';
        if ($ok) {
            $soma = 0;
            for ($i = 0; $i < 43; $i++) {
                $soma += (int) $chave[42 - $i] * (2 + $i % 8);
            }
            $resto = $soma % 11;
            $ok = (int) $chave[43] === ($resto < 2 ? 0 : 11 - $resto);
        }
        if (! $ok) {
            throw new DevolucaoCompraRecusada('A chave de acesso da NF-e de devolução não confere: são 44 números, de uma nota modelo 55.');
        }

        return $chave;
    }

    /** A chave não é a da nota de entrada nem a de outra devolução que vale. */
    private function conferirChave(int $businessId, Transaction $compra, DevolucaoOcorrencia $o, string $chave): void
    {
        if (preg_replace('/\D/', '', (string) $compra->getAttribute('chave_entrada')) === $chave) {
            throw new DevolucaoCompraRecusada('Esta é a chave da nota de entrada. Informe a da NF-e de devolução.');
        }
        $outra = DB::table('devolucao_ocorrencias')
            ->where('business_id', $businessId)
            ->where('id', '<>', $o->id)
            ->whereNull('cancelada_em')
            ->where('saida_manual->chave', $chave)
            ->value('numero');
        if ($outra !== null) {
            throw new DevolucaoCompraRecusada("Esta NF-e já foi registrada na {$outra}.");
        }
    }

    /** A conferência de antes da emissão, pela ocorrência. Sem expedição pela nota, nada a conferir. */
    public function conferirAntesDaNota(int $businessId, int $ocorrenciaId): void
    {
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
            ->find($ocorrenciaId);
        if ($o !== null && $o->expedicao === DevolucaoOcorrencia::EXPEDICAO_MANUAL) {
            throw new DevolucaoCompraRecusada(self::SAIU_A_MAO);
        }
        if ($o === null || $o->expedicao !== DevolucaoOcorrencia::EXPEDICAO_NOTA || $o->expedida_em !== null || ! $o->contaNoAcumulado()) {
            return;
        }
        $compra = Transaction::where('business_id', $businessId)->where('type', 'purchase')->find($o->origem_transaction_id);
        if ($compra !== null) {
            $this->conferirSaida($businessId, $o, $compra, false);
        }
    }

    /**
     * Itens da ocorrência com quantidade, na unidade base.
     *
     * @return list<array{item_id:int, product_id:int, variation_id:int, purchase_line_id:int, quantidade:float, custo:float, custo_com_imposto:float, local:int, movimento:int, controla:bool}>
     */
    private function itensASair(int $businessId, DevolucaoOcorrencia $ocorrencia, Transaction $compra): array
    {
        $itens = [];
        $linhas = DB::table('devolucao_ocorrencia_itens as i')
            ->join('purchase_lines as pl', 'pl.id', '=', 'i.purchase_line_id')
            ->where('i.business_id', $businessId)
            ->where('i.ocorrencia_id', $ocorrencia->id)
            ->where('pl.transaction_id', $compra->id)
            ->orderBy('i.id')
            ->get(['i.id', 'i.quantidade', 'i.destino_location_id', 'i.movimento_transaction_id', 'i.purchase_line_id', 'pl.product_id', 'pl.variation_id', 'pl.purchase_price', 'pl.purchase_price_inc_tax']);
        foreach ($linhas as $l) {
            $quantidade = round((float) $l->quantidade, 4);
            if ($quantidade <= 0) {
                continue;
            }
            $itens[] = [
                'item_id' => (int) $l->id,
                'product_id' => (int) $l->product_id,
                'variation_id' => (int) $l->variation_id,
                'purchase_line_id' => (int) $l->purchase_line_id,
                'quantidade' => $quantidade,
                'custo' => (float) $l->purchase_price,
                'custo_com_imposto' => (float) $l->purchase_price_inc_tax,
                'local' => (int) ($l->destino_location_id ?? $compra->location_id),
                'movimento' => (int) ($l->movimento_transaction_id ?? 0),
                'controla' => $this->transferencia->controlaEstoque($businessId, (int) $l->product_id),
            ];
        }

        return $itens;
    }

    /**
     * Os itens com controle de estoque que saem de um local que não é o da compra, por local.
     *
     * @param  list<array{item_id:int, product_id:int, variation_id:int, purchase_line_id:int, quantidade:float, custo:float, custo_com_imposto:float, local:int, movimento:int, controla:bool}>  $itens
     * @return array<int, list<array{item_id:int, product_id:int, variation_id:int, purchase_line_id:int, quantidade:float, custo:float, custo_com_imposto:float, local:int, movimento:int, controla:bool}>>
     */
    private function porOutroLocal(array $itens, int $localDaCompra): array
    {
        $grupos = [];
        foreach ($itens as $item) {
            if ($item['controla'] && $item['local'] !== $localDaCompra) {
                $grupos[$item['local']][] = $item;
            }
        }

        return $grupos;
    }

    /** @param  list<int>  $itemIds */
    private function marcarMovimento(int $businessId, array $itemIds, ?int $movimentoId): void
    {
        DB::table('devolucao_ocorrencia_itens')
            ->where('business_id', $businessId)
            ->whereIn('id', $itemIds)
            ->update(['movimento_transaction_id' => $movimentoId]);
    }

    /**
     * Acerta o estoque de uma ocorrência que sai com a nota pelo estado da NF-e de devolução:
     * autorizada e ainda não saiu → sai (estado "expedida"); saiu e a nota não vale mais (cancelada)
     * → volta (estado "concluida", a expedir de novo). Devolve 'saiu', 'voltou', 'sem_saldo' (o
     * estoque não comporta o movimento: nada muda e a gaveta avisa e tenta de novo ao abrir) ou null.
     */
    public function sincronizar(int $businessId, int $ocorrenciaId): ?string
    {
        try {
            return $this->acertarPelaNota($businessId, $ocorrenciaId);
        } catch (DevolucaoCompraRecusada $e) {
            // A nota já foi autorizada (ou cancelada) na SEFAZ: não há o que recusar, só o que avisar.
            Log::warning('DevolucaoCompra.expedicao_sem_saldo', ['business_id' => $businessId, 'ocorrencia_id' => $ocorrenciaId, 'motivo' => $e->getMessage()]);

            return 'sem_saldo';
        }
    }

    private function acertarPelaNota(int $businessId, int $ocorrenciaId): ?string
    {
        return DB::transaction(function () use ($businessId, $ocorrenciaId) {
            $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('area', DevolucaoOcorrencia::AREA_COMPRA)
                ->lockForUpdate()
                ->find($ocorrenciaId);
            if ($o === null || $o->expedicao !== DevolucaoOcorrencia::EXPEDICAO_NOTA || ! $o->contaNoAcumulado()) {
                return null;
            }
            $autorizada = $this->notaAutorizada($businessId, $ocorrenciaId);
            $compra = Transaction::where('business_id', $businessId)->where('type', 'purchase')->find($o->origem_transaction_id);
            if ($compra === null) {
                return null;
            }

            if ($autorizada && $o->expedida_em === null) {
                $this->moverEstoque($businessId, $o, $compra, -1);
                $o->fill(['estado' => DevolucaoOcorrencia::ESTADO_EXPEDIDA, 'expedida_em' => now()])->save();
                $this->acertoDaSaida($businessId, $o);
                Log::info('DevolucaoCompra.expedida', ['business_id' => $businessId, 'ocorrencia_id' => $ocorrenciaId]);

                return 'saiu';
            }
            if ($autorizada) {
                // Já saiu: só o acerto que não pôde ser lançado na hora tenta de novo.
                $this->acertoDaSaida($businessId, $o);

                return null;
            }
            if ($o->expedida_em !== null) {
                $this->moverEstoque($businessId, $o, $compra, 1);
                $o->fill(['estado' => DevolucaoOcorrencia::ESTADO_CONCLUIDA, 'expedida_em' => null])->save();
                $this->acertoDaVolta($businessId, $o);
                Log::info('DevolucaoCompra.expedicao_desfeita', ['business_id' => $businessId, 'ocorrencia_id' => $ocorrenciaId]);

                return 'voltou';
            }

            return null;
        });
    }

    /** Lança o acerto. A nota já vale: se o Financeiro recusar, o estoque sai assim mesmo e a gaveta avisa. */
    private function acertoDaSaida(int $businessId, DevolucaoOcorrencia $o): void
    {
        try {
            DB::transaction(fn () => $this->financeiro->aplicarNaSaida($businessId, $o, (int) ($o->created_by ?? 0)));
        } catch (DevolucaoCompraRecusada $e) {
            $o->refresh();
            Log::warning('DevolucaoCompra.acerto_nao_lancado', ['business_id' => $businessId, 'ocorrencia_id' => (int) $o->id, 'motivo' => $e->getMessage()]);
        }
    }

    /** A nota não vale mais: desfaz o acerto, ou o mantém (com aviso) se ele já andou no Financeiro. */
    private function acertoDaVolta(int $businessId, DevolucaoOcorrencia $o): void
    {
        try {
            DB::transaction(fn () => $this->financeiro->suspender($businessId, $o));
        } catch (DevolucaoCompraRecusada $e) {
            $o->refresh();
            Log::warning('DevolucaoCompra.acerto_mantido', ['business_id' => $businessId, 'ocorrencia_id' => (int) $o->id, 'motivo' => $e->getMessage()]);
        }
    }

    /** A NF-e de devolução da ocorrência está autorizada (e não cancelada)? */
    public function notaAutorizada(int $businessId, int $ocorrenciaId): bool
    {
        return $this->notaValendo($businessId, $ocorrenciaId)?->status === 'autorizada';
    }

    /** A NF-e de devolução que vale ou está a caminho (nem rejeitada nem cancelada). */
    private function notaValendo(int $businessId, int $ocorrenciaId): ?\Modules\NfeBrasil\Models\NfeEmissao
    {
        if (! class_exists(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)) {
            return null;
        }

        return app(\Modules\NfeBrasil\Services\DevolucaoCompraService::class)->nfeDaOcorrencia($businessId, $ocorrenciaId);
    }

    /**
     * Para a gaveta: como a mercadoria sai e se já saiu, e de quais locais.
     *
     * @return array{modo:string, saiu:bool, expedida_em:?string, texto:string, locais:list<string>, cancelada:bool, pode_registrar_saida:bool}|null
     */
    public function resumo(int $businessId, DevolucaoOcorrencia $o, int $localDaCompra): ?array
    {
        if (! $o->contaNoAcumulado() && $o->estado !== DevolucaoOcorrencia::ESTADO_CANCELADA) {
            return null;
        }
        $modo = $o->expedicao ?? 'conclusao_antiga';
        $locais = DB::table('devolucao_ocorrencia_itens as i')
            ->join('business_locations as l', function ($j) use ($localDaCompra) {
                $j->on('l.id', '=', DB::raw('COALESCE(i.destino_location_id, '.(int) $localDaCompra.')'))->on('l.business_id', '=', 'i.business_id');
            })
            ->where('i.business_id', $businessId)
            ->where('i.ocorrencia_id', $o->id)
            ->distinct()
            ->orderBy('l.name')
            ->pluck('l.name')
            ->map(fn ($n) => (string) $n)
            ->all();
        $saiu = $o->estoqueSaiu();
        $cancelada = $o->estado === DevolucaoOcorrencia::ESTADO_CANCELADA;
        $texto = match (true) {
            // Cancelar não apaga `expedida_em`: é ela que diz se a mercadoria chegou a sair.
            $cancelada && $modo === DevolucaoOcorrencia::EXPEDICAO_NOTA && $o->expedida_em === null => 'Devolução cancelada antes de a mercadoria sair: o estoque não mudou.',
            $cancelada => 'Devolução cancelada: a mercadoria que tinha saído voltou ao estoque.',
            $modo === DevolucaoOcorrencia::EXPEDICAO_NOTA && ! $saiu && $this->notaAutorizada($businessId, (int) $o->id) => 'A NF-e de devolução foi autorizada, mas o estoque não saiu: falta saldo no local de saída. Acerte o estoque desse local e abra esta devolução de novo.',
            $modo === DevolucaoOcorrencia::EXPEDICAO_NOTA && ! $saiu => 'A expedir: o estoque sai quando a NF-e de devolução for autorizada.',
            $modo === DevolucaoOcorrencia::EXPEDICAO_MANUAL => $this->textoDaSaidaManual((array) $o->saida_manual),
            $modo === DevolucaoOcorrencia::EXPEDICAO_NOTA => 'Expedida com a NF-e de devolução: o estoque saiu na autorização.',
            $modo === DevolucaoOcorrencia::EXPEDICAO_CONCLUSAO => 'Compra sem nota: o estoque saiu ao concluir.',
            default => 'O estoque saiu ao concluir, do local da compra.',
        };

        return [
            'modo' => $modo,
            'saiu' => $saiu,
            'expedida_em' => $o->expedida_em?->format('d/m/Y H:i'),
            'texto' => $texto,
            'locais' => $locais,
            'cancelada' => $cancelada,
            // A expedir e sem nota valendo: a saída pode ser registrada à mão.
            'pode_registrar_saida' => $o->contaNoAcumulado() && $modo === DevolucaoOcorrencia::EXPEDICAO_NOTA && ! $saiu
                && $this->notaValendo($businessId, (int) $o->id) === null,
        ];
    }

    /** @param  array<string, mixed>  $saida */
    private function textoDaSaidaManual(array $saida): string
    {
        $motivo = trim((string) ($saida['motivo'] ?? ''));
        if (($saida['tipo'] ?? null) === self::SAIDA_NOTA_EXTERNA) {
            $chave = (string) ($saida['chave'] ?? '');

            return 'Saída registrada à mão com a NF-e de devolução nº '.(int) substr($chave, 25, 9).", emitida fora deste sistema (chave {$chave}).".($motivo === '' ? '' : " {$motivo}");
        }

        return 'Saída registrada à mão, sem NF-e de devolução: '.$motivo;
    }
}
