<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Ia;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Media;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Transcription;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Services\CampanhaEmRede;
use Modules\ComunicacaoVisual\Services\EquipeDeRua;
use Modules\ComunicacaoVisual\Services\FotosDeCampo;
use Modules\ComunicacaoVisual\Services\PlanilhaDaRede;
use Modules\ComunicacaoVisual\Services\Portfolio;
use Modules\Jana\Ai\Agents\LeitorDaRuaAgent;

/**
 * As leituras com IA da comunicação visual (US-COMVIS-078), com a função "ia_da_rua" ligada. Toda chamada passa pelo limite
 * único da empresa ({@see LimiteDeIa}); o uso fica no nome da pessoa e, quando há, da campanha. A IA só lê: nada vira
 * medida, orçamento, ponto ou relatório sem a pessoa conferir. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class IaDaRua
{
    public const PREFIXO = 'comvis.';

    public function __construct(private readonly LimiteDeIa $limite) {}

    /** Largura e altura estimadas de uma área da foto. @return array{largura_m: float, altura_m: float, area_m2: float, confianca: string, como: string} */
    public function medida(int $businessId, UploadedFile $foto, string $area, string $referencia, float $tamanho, ?int $userId): array
    {
        $r = $this->ler($businessId, 'medida', "Área a medir: {$area}\nRégua: {$referencia}, com {$tamanho} m.", [$this->imagem($foto)], $userId);
        [$l, $a] = [self::metros($r['largura_m'] ?? null), self::metros($r['altura_m'] ?? null)];
        if ($l === null || $a === null) {
            throw new \DomainException('Não deu para estimar por esta foto. Tire outra de frente, com a área inteira e o objeto de tamanho conhecido aparecendo.');
        }

        return ['largura_m' => $l, 'altura_m' => $a, 'area_m2' => round($l * $a, 3), 'confianca' => in_array($r['confianca'] ?? '', ['alta', 'media', 'baixa'], true) ? $r['confianca'] : 'baixa', 'como' => mb_substr((string) ($r['como'] ?? ''), 0, 300)];
    }

    /** Textos da arte comparados com o cadastro do cliente da OS. @return array{textos: list<string>, certos: list<string>, avisos: list<string>} */
    public function arte(int $businessId, int $osId, ?UploadedFile $arte, ?int $userId): array
    {
        $c = DB::table('comvis_os as o')->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('o.business_id', $businessId)->where('o.id', $osId)->whereNull('o.deleted_at')->first(['c.name', 'c.supplier_business_name', 'c.mobile', 'c.landline', 'c.alternate_number', 'c.address_line_1', 'c.address_line_2', 'c.city']) ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        $r = $this->ler($businessId, 'arte', 'Copie os textos desta arte.', [$arte !== null ? $this->imagem($arte) : $this->arteDaOs($businessId, $osId)], $userId);
        $textos = self::textos($r['textos'] ?? [], 60);

        return ['textos' => $textos] + ConferenciaDaArte::comparar($textos, ['nome' => $c->supplier_business_name ?: $c->name, 'telefones' => array_values(array_filter([$c->mobile, $c->landline, $c->alternate_number])),
            'endereco' => implode(', ', array_filter([$c->address_line_1, $c->address_line_2, $c->city])) ?: null]);
    }

    /** O que o técnico falou ou escreveu, organizado para ele conferir. @return array{transcricao: ?string, resumo: string, medidas: list<array<string, mixed>>, pendencias: list<string>} */
    public function relatorio(int $businessId, ?string $texto, ?UploadedFile $audio, ?int $userId): array
    {
        $transcricao = null;
        if ($audio !== null) {
            $transcricao = $this->ouvir($businessId, $audio, $userId);
            $texto = trim($transcricao."\n".$texto);
        }
        if (trim((string) $texto) === '') {
            throw new \DomainException('Não ouvi fala no áudio. Grave de novo ou escreva.');
        }
        $r = $this->ler($businessId, 'relatorio', "O que o técnico disse:\n".mb_substr((string) $texto, 0, 8000), [], $userId);
        $medidas = array_values(array_filter(array_map(fn ($m) => is_array($m) && ($l = self::metros($m['largura_m'] ?? null)) !== null && ($a = self::metros($m['altura_m'] ?? null)) !== null && trim((string) ($m['descricao'] ?? '')) !== ''
            ? ['descricao' => mb_substr(trim((string) $m['descricao']), 0, 255), 'largura_m' => $l, 'altura_m' => $a, 'quantidade' => max(1, min(999, (int) ($m['quantidade'] ?? 1)))] : null, array_slice((array) ($r['medidas'] ?? []), 0, 50))));

        return ['transcricao' => $transcricao, 'resumo' => mb_substr(trim((string) ($r['resumo'] ?? '')), 0, 3000), 'medidas' => $medidas, 'pendencias' => self::textos($r['pendencias'] ?? [], 20)];
    }

    /** O áudio em texto, para a pessoa conferir antes de usar (orçamento falado, UC-CVIA-11). */
    public function ouvir(int $businessId, UploadedFile $audio, ?int $userId): string
    {
        return trim((string) $this->chamar($businessId, 'audio', fn () => Transcription::fromUpload($audio)->language('pt')->generate(), $userId)->text);
    }

    /** A foto depois da instalação contra a arte da OS. @return array{resultado: string, diferencas: list<string>} */
    public function instalacao(int $businessId, int $instalacaoId, ?UploadedFile $arte, ?int $userId): array
    {
        $i = app(EquipeDeRua::class)->achar($businessId, $instalacaoId);
        $foto = DB::table('cv_instalacao_comprovantes')->where('business_id', $businessId)->where('instalacao_id', $i->id)->where('tipo', 'foto_depois')->max('id') ?? throw new \DomainException('Falta a foto depois da instalação.');
        $c = app(Portfolio::class)->conteudo($businessId, (int) $foto) ?? throw new \DomainException('A foto não está mais guardada.');

        return $this->comparar($businessId, 'foto', $arte !== null ? $this->imagem($arte) : $this->arteDaOs($businessId, (int) $i->os_id), Image::fromBase64(base64_encode($c['corpo']), $c['tipo']), $userId);
    }

    /** A foto da loja contra a foto padrão da campanha; o parecer fica na loja para a pessoa conferir. @return array{resultado: string, diferencas: list<string>} */
    public function loja(int $businessId, int $lojaId, ?int $userId): array
    {
        $loja = app(CampanhaEmRede::class)->loja($businessId, $lojaId);
        $fotos = app(FotosDeCampo::class);
        $abrir = function (string $dono, int $id, string $falta) use ($businessId, $fotos): Image {
            $lista = $fotos->listar($businessId, $dono, [$id]);
            $c = $lista === [] ? null : $fotos->conteudo($businessId, (int) max(array_column($lista, 'id')));

            return $c === null ? throw new \DomainException($falta) : Image::fromBase64(base64_encode($c['corpo']), $c['tipo']);
        };
        $r = $this->comparar($businessId, "foto:c{$loja->campanha_id}", $abrir('campanha', (int) $loja->campanha_id, 'Ponha antes a foto padrão da campanha.'), $abrir('loja', (int) $loja->id, 'A loja ainda não tem foto.'), $userId);
        $loja->forceFill(['ia_parecer' => mb_substr(['igual' => 'Parece igual ao padrão.', 'diferente' => 'Parece diferente: '.implode('; ', $r['diferencas']).'.', 'nao_sei' => 'Não deu para comparar por esta foto.'][$r['resultado']], 0, 500)])->save();

        return $r;
    }

    /** Qual coluna é qual. Só devolve campo e coluna que existem. @param list<string> $titulos @param list<list<string>> $amostra @return array<string, int> */
    public function colunas(int $businessId, array $titulos, array $amostra, ?int $campanhaId, ?int $userId): array
    {
        $campos = implode('; ', array_map(fn ($k, $v) => "{$k} = {$v[0]}", array_keys(PlanilhaDaRede::CAMPOS), PlanilhaDaRede::CAMPOS));
        $r = $this->ler($businessId, 'colunas', "Campos: {$campos}\nTítulos (coluna: título): ".json_encode((object) $titulos, JSON_UNESCAPED_UNICODE)."\nLinhas de exemplo: ".json_encode(array_slice($amostra, 0, 5), JSON_UNESCAPED_UNICODE), [], $userId, $campanhaId);
        $mapa = [];
        foreach ((array) ($r['colunas'] ?? []) as $c) {
            $campo = (string) ($c['campo'] ?? '');
            $coluna = $c['coluna'] ?? null;
            if (isset(PlanilhaDaRede::CAMPOS[$campo]) && is_int($coluna) && array_key_exists($coluna, $titulos) && ! isset($mapa[$campo]) && ! in_array($coluna, $mapa, true)) {
                $mapa[$campo] = $coluna;
            }
        }

        return $mapa === [] ? throw new \DomainException('A IA não reconheceu as colunas. Escolha uma por uma.') : $mapa;
    }

    /** As placas de um edital ou memorial, para a pessoa conferir. @return list<array<string, mixed>> */
    public function edital(int $businessId, ?UploadedFile $arquivo, ?string $texto, ?int $userId): array
    {
        if ($arquivo === null && trim((string) $texto) === '') {
            throw new \DomainException('Mande o PDF ou cole o texto do edital.');
        }
        $anexos = $arquivo === null ? [] : [$arquivo->getMimeType() === 'application/pdf' ? Document::fromString((string) $arquivo->get(), 'application/pdf') : $this->imagem($arquivo)];
        $r = $this->ler($businessId, 'edital', $anexos === [] ? "Documento:\n".mb_substr((string) $texto, 0, 60000) : 'Tire a relação de placas do documento anexo.', $anexos, $userId);
        $t = fn ($v, int $n) => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $n) : null;
        $placas = array_values(array_filter(array_map(fn ($p) => is_array($p) && $t($p['descricao'] ?? null, 255) !== null ? ['codigo' => $t($p['codigo'] ?? null, 40), 'descricao' => $t($p['descricao'], 255), 'texto' => $t($p['texto'] ?? null, 500),
            'largura_m' => self::metros($p['largura_m'] ?? null), 'altura_m' => self::metros($p['altura_m'] ?? null), 'quantidade' => max(1, min(9999, (int) ($p['quantidade'] ?? 1))), 'material' => $t($p['material'] ?? null, 120), 'onde' => $t($p['onde'] ?? null, 80)] : null, array_slice((array) ($r['placas'] ?? []), 0, 500))));

        return $placas === [] ? throw new \DomainException('Não achei placas neste documento.') : $placas;
    }

    /** Usos do mês por pessoa e por campanha, da mesma conta do limite. @return array{pessoas: list<array{nome: string, usos: int}>, campanhas: list<array{id: int, nome: string, usos: int}>, total: int} */
    public function gastos(int $businessId): array
    {
        $usos = DB::table('ai_usage_log')->where('business_id', $businessId)->where('operation', 'uso')->where('status', 'ok')->where('feature', 'like', self::PREFIXO.'%')->where('created_at', '>=', now()->startOfMonth())->get(['feature', 'user_id']);
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $usos->pluck('user_id')->filter()->unique()->all())->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $porCampanha = $usos->map(fn ($u) => preg_match('/:c(\d+)$/', (string) $u->feature, $m) === 1 ? (int) $m[1] : null)->filter()->countBy();
        $campanhas = DB::table('comvis_campanhas')->where('business_id', $businessId)->whereIn('id', $porCampanha->keys()->all())->pluck('nome', 'id');

        return ['total' => $usos->count(), 'pessoas' => $usos->countBy(fn ($u) => $nomes[(int) $u->user_id] ?? 'Sem pessoa')->sortDesc()->map(fn ($n, $nome) => ['nome' => (string) $nome, 'usos' => $n])->values()->all(),
            'campanhas' => $porCampanha->sortDesc()->map(fn ($n, $id) => ['id' => (int) $id, 'nome' => (string) ($campanhas[$id] ?? "Campanha {$id}"), 'usos' => $n])->values()->all()];
    }

    /** @return array{resultado: string, diferencas: list<string>} */
    private function comparar(int $businessId, string $funcao, Image $padrao, Image $foto, ?int $userId): array
    {
        $r = $this->chamar($businessId, $funcao, fn () => (new LeitorDaRuaAgent('foto'))->prompt('A primeira imagem é o padrão; a segunda é a foto da instalação.', [$padrao, $foto]), $userId);
        $resultado = in_array($r['resultado'] ?? '', ['igual', 'diferente', 'nao_sei'], true) ? $r['resultado'] : 'nao_sei';
        $diferencas = $resultado === 'diferente' ? self::textos($r['diferencas'] ?? [], 10) : [];

        return ['resultado' => $resultado === 'diferente' && $diferencas === [] ? 'nao_sei' : $resultado, 'diferencas' => $diferencas];
    }

    /** @param list<Image|Document> $anexos */
    private function ler(int $businessId, string $modo, string $pedido, array $anexos, ?int $userId, ?int $campanhaId = null): mixed
    {
        return $this->chamar($businessId, $modo.($campanhaId === null ? '' : ":c{$campanhaId}"), fn () => (new LeitorDaRuaAgent($modo))->prompt($pedido, $anexos), $userId);
    }

    /**
     * No limite a IA nem é chamada; se ela falhar, nada muda e o uso não conta.
     *
     * @throws LimiteDeIaAtingido
     */
    private function chamar(int $businessId, string $funcao, \Closure $chamada, ?int $userId): mixed
    {
        try {
            return $this->limite->usar($businessId, self::PREFIXO.$funcao, $chamada, $userId);
        } catch (LimiteDeIaAtingido $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw new \DomainException('A IA não respondeu agora. Nada foi mudado; tente de novo daqui a pouco.');
        }
    }

    private function imagem(UploadedFile $f): Image
    {
        return Image::fromBase64(base64_encode((string) $f->get()), (string) $f->getMimeType());
    }

    /** A imagem mais nova anexada à OS. */
    private function arteDaOs(int $businessId, int $osId): Image
    {
        $m = Media::query()->where('business_id', $businessId)->where('model_type', Os::class)->where('model_id', $osId)->orderByDesc('id')->get()->first(fn (Media $m) => preg_match('/\.(png|jpe?g|webp)$/i', (string) $m->file_name) === 1 && is_file((string) $m->display_path));
        if ($m === null) {
            throw new \DomainException('A OS não tem a arte em imagem. Mande a imagem da arte (PNG ou JPG).');
        }

        return Image::fromPath((string) $m->display_path);
    }

    private static function metros(mixed $v): ?float
    {
        return is_numeric($v) && (float) $v > 0 && (float) $v < 1000 ? round((float) $v, 3) : null;
    }

    /** @return list<string> */
    private static function textos(mixed $v, int $limite): array
    {
        return array_slice(array_values(array_filter(array_map(fn ($t) => is_string($t) ? mb_substr(trim($t), 0, 200) : '', (array) $v), fn ($t) => $t !== '')), 0, $limite);
    }
}
