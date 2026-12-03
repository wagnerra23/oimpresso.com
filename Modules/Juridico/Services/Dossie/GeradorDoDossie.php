<?php

namespace Modules\Juridico\Services\Dossie;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Dossie;
use Modules\Juridico\Services\RegistroDeAcesso;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use setasign\Fpdi\PdfParser\StreamReader;
use Throwable;

/**
 * Gera o PDF do dossiê da perícia (US-JURIDICO-019 · ADR 0468).
 *
 *  - conteúdo: o MESMO do {@see MontadorDoDossie} que a prévia mostra — sumário, resumo, matriz, linha do tempo,
 *    índice de provas com sha256 e os anexos na ordem do índice. Só prova aceita pelo advogado;
 *  - motor: mPDF (já no composer, usado no núcleo). O DomPDF do impresso do Fisio (US-NP-010) não junta PDF dentro
 *    de PDF, e o anexo do dossiê é o próprio laudo do cliente. A numeração "Página X de Y" vale para o documento
 *    inteiro, anexos incluídos;
 *  - versão: cada geração é uma linha nova em jr_dossies (só inclusão) com o hash do PDF; gerar de novo cria a versão
 *    seguinte. O arquivo fica no disco privado, pasta por empresa e caso;
 *  - registro: a geração grava `exportado` em jr_acessos, só com ids, versão, páginas e hash — nunca conteúdo.
 */
class GeradorDoDossie
{
    /** Pasta do PDF no disco privado do Juridico (config `juridico.disco`). */
    public const PASTA = 'juridico/dossies';

    public function __construct(
        private readonly MontadorDoDossie $montador,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public static function caminho(Caso $caso, int $versao): string
    {
        return self::PASTA.'/'.$caso->business_id.'/'.$caso->id.'/dossie-v'.$versao.'.pdf';
    }

    public function gerar(Caso $caso, ?Authenticatable $user): Dossie
    {
        $dados = $this->montador->montar($caso);
        $disco = Storage::disk((string) config('juridico.disco'));

        return DB::transaction(function () use ($caso, $user, $dados, $disco) {
            $versao = (int) Dossie::query()->where('caso_id', $caso->id)->lockForUpdate()->max('versao') + 1;
            [$pdf, $paginas] = $this->pdf($dados, $versao);
            $hash = hash('sha256', $pdf);
            $caminho = self::caminho($caso, $versao);
            $disco->put($caminho, $pdf);

            try {
                $dossie = Dossie::query()->create([
                    'business_id' => $caso->business_id,
                    'caso_id' => $caso->id,
                    'versao' => $versao,
                    'paginas' => $paginas,
                    'hash' => $hash,
                    'gerado_por' => $user !== null ? (int) $user->getAuthIdentifier() : 0,
                ]);
                $this->registro->doCaso($caso, $user, 'exportado', [
                    'formato' => 'dossie_pdf', 'dossie_id' => (int) $dossie->id, 'versao' => $versao,
                    'paginas' => $paginas, 'hash' => $hash, 'provas' => count($dados['provas']),
                ]);
            } catch (Throwable $e) {
                $disco->delete($caminho);

                throw $e;
            }

            return $dossie;
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{0: string, 1: int} bytes do PDF e número de páginas
     */
    private function pdf(array $dados, int $versao): array
    {
        $tmp = sys_get_temp_dir().'/juridico-dossie';
        if (! is_dir($tmp)) {
            @mkdir($tmp, 0700, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $tmp, 'default_font' => 'dejavusans',
            'margin_left' => 16, 'margin_right' => 16, 'margin_top' => 16, 'margin_bottom' => 18, 'margin_footer' => 8,
        ]);
        $mpdf->SetTitle('Dossiê da perícia · versão '.$versao);
        $mpdf->SetCreator('AdvPerícia');
        $mpdf->SetHTMLFooter('<div style="font-family: dejavusans; font-size: 7pt; color: #6B6880; border-top: 1px solid #EEEDF3; padding-top: 3px;">'
            .'Dossiê da perícia · versão '.$versao.' · documento elaborado pelo escritório; análise e conclusões são do advogado responsável'
            .'<span style="float: right">Página {PAGENO} de {nbpg}</span></div>');

        $html = View::file(dirname(__DIR__, 2).'/Resources/views/pdf/dossie.blade.php', [
            'd' => $dados,
            'versao' => $versao,
            'emitido' => now()->format('d/m/Y H:i'),
            'aviso' => (string) config('juridico.aviso_oab'),
        ])->render();
        $mpdf->WriteHTML($html);

        foreach ($dados['provas'] as $prova) {
            if ($prova['arquivo'] !== null) {
                $this->anexar($mpdf, $prova);
            }
        }

        $bytes = (string) $mpdf->Output('', Destination::STRING_RETURN);

        return [$bytes, (int) $mpdf->page];
    }

    /**
     * Anexo na ordem do índice: PDF entra página a página; imagem entra numa página. Arquivo que não abre não
     * derruba o dossiê: a página do anexo diz que o original deve ser juntado e o sha256 confere a cópia.
     *
     * @param  array<string, mixed>  $prova
     */
    private function anexar(Mpdf $mpdf, array $prova): void
    {
        $cabecalho = '<div style="font-family: dejavusans; font-size: 9pt; color: #17162A;"><b>Anexo '.$prova['numero'].' · '
            .e($prova['titulo']).'</b><br><span style="font-size: 7.5pt; color: #5E5B72;">'.e($prova['tipo'])
            .($prova['data'] ? ' · '.e(date('d/m/Y', strtotime((string) $prova['data']))) : '')
            .' · sha256 '.e((string) $prova['sha256']).'</span></div>';
        $falha = '<p style="font-family: dejavusans; font-size: 8.5pt; color: #A3221B;">Não foi possível incorporar este arquivo. '
            .'Junte o original; o sha256 acima confere a cópia.</p>';

        $mpdf->AddPage();
        $mpdf->WriteHTML($cabecalho, HTMLParserMode::HTML_BODY);

        try {
            $conteudo = Storage::disk((string) config('juridico.disco'))->get((string) $prova['arquivo']);
            if ($conteudo === null || $conteudo === '') {
                $mpdf->WriteHTML($falha, HTMLParserMode::HTML_BODY);

                return;
            }

            if ($prova['anexo'] === 'pdf') {
                $total = $mpdf->setSourceFile(StreamReader::createByString($conteudo));
                for ($i = 1; $i <= $total; $i++) {
                    $mpdf->AddPage();
                    $modelo = $mpdf->importPage($i);
                    $mpdf->useTemplate($modelo, 0, 0, 210);
                }

                return;
            }

            $chave = 'anexo'.$prova['numero'];
            $mpdf->imageVars[$chave] = $conteudo;
            $mpdf->WriteHTML('<div style="text-align: center; margin-top: 4mm;"><img src="var:'.$chave.'" style="max-width: 178mm; max-height: 235mm;" /></div>', HTMLParserMode::HTML_BODY);
        } catch (Throwable) {
            $mpdf->WriteHTML($falha, HTMLParserMode::HTML_BODY);
        }
    }
}
