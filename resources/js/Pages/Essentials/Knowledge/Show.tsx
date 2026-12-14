// @docvault
//   tela: /essentials/knowledge-base/show
//   module: Essentials
//   status: implementada
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/KnowledgeShowTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import {
  ArrowLeft,
  BookOpen,
  ChevronLeft,
  ChevronRight,
  Edit,
  FileText,
  FolderOpen,
  ListTree,
  Plus,
  Users as UsersIcon,
} from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from '@/Components/ui/sheet';

interface Article { id: number; title: string; kb_type: string; }
interface Section { id: number; title: string; content: string | null; kb_type: string; children: Article[]; }

interface Book {
  id: number;
  title: string;
  content: string | null;
  kb_type: string;
  share_with: string | null;
  children: Section[];
}

interface Item {
  id: number;
  title: string;
  content: string | null;
  kb_type: string;
  share_with: string | null;
  shared_users: string[];
  created_by: number | null;
  parent_id: number | null;
}

interface Props {
  item: Item;
  book: Book;
  sectionId: number | null;
  articleId: number | null;
}

const typeLabel = (kbType: string) =>
  kbType === 'knowledge_base' ? 'Livro' : kbType === 'section' ? 'Seção' : 'Artigo';

const typeIcon = (kbType: string) => {
  if (kbType === 'knowledge_base') return <BookOpen size={18} aria-hidden />;
  if (kbType === 'section') return <FolderOpen size={18} aria-hidden />;
  return <FileText size={18} aria-hidden />;
};

const urlDo = (id: number) => `/essentials/knowledge-base/${id}`;

/**
 * Árvore do livro (livro → seções → artigos). Mesmo markup no aside (≥ lg) e na
 * gaveta do celular — a única diferença é quem a envolve. O nó aberto leva
 * `aria-current="page"`, para o leitor de tela anunciar onde o usuário está.
 */
function ArvoreDoLivro({ item, book, sectionId, articleId }: Props) {
  const atual = (ativo: boolean) => (ativo ? ('page' as const) : undefined);
  return (
    <nav aria-label={`Índice do livro ${book.title}`} className="space-y-2">
      <Link
        href={urlDo(book.id)}
        aria-current={atual(item.id === book.id)}
        className={`flex min-h-9 items-center gap-1.5 rounded px-3 py-2 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
          item.id === book.id ? 'bg-primary/15 text-primary' : 'hover:bg-accent'
        }`}
      >
        <BookOpen size={14} aria-hidden /> <span className="truncate">{book.title}</span>
      </Link>

      {book.children.length > 0 ? (
        <ul className="ml-2 space-y-0.5 border-l border-border pl-3">
          {book.children.map((section) => (
            <li key={section.id}>
              <Link
                href={urlDo(section.id)}
                aria-current={atual(item.id === section.id)}
                className={`flex min-h-8 items-center gap-1.5 rounded px-2 py-1 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
                  sectionId === section.id ? 'bg-primary/15 text-primary font-medium' : 'hover:bg-accent'
                }`}
              >
                <FolderOpen size={12} aria-hidden /> <span className="truncate">{section.title}</span>
              </Link>
              {section.children.length > 0 && (
                <ul className="ml-2 mt-0.5 space-y-0.5 border-l border-border pl-3">
                  {section.children.map((article) => (
                    <li key={article.id}>
                      <Link
                        href={urlDo(article.id)}
                        aria-current={atual(item.id === article.id)}
                        className={`flex min-h-8 items-center gap-1.5 rounded px-2 py-1 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${
                          articleId === article.id
                            ? 'bg-primary/15 text-primary font-medium'
                            : 'text-muted-foreground hover:text-foreground'
                        }`}
                      >
                        <FileText size={12} aria-hidden /> <span className="truncate">{article.title}</span>
                      </Link>
                    </li>
                  ))}
                </ul>
              )}
            </li>
          ))}
        </ul>
      ) : (
        <p className="px-3 text-xs text-muted-foreground">Este livro ainda não tem seções.</p>
      )}
    </nav>
  );
}

