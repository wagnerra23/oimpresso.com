<?php

declare(strict_types=1);

namespace Modules\KB\Services;

use App\Contracts\Artigos\ArtigosDaBase;
use App\User;
use Illuminate\Support\Str;
use Modules\KB\Entities\KbNode;
use Modules\KB\Entities\KbNodeVersion;

/** {@see ArtigosDaBase}. Fora da sessão (robô, página pública) o escopo não filtra: a empresa vai no `where`. */
final class ArtigosParaOAtendimento implements ArtigosDaBase
{
    /** Palavra que aparece em toda conversa e não diz o assunto. */
    private const VAZIAS = ['para', 'como', 'esta', 'está', 'isso', 'esse', 'essa', 'aqui', 'você', 'voce', 'quando', 'fazer', 'onde', 'tenho', 'preciso', 'favor', 'bom', 'boa', 'dia', 'tarde', 'noite', 'obrigado', 'obrigada', 'mais', 'pode', 'consigo'];

    public function procurar(int $businessId, string $texto, ?User $para = null, int $limite = 5, bool $soPublicos = false): array
    {
        return $this->achar($businessId, $texto, $para, $limite, $soPublicos, exigirAssunto: ! $soPublicos);
    }

    public function paraOCliente(int $businessId, string $texto, int $limite = 3): array
    {
        return $this->achar($businessId, $texto, null, $limite, soPublicos: true, exigirAssunto: true);
    }

    public function paraRever(int $businessId, int $meses, int $limite = 100): array
    {
        // SUPERADMIN: contrato com empresa explícita; pode rodar na agenda, sem sessão.
        return KbNode::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('business_id', $businessId)->where('type', 'article')->where('status', 'ok')->whereNull('source_doc_id')->acessivelPara(null)
            ->whereRaw('COALESCE(last_verified_at, created_at) < ?', [now()->subMonths($meses)])->orderByRaw('COALESCE(last_verified_at, created_at)')->limit($limite)->get()
            ->map(fn (KbNode $n) => ['id' => (int) $n->id, 'titulo' => (string) $n->title, 'desde' => (string) ($n->last_verified_at ?? $n->created_at), 'autor_id' => $n->author_user_id !== null ? (int) $n->author_user_id : null])->values()->all();
    }

    /** @return list<array{id: int, titulo: string, resumo: string, texto: string, revisado_em: ?string}> */
    private function achar(int $businessId, string $texto, ?User $para, int $limite, bool $soPublicos, bool $exigirAssunto): array
    {
        $palavras = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($texto)) ?: [])
            ->filter(fn (string $p) => mb_strlen($p) >= 4 && ! in_array($p, self::VAZIAS, true))->unique()->take(12)->values();
        if ($palavras->isEmpty() && $exigirAssunto) {
            return [];
        }
        // SUPERADMIN: contrato com empresa explícita; pode rodar sem sessão.
        $q = KbNode::query()->withoutGlobalScopes()->whereNull('kb_nodes.deleted_at')->where('kb_nodes.business_id', $businessId)->where('kb_nodes.type', 'article')->where('kb_nodes.status', 'ok');
        if ($para !== null) {
            $q->acessivelPara($para);
        } else {
            $q->whereNull('source_doc_id')->acessivelPara(null); // sem pessoa, só o que a própria empresa escreveu para a equipe
        }
        if ($soPublicos) {
            $q->whereJsonContains('tags', self::PUBLICO);
        }
        if ($palavras->isNotEmpty()) {
            $q->where(function ($w) use ($palavras): void {
                foreach ($palavras as $p) {
                    $w->orWhere('title', 'like', "%{$p}%")->orWhere('excerpt', 'like', "%{$p}%")->orWhere('body_blocks', 'like', '%'.trim((string) json_encode($p), '"').'%')->orWhere('body_blocks', 'like', "%{$p}%");
                }
            });
        }

        return $q->limit(100)->get()->map(fn (KbNode $n) => $this->ver($n))
            ->map(fn (array $a) => $a + ['peso' => $palavras->sum(fn (string $p) => (str_contains(mb_strtolower($a['titulo']), $p) ? 3 : 0) + (str_contains(mb_strtolower($a['resumo'].' '.$a['texto']), $p) ? 1 : 0))])
            ->filter(fn (array $a) => ! $exigirAssunto || $a['peso'] >= 2)
            ->sortByDesc('peso')->take($limite)->map(fn (array $a) => array_diff_key($a, ['peso' => 1]))->values()->all();
    }

    public function conferir(int $businessId, int $id): bool
    {
        // SUPERADMIN: contrato com empresa explícita.
        return KbNode::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('business_id', $businessId)->where('id', $id)->where('type', 'article')->acessivelPara(null)->update(['last_verified_at' => now()]) > 0;
    }

    public function publico(int $businessId, int $id): ?array
    {
        // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
        $n = KbNode::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('business_id', $businessId)->where('id', $id)
            ->where('type', 'article')->where('status', 'ok')->whereNull('source_doc_id')->whereJsonContains('tags', self::PUBLICO)->acessivelPara(null)->first();

        return $n === null ? null : $this->ver($n);
    }

    public function rascunhar(int $businessId, string $titulo, string $texto, int $autorId): int
    {
        $base = Str::slug($titulo) ?: 'artigo';
        $n = new KbNode;
        $n->forceFill([
            'business_id' => $businessId, 'type' => 'article', 'slug' => mb_substr($base, 0, 150).'-'.Str::lower(Str::random(6)), 'title' => mb_substr($titulo, 0, 255),
            'excerpt' => mb_substr(trim(preg_replace('/\s+/', ' ', $texto) ?? ''), 0, 300), 'is_editable' => true, 'status' => 'draft', 'author_user_id' => $autorId, 'tags' => ['atendimento'],
            'body_blocks' => collect(preg_split('/\R{2,}/', trim($texto)) ?: [])->map(fn (string $p) => ['kind' => 'para', 'text' => trim($p)])->values()->all(),
        ])->save();
        KbNodeVersion::create(['business_id' => $businessId, 'node_id' => $n->id, 'version_at' => now(), 'author_user_id' => $autorId, 'change_reason' => 'Rascunho a partir de um atendimento',
            'snapshot' => ['title' => $n->title, 'excerpt' => $n->excerpt, 'body_blocks' => $n->body_blocks, 'tags' => $n->tags, 'status' => $n->status]]);

        return (int) $n->id;
    }

    /** @return array{id: int, titulo: string, resumo: string, texto: string, revisado_em: ?string} */
    private function ver(KbNode $n): array
    {
        $texto = collect((array) $n->body_blocks)->filter(fn ($b) => is_array($b))
            ->map(fn (array $b) => ($b['kind'] ?? '') === 'list' ? implode("\n", array_map(fn ($i) => '- '.(is_string($i) ? $i : ''), (array) ($b['items'] ?? []))) : (string) ($b['t'] ?? $b['text'] ?? ''))
            ->filter()->implode("\n\n");

        return ['id' => (int) $n->id, 'titulo' => (string) $n->title, 'resumo' => (string) $n->excerpt, 'texto' => $texto, 'revisado_em' => $n->last_verified_at !== null ? (string) $n->last_verified_at : null];
    }
}
