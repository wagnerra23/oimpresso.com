<?php

declare(strict_types=1);

namespace Modules\KB\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\KB\Database\Seeders\KbCategoriesSeeder;
use Modules\KB\Database\Seeders\KbSubcategoriesSeeder;
use Modules\KB\Entities\KbNode;
use Modules\KB\Services\Manuais\HtmlParaBlocos;

/**
 * Organização da `/kb` em seis categorias e entrada dos manuais do Essenciais ([W] 2026-12-29).
 *
 * Nada é apagado: a categoria "Governança" antiga fica vazia (e some da lateral) e a tabela
 * `essentials_kb` só é lida. Rodar de novo não duplica nem sobrescreve.
 */
final class KbOrganizador
{
    /** Abaixo disso o item é capa de livro, seção sem conteúdo ou frase solta. */
    public const MINIMO_DE_LETRAS = 100;

    public function __construct(private readonly HtmlParaBlocos $conversor) {}

    /**
     * Documentos que ainda estão nas subcategorias antigas de "Governança", por categoria de destino.
     *
     * @return array<string, int>
     */
    public function documentosPorDestino(int $businessId): array
    {
        $totais = [];
        foreach ($this->subcategoriasAntigas($businessId) as $antiga) {
            $destino = KbSubcategoriesSeeder::DESTINO_POR_TIPO[$antiga->slug];
            $totais[$destino] = ($totais[$destino] ?? 0) + DB::table('kb_nodes')
                ->where('business_id', $businessId)->where('subcategory_id', $antiga->id)->whereNull('deleted_at')->count();
        }

        return $totais;
    }

    /**
     * Itens do Essenciais e o que acontece com cada um.
     *
     * @return list<array{id: int, titulo: string, livro: string, entra: bool, motivo: string, letras_origem: int, letras_destino: int, blocos: list<array<string, mixed>>, criado_em: ?string, alterado_em: ?string, autor_id: int}>
     */
    public function manuais(int $businessId): array
    {
        if (! Schema::hasTable('essentials_kb')) {
            return [];
        }

        $itens = DB::table('essentials_kb')->where('business_id', $businessId)->orderBy('id')->get()->keyBy('id');
        $ja = array_flip(DB::table('kb_nodes')->where('business_id', $businessId)
            ->where('slug', 'like', 'manual-essenciais-%')->pluck('slug')->all());

        $plano = [];
        foreach ($itens as $item) {
            $livro = $item;
            for ($nivel = 0; $nivel < 3 && $livro->parent_id !== null && $itens->has($livro->parent_id); $nivel++) {
                $livro = $itens->get($livro->parent_id);
            }

            $html = (string) $item->content;
            $origem = HtmlParaBlocos::letrasDoHtml($html);
            $blocos = $this->conversor->converter($html);
            $destino = HtmlParaBlocos::letrasDosBlocos($blocos);

            $motivo = match (true) {
                isset($ja[$this->slug((int) $item->id)]) => 'já está na /kb',
                // Quem abre a /kb vê a base inteira da empresa: livro restrito não pode virar aberto.
                $livro->share_with !== 'public' => 'livro com acesso restrito',
                preg_match('/<(form|input|select|button)\b/i', $html) === 1 => 'página de sistema colada, não é texto',
                mb_strlen($origem) < self::MINIMO_DE_LETRAS => 'vazio ou só uma frase',
                $origem !== $destino => 'a conversão mudaria o texto',
                default => '',
            };

            $plano[] = [
                'id' => (int) $item->id,
                'titulo' => trim((string) $item->title),
                'livro' => trim((string) $livro->title),
                'entra' => $motivo === '',
                'motivo' => $motivo,
                'letras_origem' => mb_strlen($origem),
                'letras_destino' => mb_strlen($destino),
                'blocos' => $blocos,
                'criado_em' => $item->created_at,
                'alterado_em' => $item->updated_at,
                'autor_id' => (int) $item->created_by,
            ];
        }

        return $plano;
    }

    /** @return array{movidos: int, manuais: int} */
    public function aplicar(int $businessId): array
    {
        return DB::transaction(function () use ($businessId): array {
            (new KbCategoriesSeeder)->run($businessId);
            (new KbSubcategoriesSeeder)->run($businessId);

            return ['movidos' => $this->mover($businessId), 'manuais' => $this->trazerManuais($businessId)];
        });
    }

