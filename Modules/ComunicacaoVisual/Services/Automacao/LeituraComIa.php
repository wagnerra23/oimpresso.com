<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Automacao;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\File;
use Laravel\Ai\Files\Image;
use Modules\ComunicacaoVisual\Ai\LeitorDePedidoAgent;
use Modules\ComunicacaoVisual\Ai\RevisorDeArteAgent;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * As duas funções com IA paga da gráfica (US-COMVIS-060 e 061). Toda chamada passa por `LimiteDeIa::usar()`: sem limite
 * definido, ou no limite do mês, a IA não é chamada e a mensagem diz isso. Custo estimado: menos de R$ 0,05 por leitura
 * (até 30 mil tokens de imagem no modelo padrão, `copiloto.ai.pricing`).
 *
 *  revisarArte  aponta erro de texto num arquivo da OS; guarda o resultado e não paga de novo pelo mesmo arquivo
 *  lerPedido    devolve as peças do pedido colado, da foto ou do PDF para a pessoa conferir; não grava nada
 *
 * A IA nunca muda arquivo, preço ou etapa, nem fala com o cliente. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class LeituraComIa
{
    public const MAIOR_ARQUIVO = 10 * 1024 * 1024;

    private const TIPOS = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];

    public function __construct(private readonly LimiteDeIa $limite) {}

    /** @return array{legivel: bool, erros: list<array{trecho: string, sugestao: string, motivo: string}>} */
    public function revisarArte(int $businessId, int $osId, int $mediaId, ?int $userId): array
    {
        $media = DB::table('media')->where('business_id', $businessId)->where('model_type', Os::class)->where('model_id', $osId)->where('id', $mediaId)->first(['id', 'file_name'])
            ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        $ja = DB::table('comvis_leituras_ia')->where('business_id', $businessId)->where('media_id', $mediaId)->value('resultado_json');
        if ($ja !== null) {
            return json_decode((string) $ja, true);
        }
        $caminho = Storage::path('media/'.basename((string) $media->file_name));
        $anexo = is_file($caminho) ? self::anexo((string) file_get_contents($caminho), strtolower(pathinfo($caminho, PATHINFO_EXTENSION))) : throw new \DomainException('Não achei o arquivo desta arte.');
        $r = $this->perguntar($businessId, 'grafica.revisar_arte', fn () => (new RevisorDeArteAgent)->prompt('Revise o texto da arte anexa.', [$anexo]), $userId);

        $texto = fn (mixed $v): string => mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, 200);
        $limpo = ['legivel' => (bool) ($r['legivel'] ?? false), 'erros' => array_values(array_filter(array_map(
            fn ($e) => ['trecho' => $texto($e['trecho'] ?? ''), 'sugestao' => $texto($e['sugestao'] ?? ''), 'motivo' => $texto($e['motivo'] ?? '')],
            array_slice(array_filter((array) ($r['erros'] ?? []), 'is_array'), 0, 30)), fn (array $e) => $e['trecho'] !== '' && $e['trecho'] !== $e['sugestao']))];
        DB::table('comvis_leituras_ia')->upsert([['business_id' => $businessId, 'media_id' => $mediaId, 'resultado_json' => json_encode($limpo, JSON_UNESCAPED_UNICODE), 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'media_id'], ['resultado_json', 'user_id', 'updated_at']);

        return $limpo;
    }

    /** O que já foi lido dos arquivos da OS, por id do arquivo. @return array<int, array<string, mixed>> */
    public function doArquivos(int $businessId, int $osId): array
    {
        return DB::table('comvis_leituras_ia as l')->join('media as m', fn ($j) => $j->on('m.id', '=', 'l.media_id')->on('m.business_id', '=', 'l.business_id'))
            ->where('l.business_id', $businessId)->where('m.model_type', Os::class)->where('m.model_id', $osId)->pluck('l.resultado_json', 'l.media_id')->map(fn ($j) => json_decode((string) $j, true))->all();
    }

    /** @return array{pecas: list<array{descricao: string, largura_m: float|null, altura_m: float|null, quantidade: int, material_id: int|null}>, prazo: string|null} */
    public function lerPedido(int $businessId, ?string $texto, ?UploadedFile $arquivo, ?int $userId): array
    {
        $materiais = DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->where('ativo', true)->orderBy('nome')->limit(200)->pluck('nome', 'id')->all();
        $anexos = $arquivo === null ? [] : [self::anexo((string) $arquivo->get(), strtolower($arquivo->getClientOriginalExtension()))];
        $r = $this->perguntar($businessId, 'grafica.ler_pedido', fn () => (new LeitorDePedidoAgent($materiais))->prompt("Pedido do cliente:\n<pedido>\n".trim((string) $texto)."\n</pedido>", $anexos), $userId);

        // Medida fora do possível volta vazia para a pessoa escrever; material só vale se é desta empresa.
        $medida = fn (mixed $v): ?float => is_numeric($v) && (float) $v > 0 && (float) $v <= 100 ? round((float) $v, 3) : null;
        $pecas = array_map(fn (array $p) => ['descricao' => mb_substr(trim((string) ($p['descricao'] ?? '')), 0, 200), 'largura_m' => $medida($p['largura_m'] ?? null), 'altura_m' => $medida($p['altura_m'] ?? null),
            'quantidade' => max(1, min(100000, (int) ($p['quantidade'] ?? 1))), 'material_id' => isset($p['material_id'], $materiais[(int) $p['material_id']]) ? (int) $p['material_id'] : null],
            array_slice(array_values(array_filter((array) ($r['pecas'] ?? []), 'is_array')), 0, 20));
        $prazo = is_string($r['prazo'] ?? null) && preg_match('/^\d{4}-(\d{2})-(\d{2})$/', $r['prazo'], $m) && checkdate((int) $m[1], (int) $m[2], (int) substr($r['prazo'], 0, 4)) && $r['prazo'] >= now()->toDateString() ? $r['prazo'] : null;
        if ($pecas === []) {
            throw new \DomainException('Não achei nenhuma peça neste pedido. Escreva as peças na calculadora.');
        }

        return ['pecas' => $pecas, 'prazo' => $prazo];
    }

    /** Limite atingido é regra de negócio (422 com a mensagem); IA fora do ar também, sem derrubar a tela. */
    private function perguntar(int $businessId, string $funcao, \Closure $chamada, ?int $userId): mixed
    {
        try {
            return $this->limite->usar($businessId, $funcao, $chamada, $userId);
        } catch (LimiteDeIaAtingido $e) {
            throw new \DomainException($e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            report($e);
            throw new \DomainException('A IA não respondeu agora. Tente de novo daqui a pouco.', 0, $e);
        }
    }

    private static function anexo(string $conteudo, string $extensao): File
    {
        $mime = self::TIPOS[$extensao] ?? throw new \DomainException('A IA lê imagem (jpg, png ou webp) e PDF. Exporte a arte num desses.');
        if (strlen($conteudo) > self::MAIOR_ARQUIVO) {
            throw new \DomainException('O arquivo tem mais de 10 MB. Exporte uma versão menor só para conferir o texto.');
        }

        return $mime === 'application/pdf' ? Document::fromString($conteudo, $mime) : Image::fromBase64(base64_encode($conteudo), $mime);
    }
}
