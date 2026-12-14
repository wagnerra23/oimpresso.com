<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Encerramento;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Dossie;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Entities\Quesito;
use Modules\Juridico\Services\Dossie\GeradorDoDossie;
use Modules\Juridico\Services\RegistroDeAcesso;
use RuntimeException;
use ZipArchive;

/**
 * Encerramento e exportação do caso do escritório (US-JURIDICO-021 · ADR 0468).
 *
 * Decisão [W] de 2026-12-08: encerrar NÃO apaga nem marca nada para descarte. Encerrar muda a situação para
 * `encerrado` com o resultado (o mesmo da US-JURIDICO-008); o caso, as provas e o registro de acesso continuam.
 * Exportar entrega ao escritório um ZIP com tudo que o caso guarda: dados do caso, lista de provas com os
 * arquivos originais, matriz prova × quesito, as versões do dossiê e o registro de acesso. Exportar é leitura:
 * vale também no escritório em só leitura (US-JURIDICO-020). As duas ações gravam em jr_acessos.
 */
final class EncerramentoDoCaso
{
    public function __construct(private readonly RegistroDeAcesso $registro) {}

    public function encerrar(Caso $caso, Authenticatable $user, string $resultado): Caso
    {
        if (! array_key_exists($resultado, (array) config('juridico.resultados_caso'))) {
            throw ValidationException::withMessages(['resultado' => 'Diga como o caso terminou: deferido, negado ou sem decisão.']);
        }
        if ($caso->situacao === 'encerrado') {
            throw ValidationException::withMessages(['resultado' => 'Este caso já está encerrado.']);
        }
        $caso->fill(['situacao' => 'encerrado', 'resultado' => $resultado])->save();
        $this->registro->doCaso($caso, $user, 'caso_encerrado', ['resultado' => $resultado]);

        return $caso;
    }

    /** Monta o ZIP do caso num arquivo temporário e devolve o caminho. Quem chama apaga depois de enviar. */
    public function exportar(Caso $caso, Authenticatable $user): string
    {
        $disco = Storage::disk((string) config('juridico.disco'));
        $tmp = tempnam(sys_get_temp_dir(), 'jr-caso-');
        $zip = new ZipArchive();
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível montar o arquivo do caso.');
        }

        $zip->addFromString('caso.json', (string) json_encode([
            'id' => (int) $caso->id,
            'tipo' => $caso->tipo,
            'beneficio_alvo' => $caso->beneficio_alvo,
            'situacao' => $caso->situacao,
            'resultado' => $caso->resultado,
            'aberto_em' => $caso->created_at?->toIso8601String(),
            'exportado_em' => now()->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $provas = Prova::query()->where('caso_id', $caso->id)->orderBy('id')->get();
        $linhas = [['id', 'tipo', 'titulo', 'data_documento', 'leitura', 'sha256', 'arquivo_no_zip']];
        foreach ($provas as $p) {
            $noZip = '';
            if ($p->arquivo !== null && $disco->exists($p->arquivo)) {
                $noZip = 'provas/prova-'.$p->id.'.'.pathinfo($p->arquivo, PATHINFO_EXTENSION);
                $zip->addFromString($noZip, (string) $disco->get($p->arquivo));
            }
            $linhas[] = [$p->id, $p->tipo, $p->titulo, $p->data_documento?->toDateString(), $p->leitura, $p->sha256, $noZip];
        }
        $zip->addFromString('provas.csv', $this->csv($linhas));

        $quesitos = Quesito::query()->pluck('codigo', 'id');
        $matriz = [['prova_id', 'quesito', 'forca']];
        foreach (ProvaQuesito::query()->whereIn('prova_id', $provas->pluck('id'))->orderBy('id')->get() as $l) {
            $matriz[] = [$l->prova_id, $quesitos[$l->quesito_id] ?? $l->quesito_id, $l->forca];
        }
        $zip->addFromString('matriz.csv', $this->csv($matriz));

        foreach (Dossie::query()->where('caso_id', $caso->id)->orderBy('versao')->get() as $d) {
            $caminho = GeradorDoDossie::caminho($caso, (int) $d->versao);
            if ($disco->exists($caminho)) {
                $zip->addFromString('dossies/dossie-v'.$d->versao.'.pdf', (string) $disco->get($caminho));
            }
        }

        // O registro desta exportação entra antes, para o arquivo já carregar a própria saída.
        $this->registro->doCaso($caso, $user, 'exportado', ['caso_completo' => true, 'provas' => $provas->count()]);
        $acessos = [['quando', 'user_id', 'acao']];
        foreach (Acesso::query()->where('caso_id', $caso->id)->orderBy('id')->get() as $a) {
            $acessos[] = [$a->created_at?->toIso8601String(), $a->user_id, $a->acao];
        }
        $zip->addFromString('registro-de-acesso.csv', $this->csv($acessos));
        $zip->close();

        return $tmp;
    }

    /** @param list<list<mixed>> $linhas */
    private function csv(array $linhas): string
    {
        $h = fopen('php://temp', 'r+');
        foreach ($linhas as $l) {
            fputcsv($h, array_map(fn ($v) => $v === null ? '' : (string) $v, $l), ';', '"', '');
        }
        rewind($h);
        $csv = (string) stream_get_contents($h);
        fclose($h);

        return "\u{FEFF}".$csv;
    }
}
