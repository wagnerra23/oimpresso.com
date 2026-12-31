<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Recursos;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\Recursos\CascoDoFornecedor;
use Modules\OficinaAuto\Services\Recursos\ComissaoDoMecanico;
use Modules\OficinaAuto\Services\Recursos\FichaDaOs;
use Modules\OficinaAuto\Services\Recursos\PecasDaOs;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;
use Modules\OficinaAuto\Services\Recursos\TemposDaOs;
use Modules\OficinaAuto\Services\Recursos\ValoresDaOs;

/** Ações das funções por empresa sobre um item da OS. */
class ItemRecursosController extends RecursoController
{
    /** campo => [função que o liga, regra, pode depois de fechar a OS?] */
    private const FICHA = [
        'seguranca' => ['orcamento', ['boolean'], false],
        'origem' => ['pecas', ['nullable', 'in:estoque,encomenda,cliente'], false],
        'condicao' => ['pecas', ['nullable', 'in:original,paralela,recondicionada,usada'], false],
        'fornecedor_id' => ['pecas', ['nullable', 'integer'], false],
        'custo_previsto' => ['pecas', ['nullable', 'numeric', 'min:0', 'max:9999999'], false],
        'previsto_para' => ['pecas', ['nullable', 'date_format:Y-m-d'], false],
        'casco_valor' => ['pecas', ['nullable', 'numeric', 'min:0', 'max:9999999'], false],
        'peca_velha' => ['pecas', ['nullable', 'in:entregue,dispensada,casco,descarte'], true],
        'garantia_dias' => ['garantia', ['nullable', 'integer', 'min:0', 'max:3650'], false],
        'garantia_km' => ['garantia', ['nullable', 'integer', 'min:0', 'max:1000000'], false],
        'mecanico_id' => ['equipe', ['nullable', 'integer'], false],
        'minutos_previstos' => ['equipe', ['nullable', 'integer', 'min:1', 'max:60000'], false],
        'posicao' => ['frota', ['nullable', 'string', 'max:40'], true],
        'numero_serie' => ['frota', ['nullable', 'string', 'max:60'], true],
    ];

    public function ficha(Request $r, ServiceOrder $order, int $item, RecursosDaOficina $recursos, FichaDaOs $ficha): JsonResponse
    {
        $on = $recursos->ligados((int) $order->business_id);
        $campos = array_filter(self::FICHA, fn ($c) => in_array($c[0], $on, true));
        abort_if($campos === [], 404);
        $dados = $r->validate(array_map(fn ($c) => ['sometimes', ...$c[1]], $campos));
        if (! app(ValoresDaOs::class)->veCusto()) {
            unset($dados['custo_previsto']); // a tela não recebeu o custo: o que voltou dela não vale por cima do gravado
        }
        $soDepois = array_filter($dados, fn ($k) => self::FICHA[$k][2], ARRAY_FILTER_USE_KEY);
        $linha = $this->item($order, $item, count($soDepois) !== count($dados));
        foreach (['mecanico_id' => 'users', 'fornecedor_id' => 'contacts'] as $campo => $tabela) {
            if (! empty($dados[$campo]) && DB::table($tabela)->where('business_id', $order->business_id)->where('id', $dados[$campo])->doesntExist()) {
                throw new RegraDaOficina('Pessoa ou empresa não encontrada.');
            }
        }
        if (($dados['origem'] ?? null) === 'cliente') {
            app(PecasDaOs::class)->marcarDoCliente($linha);
            unset($dados['origem']);
        }
        $dados === [] ?: $ficha->salvarItem($linha, $dados);

        return $this->ok('Item atualizado.');
    }

    public function receber(Request $r, ServiceOrder $order, int $item, PecasDaOs $pecas): JsonResponse
    {
        $custo = $r->validate(['custo' => ['nullable', 'numeric', 'min:0', 'max:9999999']])['custo'] ?? null;

        return $this->ok('Recebimento registrado.', ['aviso' => $pecas->receber($this->item($order, $item), $custo === null ? null : (float) $custo)]);
    }

    public function compra(Request $r, ServiceOrder $order, int $item, PecasDaOs $pecas): JsonResponse
    {
        return $this->ok('Compra ligada à OS.', ['aviso' => $pecas->ligarCompra($this->item($order, $item), (int) $r->validate(['compra_id' => ['required', 'integer']])['compra_id'])]);
    }

