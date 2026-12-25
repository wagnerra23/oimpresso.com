<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\ArquivosDaOs;
use Modules\ComunicacaoVisual\Services\FichaDaOs;

/**
 * Arte e fotos da OS, com os mesmos formatos e o mesmo tamanho do arquivo do orçamento (UC-CVFIC-01).
 *
 *   POST   /comunicacao-visual/api/os/{os}/arquivos { arquivos[], troca? } · DELETE …/os/{os}/arquivos/{media}
 *
 * Permissão de mudar a OS ou de criar orçamento. Tier 0 (ADR 0093): a empresa vem da sessão; OS ou arquivo de outra é 404.
 */
class OsArquivoController extends Controller
{
    use ExigeRecurso;

    public const PERMISSOES = ['comvis.os.update_status', 'comvis.orcamento.create'];

    public function __construct(private readonly ArquivosDaOs $arquivos, private readonly FichaDaOs $ficha) {}

    public function store(Request $request, int $os): JsonResponse
    {
        $this->exigirPermissao(self::PERMISSOES);
        $maxMb = (int) config('comunicacao-visual.arte_max_mb', 50);
        $formatos = OrcamentoArquivoController::EXTENSOES;
        $d = $request->validate([
            'arquivos' => ['required', 'array', 'min:1', 'max:10'],
            'arquivos.*' => ['file', 'max:'.$maxMb * 1024, 'extensions:'.implode(',', $formatos)],
            'troca' => ['nullable', 'integer', 'min:1'],
        ], [
            'arquivos.required' => 'Escolha ao menos um arquivo.', 'arquivos.max' => 'Envie no máximo 10 arquivos de cada vez.',
            'arquivos.*.max' => "Cada arquivo pode ter no máximo {$maxMb} MB. Para arte maior, exporte em PDF.",
            'arquivos.*.uploaded' => "O arquivo não chegou inteiro. Confira se tem até {$maxMb} MB e tente de novo.",
            'arquivos.*.extensions' => 'Formato não aceito. Use: '.implode(', ', $formatos).'. Arte em SVG: exporte em PDF.',
        ]);
        $biz = $this->biz();

        return $this->tentar(function () use ($biz, $os, $request, $d) {
            $this->arquivos->anexar($biz, $os, array_values($request->file('arquivos')), (int) auth()->id(), isset($d['troca']) ? (int) $d['troca'] : null);

            return $this->ficha->arquivos($biz, $os);
        }, 201);
    }

    public function destroy(int $os, int $media): JsonResponse
    {
        $this->exigirPermissao(self::PERMISSOES);
        $biz = $this->biz();

        return $this->tentar(function () use ($biz, $os, $media) {
            $this->arquivos->remover($biz, $os, $media, (int) auth()->id());

            return $this->ficha->arquivos($biz, $os);
        });
    }
}
