<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\CampanhaEmRede;
use Modules\ComunicacaoVisual\Services\Ia\IaDaRua;

/**
 * As leituras com IA (US-COMVIS-078), com a função "ia_da_rua" ligada. Nenhuma grava medida, orçamento, ponto ou relatório:
 * devolvem o que foi lido para a pessoa conferir. No limite de IA da empresa a resposta é 429, com a mensagem.
 */
class IaDaRuaController extends Controller
{
    use ExigeRecurso;

    private const RUA = ['comvis.os.update_status', 'comvis.orcamento.create', 'comvis.campo'];

    private const OS = ['comvis.os.update_status'];

    private const AUDIO = 'mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/ogg,audio/webm,audio/wav,audio/x-wav,video/webm,video/mp4,application/ogg';

    private const FOTO = 'mimetypes:image/jpeg,image/png,image/webp';

    private const MAXIMO = 'max:8192';

    public function __construct(private readonly IaDaRua $ia) {}

    public function medida(Request $request): JsonResponse
    {
        $biz = $this->entrar('ia_da_rua', self::RUA);
        $d = $request->validate(['foto' => ['required', 'file', self::FOTO, self::MAXIMO], 'area' => ['required', 'string', 'max:200'], 'referencia' => ['required', 'string', 'max:120'], 'tamanho_m' => ['required', 'numeric', 'gt:0', 'max:100']],
            ['foto.required' => 'Escolha a foto.', 'area.required' => 'Diga o que é para medir na foto.', 'referencia.required' => 'Diga um objeto de tamanho conhecido que aparece na foto.', 'tamanho_m.required' => 'Diga o tamanho do objeto, em metros.']);

        return $this->tentar(fn () => $this->ia->medida($biz, $d['foto'], $d['area'], $d['referencia'], (float) $d['tamanho_m'], (int) auth()->id()));
    }

    public function arte(Request $request, int $os): JsonResponse
    {
        $biz = $this->entrar('ia_da_rua', self::OS);
        $d = $request->validate(['arte' => ['nullable', 'file', self::FOTO, self::MAXIMO]]);

        return $this->tentar(fn () => $this->ia->arte($biz, $os, $d['arte'] ?? null, (int) auth()->id()));
    }

    public function relatorio(Request $request): JsonResponse
    {
        $biz = $this->entrar('ia_da_rua', self::RUA);
        $d = $request->validate(['texto' => ['nullable', 'required_without:audio', 'string', 'max:8000'], 'audio' => ['nullable', 'file', self::AUDIO, 'max:20480']],
            ['texto.required_without' => 'Grave o áudio ou escreva o que viu.']);

        return $this->tentar(fn () => $this->ia->relatorio($biz, $d['texto'] ?? null, $d['audio'] ?? null, (int) auth()->id()));
    }

    public function ouvir(Request $request): JsonResponse
    {
        $biz = $this->entrar('ia_da_rua', ['comvis.orcamento.create']);
        $d = $request->validate(['audio' => ['required', 'file', self::AUDIO, 'max:20480']], ['audio.required' => 'Grave o áudio do pedido.']);

        return $this->tentar(fn () => ['texto' => $this->ia->ouvir($biz, $d['audio'], (int) auth()->id()) ?: throw new \DomainException('Não ouvi fala no áudio. Grave de novo ou escreva.')]);
    }

    public function instalacao(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('ia_da_rua', self::OS);
        $d = $request->validate(['arte' => ['nullable', 'file', self::FOTO, self::MAXIMO]]);

        return $this->tentar(fn () => $this->ia->instalacao($biz, $id, $d['arte'] ?? null, (int) auth()->id()));
    }

    public function loja(int $id): JsonResponse
    {
        $biz = $this->entrar('ia_da_rua', self::OS);

        return $this->tentar(fn () => $this->ia->loja($biz, $id, (int) auth()->id()));
    }

    public function colunas(Request $request): JsonResponse
    {
        $biz = $this->entrar('ia_da_rua', self::OS);
        $d = $request->validate(['titulos' => ['required', 'array', 'min:1', 'max:80'], 'titulos.*' => ['nullable', 'string', 'max:120'], 'amostra' => ['nullable', 'array', 'max:5'], 'amostra.*' => ['array', 'max:80'], 'amostra.*.*' => ['nullable', 'string', 'max:200'], 'campanha_id' => ['nullable', 'integer', 'min:1']]);

        return $this->tentar(fn () => ['mapa' => $this->ia->colunas($biz, array_map('strval', $d['titulos']), $d['amostra'] ?? [], isset($d['campanha_id']) ? (int) app(CampanhaEmRede::class)->achar($biz, (int) $d['campanha_id'])->id : null, (int) auth()->id())]);
    }

    public function edital(Request $request): JsonResponse
    {
        $biz = $this->entrar('ia_da_rua', ['comvis.os.update_status', 'comvis.orcamento.create']);
        $d = $request->validate(['arquivo' => ['nullable', 'file', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp', 'max:15360'], 'texto' => ['nullable', 'string', 'max:60000']]);

        return $this->tentar(fn () => ['placas' => $this->ia->edital($biz, $d['arquivo'] ?? null, $d['texto'] ?? null, (int) auth()->id())]);
    }
}
