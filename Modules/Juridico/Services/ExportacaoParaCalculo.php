<?php

namespace Modules\Juridico\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;
use RuntimeException;
use ZipArchive;

/**
 * Pacote para a ferramenta de cálculo do advogado — Cálculo Jurídico ou Previdenciarista (US-JURIDICO-004).
 *
 * As duas recebem o PDF do CNIS como entrada; o pacote leva:
 *  - cnis.pdf          → o extrato que o advogado anexou (quando anexou), para importar na ferramenta;
 *  - vinculos.csv      → os vínculos lidos aqui (separador ;, UTF-8), para conferir com o que a ferramenta ler;
 *  - resumo.json       → tempo sem concomitância, pendências e o tipo do caso;
 *  - LEIA-ME.txt       → como importar no destino escolhido.
 *
 * Nenhum valor de benefício, salário de contribuição ou RMI é calculado ou exportado: a conta é da ferramenta
 * (decisão do doc do plano, aba Juridico). Layout da planilha [a conferir com cada parceiro].
 */
class ExportacaoParaCalculo
{
    public const CABECALHO = ['seq', 'nit', 'codigo_emp', 'origem', 'tipo_filiado', 'inicio', 'fim', 'ultima_remuneracao', 'indicadores', 'pendente', 'beneficio', 'dias'];

    /** @return string caminho do .zip temporário (o chamador apaga depois de enviar) */
    public function pacote(Caso $caso, string $destino, Cnis $leitura): string
    {
        $destinos = (array) config('juridico.destinos_exportacao');
        if (! isset($destinos[$destino])) {
            throw ValidationException::withMessages(['destino' => 'Destino de exportação desconhecido.']);
        }
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Extensão zip do PHP ausente.');
        }

        $caminho = tempnam(sys_get_temp_dir(), 'jr-exp-');
        if ($caminho === false) {
            throw new RuntimeException('Não foi possível criar o arquivo temporário.');
        }
        $zip = new ZipArchive();
        if ($zip->open($caminho, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível montar o pacote.');
        }
        $zip->addFromString('vinculos.csv', $this->csv((array) $leitura->vinculos));
        $zip->addFromString('resumo.json', (string) json_encode($this->resumo($caso, $leitura, $destinos[$destino]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $temPdf = $leitura->arquivo !== null && Storage::disk((string) config('juridico.disco'))->exists($leitura->arquivo);
        if ($temPdf) {
            $zip->addFromString('cnis.pdf', (string) Storage::disk((string) config('juridico.disco'))->get((string) $leitura->arquivo));
        }
        $zip->addFromString('LEIA-ME.txt', $this->leiaMe((string) $destinos[$destino], $temPdf));
        $zip->close();

        return $caminho;
    }

    /** @param  list<array<string, mixed>>  $vinculos */
    public function csv(array $vinculos): string
    {
        $linhas = [implode(';', self::CABECALHO)];
        foreach ($vinculos as $v) {
            $linhas[] = implode(';', array_map(fn ($c) => $this->celula($c), [
                $v['seq'] ?? '', $v['nit'] ?? '', $v['codigo_emp'] ?? '', $v['origem'] ?? '', $v['tipo'] ?? '',
                $v['inicio'] ?? '', $v['fim'] ?? '', $v['ultima_remuneracao'] ?? '', implode(' ', (array) ($v['indicadores'] ?? [])),
                ! empty($v['pendente']) ? 'sim' : 'nao', ! empty($v['beneficio']) ? 'sim' : 'nao', $v['dias'] ?? '',
            ]));
        }

        return "\u{FEFF}".implode("\r\n", $linhas)."\r\n";
    }

    /** @return array<string, mixed> */
    private function resumo(Caso $caso, Cnis $leitura, string $destino): array
    {
        return [
            'destino' => $destino,
            'caso' => ['id' => $caso->id, 'tipo' => (string) config("juridico.tipos_caso.{$caso->tipo}", $caso->tipo)],
            'cnis' => ['lido_em' => $leitura->created_at?->toDateString(), 'texto_sha256' => $leitura->texto_hash],
            'tempo' => array_intersect_key((array) $leitura->resumo, array_flip(['referencia', 'dias', 'anos', 'meses', 'dias_resto', 'concomitancia_dias', 'periodos'])),
            'pendencias' => (int) (($leitura->resumo['pendencias'] ?? 0)),
            'sem_data_fim' => (int) (($leitura->resumo['sem_data_fim'] ?? 0)),
            'observacao' => 'Tempo aproximado (365/30), sem benefícios e sem concomitância. Valor de benefício não é calculado no oimpresso.',
        ];
    }

    private function leiaMe(string $destino, bool $temPdf): string
    {
        $passo = $temPdf
            ? "1. No {$destino}, importe o arquivo cnis.pdf pela função de importação do CNIS."
            : "1. Este pacote não tem o PDF do CNIS (não foi anexado). Peça o extrato ao associado e importe-o no {$destino}.";

        return implode("\r\n", [
            "Pacote do caso para o {$destino}",
            '',
            $passo,
            '2. Confira os períodos que a ferramenta ler com o arquivo vinculos.csv (lido no oimpresso).',
            '3. Vínculos marcados como pendente=sim têm indicador de pendência no CNIS e podem precisar de acerto.',
            '4. O resumo.json traz o tempo aproximado, sem concomitância. Nenhum valor de benefício foi calculado aqui.',
            '',
            (string) config('juridico.aviso_oab'),
        ])."\r\n";
    }

    private function celula(mixed $valor): string
    {
        $s = str_replace(["\r", "\n", ';'], [' ', ' ', ','], (string) $valor);

        return str_contains($s, '"') ? '"'.str_replace('"', '""', $s).'"' : $s;
    }
}