    public function retirar(Request $r, ServiceOrder $order, int $item, PecasDaOs $pecas): JsonResponse
    {
        $pecas->retirar($this->item($order, $item), (int) ($r->validate(['user_id' => ['nullable', 'integer']])['user_id'] ?? auth()->id()));

        return $this->ok('Retirada registrada.');
    }

    public function casco(Request $r, ServiceOrder $order, int $item, FichaDaOs $ficha, CascoDoFornecedor $casco): JsonResponse
    {
        $item = $this->item($order, $item, false);
        if ($casco->ligado((int) $order->business_id)) {
            $d = $r->validate(['quantidade' => ['nullable', 'numeric', 'gt:0', 'max:999999']]);
            $casco->voltou($item, isset($d['quantidade']) ? (float) $d['quantidade'] : null, auth()->id());
        } else {
            $ficha->salvarItem($item, ['casco_devolvido_em' => now()]);
        }

        return $this->ok('Casco devolvido.');
    }

    public function cascoRecusado(Request $r, ServiceOrder $order, int $item, CascoDoFornecedor $casco): JsonResponse
    {
        $item = $this->itemDoCasco($order, $item, $casco);
        $d = $r->validate(['quantidade' => ['required', 'numeric', 'gt:0', 'max:999999'], 'motivo' => ['required', 'string', 'max:190']]);
        $casco->recusou($item, (float) $d['quantidade'], $d['motivo'], auth()->id());

        return $this->ok('Casco recusado. O valor entrou no custo da OS.');
    }

    public function cascoCredito(Request $r, ServiceOrder $order, int $item, CascoDoFornecedor $casco): JsonResponse
    {
        $item = $this->itemDoCasco($order, $item, $casco);
        $d = $r->validate(['valor' => ['nullable', 'numeric', 'gt:0', 'max:9999999'], 'como' => ['nullable', 'string', 'max:190']]);
        $casco->recebeu($item, isset($d['valor']) ? (float) $d['valor'] : null, $d['como'] ?? null, auth()->id());

        return $this->ok('Crédito do casco registrado.');
    }

    /** É dinheiro: além de mudar a OS, a pessoa precisa poder ver valores. */
    private function itemDoCasco(ServiceOrder $order, int $item, CascoDoFornecedor $casco): \Modules\OficinaAuto\Entities\ServiceOrderItem
    {
        abort_unless($casco->ligado((int) $order->business_id), 404);
        abort_unless(app(ValoresDaOs::class)->podeVer(), 403);

        return $this->item($order, $item, false);
    }

    public function defeito(Request $r, ServiceOrder $order, int $item, PecasDaOs $pecas): JsonResponse
    {
        $d = $r->validate(['motivo' => ['required', 'string', 'max:255'], 'recuperado' => ['nullable', 'numeric', 'min:0', 'max:9999999']]);
        $pecas->defeito($this->item($order, $item, false), (float) ($d['recuperado'] ?? 0), $d['motivo']);

        return $this->ok('Defeito registrado.');
    }

    public function iniciar(Request $r, ServiceOrder $order, int $item, TemposDaOs $tempos): JsonResponse
    {
        $tempos->iniciar($this->item($order, $item), $this->mecanico($r));

        return $this->ok('Serviço iniciado.');
    }

    public function parar(Request $r, ServiceOrder $order, int $item, TemposDaOs $tempos): JsonResponse
    {
        $motivo = $r->validate(['motivo' => ['nullable', 'string', 'max:60']])['motivo'] ?? null;
        $tempos->parar($this->item($order, $item, false), $this->mecanico($r), $motivo);

        return $this->ok($motivo === null ? 'Serviço terminado.' : 'Serviço pausado.');
    }

    public function estornarComissao(Request $r, ServiceOrder $order, int $item, ComissaoDoMecanico $comissao): JsonResponse
    {
        $this->exigirGerente();
        $n = $comissao->estornar((int) $order->business_id, [(int) $this->item($order, $item, false)->id], $r->validate(['motivo' => ['required', 'string', 'max:120']])['motivo']);

        return $this->ok($n > 0 ? 'Comissão estornada.' : 'Não havia comissão neste serviço.');
    }

    /** Cada um marca o próprio tempo; o gerente pode marcar por outra pessoa. */
    private function mecanico(Request $r): int
    {
        $id = (int) ($r->validate(['user_id' => ['nullable', 'integer']])['user_id'] ?? auth()->id());
        abort_if($id !== (int) auth()->id() && ! $this->gerente(), 403);

        return $id;
    }
}