    private function mover(int $businessId): int
    {
        $movidos = 0;
        foreach ($this->subcategoriasAntigas($businessId) as $antiga) {
            $nova = DB::table('kb_subcategories as s')->join('kb_categories as c', 'c.id', '=', 's.category_id')
                ->where('s.business_id', $businessId)->where('c.business_id', $businessId)
                ->where('c.slug', KbSubcategoriesSeeder::DESTINO_POR_TIPO[$antiga->slug])->where('s.slug', $antiga->slug)
                ->first(['s.id', 's.category_id']);
            if ($nova === null) {
                continue;
            }
            // Query builder de propósito: não mexe em `updated_at`, que é a ordem da lista.
            $movidos += DB::table('kb_nodes')->where('business_id', $businessId)->where('subcategory_id', $antiga->id)
                ->update(['category_id' => $nova->category_id, 'subcategory_id' => $nova->id]);
            // Sem a regra, a subcategoria antiga não volta a capturar documento novo.
            DB::table('kb_subcategories')->where('business_id', $businessId)->where('id', $antiga->id)->update(['auto_match' => null]);
        }

        return $movidos;
    }

    private function trazerManuais(int $businessId): int
    {
        $entram = array_filter($this->manuais($businessId), fn (array $m) => $m['entra']);
        if ($entram === []) {
            return 0;
        }

        $categoriaId = (int) DB::table('kb_categories')->where('business_id', $businessId)->where('slug', 'manuais')->value('id');
        foreach ($entram as $m) {
            $sub = Str::limit(Str::slug($m['livro']) ?: 'geral', 60, '');
            DB::table('kb_subcategories')->insertOrIgnore([
                'business_id' => $businessId, 'category_id' => $categoriaId, 'slug' => $sub,
                'label' => mb_substr($m['livro'], 0, 120), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $texto = $this->resumo($m['blocos']);

            $no = new KbNode;
            $no->timestamps = false; // a data é a do manual, não a da mudança: a /kb mostra o que está parado
            $no->forceFill([
                'business_id' => $businessId,
                'type' => 'article',
                'slug' => $this->slug($m['id']),
                'title' => $m['titulo'],
                'excerpt' => Str::limit($texto, 300),
                'body_blocks' => $m['blocos'],
                'is_editable' => true,
                'status' => 'ok',
                'category_id' => $categoriaId,
                'subcategory_id' => (int) DB::table('kb_subcategories')->where('business_id', $businessId)
                    ->where('category_id', $categoriaId)->where('slug', $sub)->value('id'),
                'tags' => ['manual'],
                'author_user_id' => DB::table('users')->where('id', $m['autor_id'])->exists() ? $m['autor_id'] : null,
                'read_time_min' => max(1, (int) ceil(count(preg_split('/\s+/u', $texto) ?: []) / 200)),
                'created_at' => $m['criado_em'] !== null ? Carbon::parse($m['criado_em']) : now(),
                'updated_at' => $m['alterado_em'] !== null ? Carbon::parse($m['alterado_em']) : now(),
            ])->save();
        }

        return count($entram);
    }

    /** @return \Illuminate\Support\Collection<int, \stdClass> */
    private function subcategoriasAntigas(int $businessId): \Illuminate\Support\Collection
    {
        return DB::table('kb_subcategories as s')->join('kb_categories as c', 'c.id', '=', 's.category_id')
            ->where('s.business_id', $businessId)->where('c.business_id', $businessId)->where('c.slug', 'governance')
            ->whereIn('s.slug', array_keys(KbSubcategoriesSeeder::DESTINO_POR_TIPO))
            ->get(['s.id', 's.slug']);
    }

    /** @param list<array<string, mixed>> $blocos */
    private function resumo(array $blocos): string
    {
        $partes = [];
        array_walk_recursive($blocos, function ($valor, $chave) use (&$partes): void {
            if (is_string($valor) && $valor !== '' && ! in_array($chave, ['kind', 'src', 'alt'], true)) {
                $partes[] = $valor;
            }
        });

        return trim((string) preg_replace('/\s+/u', ' ', implode(' ', $partes)));
    }

    private function slug(int $id): string
    {
        return "manual-essenciais-{$id}";
    }
}