export default function KnowledgeShow({ item, book, sectionId, articleId }: Props) {
  const [indiceAberto, setIndiceAberto] = useState(false);

  // Caminho "Livro › Seção › Artigo" montado a partir da árvore que já chega — nada de
  // ida ao banco. A seção é achada pelo `sectionId` que o controller resolveu.
  const secao = useMemo(
    () => book.children.find((s) => s.id === sectionId) ?? null,
    [book.children, sectionId],
  );

  // Ordem de leitura do livro (livro, seção, artigos da seção, próxima seção…) para o
  // "Anterior/Próximo" do rodapé: lê o livro inteiro sem voltar ao índice a cada artigo.
  // Os dois vizinhos são pré-carregados ao montar (`prefetch="mount"`, cache de 1 min): o clique
  // — ou a seta do teclado — abre o artigo sem esperar o servidor. Onda F-backend 2026-12-14.
  const { anterior, proximo } = useMemo(() => {
    const ordem: { id: number; title: string }[] = [{ id: book.id, title: book.title }];
    for (const s of book.children) {
      ordem.push({ id: s.id, title: s.title });
      for (const a of s.children) ordem.push({ id: a.id, title: a.title });
    }
    const i = ordem.findIndex((n) => n.id === item.id);
    return {
      anterior: i > 0 ? ordem[i - 1] : null,
      proximo: i >= 0 && i < ordem.length - 1 ? ordem[i + 1] : null,
    };
  }, [book, item.id]);

  // Atalhos de leitura: E edita, ← / → vão ao anterior/próximo. Não disparam com foco
  // num campo nem com modificador (não roubam Ctrl+←, Alt+← do navegador).
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const el = e.target as HTMLElement | null;
      if (!el || el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.isContentEditable) return;
      if (e.metaKey || e.ctrlKey || e.altKey || e.shiftKey) return;
      if (e.key === 'e' || e.key === 'E') { e.preventDefault(); router.visit(`${urlDo(item.id)}/edit`); }
      else if (e.key === 'ArrowLeft' && anterior) { router.visit(urlDo(anterior.id)); }
      else if (e.key === 'ArrowRight' && proximo) { router.visit(urlDo(proximo.id)); }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [item.id, anterior, proximo]);

  const filhoNovo = item.kb_type === 'knowledge_base' ? 'seção' : 'artigo';

  return (
    <>
      <Head title={item.title} />
      <div className="mx-auto max-w-7xl p-6 space-y-4">
        {/* Caminho no livro (padrão Notion): onde este nó mora, clicável. */}
        {item.kb_type !== 'knowledge_base' && (
          <Inline asChild gap={1} className="min-w-0 px-6 text-xs text-muted-foreground">
          <nav aria-label="Caminho no livro">
            <Link href={urlDo(book.id)} className="truncate hover:underline">{book.title}</Link>
            {secao && item.kb_type === 'article' && (
              <>
                <ChevronRight size={12} aria-hidden />
                <Link href={urlDo(secao.id)} className="truncate hover:underline">{secao.title}</Link>
              </>
            )}
            <ChevronRight size={12} aria-hidden />
            <span aria-current="page" className="truncate text-foreground">{item.title}</span>
          </nav>
          </Inline>
        )}
        <PageHeader
          leading={typeIcon(item.kb_type)}
          title={item.title}
          subtitle={
            <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
              <Badge variant="secondary">{typeLabel(item.kb_type)}</Badge>
              {item.kb_type === 'knowledge_base' && item.share_with && (
                <Inline asChild gap={1} className="text-xs">
                <span>
                  <UsersIcon size={12} aria-hidden />
                  Compartilhado: <strong>{item.share_with === 'public' ? 'Público' : 'Apenas selecionados'}</strong>
                  {item.share_with === 'only_with' && item.shared_users.length > 0 && (
                    <span>({item.shared_users.join(', ')})</span>
                  )}
                </span>
                </Inline>
              )}
            </span>
          }
          actions={
            <>
              <Button variant="outline" size="sm" asChild>
                <Link href="/essentials/knowledge-base">
                  <ArrowLeft size={14} aria-hidden /> Voltar
                </Link>
              </Button>
              <Button variant="outline" size="sm" asChild>
                <Link href={`${urlDo(item.id)}/edit`} aria-keyshortcuts="E" title="Editar (atalho E)">
                  <Edit size={14} aria-hidden /> Editar
                </Link>
              </Button>
              {item.kb_type !== 'article' && (
                <Button size="sm" asChild>
                  <Link href={`/essentials/knowledge-base/create?parent=${item.id}`}>
                    <Plus size={14} aria-hidden /> Adicionar {filhoNovo}
                  </Link>
                </Button>
              )}
            </>
          }
        />

        {/* Abaixo de 1024px o índice vira gaveta (padrão Stripe Docs): o artigo ganha a
            largura toda e o índice segue a um toque. */}
        <div className="lg:hidden">
          <Sheet open={indiceAberto} onOpenChange={setIndiceAberto}>
            <SheetTrigger asChild>
              <Button variant="outline" size="sm">
                <ListTree size={14} aria-hidden /> Índice do livro
              </Button>
            </SheetTrigger>
            <SheetContent side="left" className="overflow-y-auto">
              <SheetHeader>
                <SheetTitle>{book.title}</SheetTitle>
                <SheetDescription>Seções e artigos deste livro.</SheetDescription>
              </SheetHeader>
              {/* Clicar num nó é uma visita Inertia sem preserveState: a página remonta e a
                  gaveta já volta fechada, sem handler extra. */}
              <div className="px-4 pb-4">
                <ArvoreDoLivro item={item} book={book} sectionId={sectionId} articleId={articleId} />
              </div>
            </SheetContent>
          </Sheet>
        </div>

        <div className="grid grid-cols-1 gap-4 lg:grid-cols-[280px_1fr]">
          <aside className="hidden lg:block">
            <ArvoreDoLivro item={item} book={book} sectionId={sectionId} articleId={articleId} />
          </aside>

          <div className="min-w-0 space-y-4">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">Conteúdo</CardTitle>
              </CardHeader>
              <CardContent>
                {item.content ? (
                  // HTML já sanitizado no backend (HtmlSanitizer::clean no KnowledgeBaseController@show).
                  <div
                    className="prose prose-sm dark:prose-invert max-w-none"
                    dangerouslySetInnerHTML={{ __html: item.content }}
                  />
                ) : (
                  <Stack gap={3} align="start" className="py-2">
                    <p className="text-sm text-muted-foreground">
                      {item.kb_type === 'article'
                        ? 'Este artigo ainda está em branco.'
                        : `Esta ${typeLabel(item.kb_type).toLowerCase()} ainda não tem texto de apresentação.`}
                    </p>
                    <Button variant="outline" size="sm" asChild>
                      <Link href={`${urlDo(item.id)}/edit`}>
                        <Edit size={14} aria-hidden /> Escrever o conteúdo
                      </Link>
                    </Button>
                  </Stack>
                )}
              </CardContent>
            </Card>

            {(anterior || proximo) && (
              <nav aria-label="Navegar no livro" className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                {anterior ? (
                  <Button variant="outline" className="h-auto justify-start py-2 text-left" asChild>
                    <Link href={urlDo(anterior.id)} aria-keyshortcuts="ArrowLeft" prefetch="mount" cacheFor="1m">
                      <ChevronLeft size={16} aria-hidden />
                      <span className="min-w-0">
                        <span className="block text-xs text-muted-foreground">Anterior</span>
                        <span className="block truncate">{anterior.title}</span>
                      </span>
                    </Link>
                  </Button>
                ) : <span className="hidden sm:block" />}
                {proximo && (
                  <Button variant="outline" className="h-auto justify-end py-2 text-right" asChild>
                    <Link href={urlDo(proximo.id)} aria-keyshortcuts="ArrowRight" prefetch="mount" cacheFor="1m">
                      <span className="min-w-0">
                        <span className="block text-xs text-muted-foreground">Próximo</span>
                        <span className="block truncate">{proximo.title}</span>
                      </span>
                      <ChevronRight size={16} aria-hidden />
                    </Link>
                  </Button>
                )}
              </nav>
            )}
          </div>
        </div>
      </div>
    </>
  );
}

KnowledgeShow.layout = (page: ReactNode) => (
  <AppShellV2 breadcrumbItems={[
    { label: 'Essentials' },
    { label: 'Base de conhecimento', href: '/essentials/knowledge-base' },
  ]}>
    {page}
  </AppShellV2>
);
