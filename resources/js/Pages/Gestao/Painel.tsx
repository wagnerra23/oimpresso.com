// @memcofre
//   tela: /clinica/gestao/* · /associacoes/gestao/* · /captacao/gestao/* · /juridico/escritorio/gestao/*
//   module: Core
//   permissao: a de cada rota (o servidor só manda as ações que a pessoa pode fazer)
//
// Tela de gestão: números, tabelas, formulários e textos prontos, montados pelo servidor com
// `App\Support\Telas\TelaDeGestao`. Uma tela só para as funções que cada empresa liga: todas têm a
// mesma busca, o mesmo vazio, o mesmo erro no campo e a mesma confirmação.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowLeft, Copy, Download, TriangleAlert } from 'lucide-react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import { useTudoNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { EscolhaDaGestao as Escolha } from './_components/Escolha';
import { Formulario } from './_components/Formulario';
import { montarUrl, mostrar, texto } from './_components/formato';
import type { Acao, Bloco, Celula, Coluna, LinhaComAcoes, Tela } from './_components/tipos';

type Aberta = { acao: Acao; linha?: LinhaComAcoes; titulo: string } | null;

function Conteudo({ celula, tipo }: { celula: Celula | undefined; tipo?: Coluna['tipo'] }) {
  if (celula !== null && typeof celula === 'object') {
    if (celula.href) return <Link href={celula.href} className="font-medium text-primary underline-offset-4 hover:underline">{celula.texto}</Link>;
    return <Badge variant={celula.tom ?? 'neutral'} dot>{celula.texto}</Badge>;
  }
  if (tipo === 'selo') return <Badge variant="neutral" dot>{mostrar(celula)}</Badge>;
  return <>{mostrar(celula, tipo)}</>;
}

function BotaoDaAcao({ acao, linha, onAbrir, rotuloDe }: { acao: Acao; linha?: LinhaComAcoes; onAbrir: (a: Aberta) => void; rotuloDe?: string }) {
  const nome = rotuloDe ? `${acao.rotulo}: ${rotuloDe}` : acao.rotulo;
  const variante = linha ? 'ghost' : 'default';
  if (acao.metodo === 'abrir') return <Button size="sm" variant={linha ? 'ghost' : 'outline'} asChild><Link href={montarUrl(acao.url, linha)} aria-label={nome}>{acao.rotulo}</Link></Button>;
  if (acao.metodo === 'baixar') return <Button size="sm" variant={linha ? 'ghost' : 'outline'} asChild><a href={montarUrl(acao.url, linha)} aria-label={nome}><Download className="size-4" aria-hidden="true" /> {acao.rotulo}</a></Button>;
  return <Button size="sm" variant={acao.perigo && linha ? 'ghost' : variante} className={acao.perigo ? 'text-destructive' : undefined} aria-label={nome} onClick={() => onAbrir({ acao, linha, titulo: nome })}>{acao.rotulo}</Button>;
}

function Tabela({ b, onAbrir }: { b: Extract<Bloco, { tipo: 'tabela' }>; onAbrir: (a: Aberta) => void }) {
  // Quem dá nome à linha é a primeira coluna de texto: "Aceitar: Ana", não "Aceitar: 25/12/2026".
  const primeira = b.colunas.find((c) => !c.tipo || c.tipo === 'texto') ?? b.colunas[0];
  const acoesDa = (l: LinhaComAcoes) => (b.acoes ?? []).filter((a) => !l._acoes || l._acoes.includes(a.chave));
  const temAcao = b.linhas.some((l) => acoesDa(l).length > 0);
  const ir = (pagina: number) => router.get(window.location.pathname, { ...Object.fromEntries(new URLSearchParams(window.location.search)), [b.paginacao?.parametro ?? 'pagina']: pagina }, { preserveScroll: true, preserveState: true });
  const direita = (t?: Coluna['tipo']) => t === 'moeda' || t === 'numero' || t === 'percentual';
  return (
    <section aria-labelledby={`h-${b.id}`} data-bloco={b.id}>
      <Inline justify="between" align="end" gap={3} wrap className="mb-2">
        <Stack gap={0}>
          <h2 id={`h-${b.id}`} className="text-base font-semibold">{b.titulo}</h2>
          {b.ajuda && <Text size="sm" tone="muted">{b.ajuda}</Text>}
        </Stack>
        <Inline gap={2} wrap>
          {b.baixar && <Button size="sm" variant="outline" asChild><a href={b.baixar.href}><Download className="size-4" aria-hidden="true" /> {b.baixar.rotulo}</a></Button>}
          {b.novo && <BotaoDaAcao acao={b.novo} onAbrir={onAbrir} />}
        </Inline>
      </Inline>
      {b.linhas.length === 0 ? (
        <Card className="p-4"><EmptyState title={b.vazio} /></Card>
      ) : (
        <>
          <Card className="hidden overflow-x-auto p-0 md:block">
            <table className="w-full text-sm">
              <caption className="sr-only">{b.titulo}</caption>
              <thead className="border-b border-border text-left text-xs text-muted-foreground">
                <tr>{b.colunas.map((c) => <th key={c.campo} scope="col" className={`p-3 ${direita(c.tipo) ? 'text-right' : ''}`}>{c.rotulo}</th>)}{temAcao && <th scope="col" className="p-3"><span className="sr-only">Ações</span></th>}</tr>
              </thead>
              <tbody>
                {b.linhas.map((l) => (
                  <tr key={l.id} className="border-b border-border last:border-0">
                    {b.colunas.map((c) => <td key={c.campo} className={`p-3 ${direita(c.tipo) ? 'text-right tabular-nums' : ''}`}><Conteudo celula={l[c.campo]} tipo={c.tipo} /></td>)}
                    {temAcao && <td className="p-3"><Inline gap={1} justify="end" wrap>{acoesDa(l).map((a) => <BotaoDaAcao key={a.chave} acao={a} linha={l} onAbrir={onAbrir} rotuloDe={primeira ? texto(l[primeira.campo], primeira.tipo) : undefined} />)}</Inline></td>}
                  </tr>
                ))}
              </tbody>
            </table>
          </Card>
          <Stack gap={2} className="md:hidden">
            {b.linhas.map((l) => (
              <Card key={l.id} className="p-3">
                <Stack gap={1}>
                  {b.colunas.map((c, i) => (
                    <Inline key={c.campo} justify="between" gap={3}>
                      {i > 0 && <Text size="xs" tone="muted">{c.rotulo}</Text>}
                      <Text size="sm" weight={i === 0 ? 'semibold' : undefined}><Conteudo celula={l[c.campo]} tipo={c.tipo} /></Text>
                    </Inline>
                  ))}
                  {acoesDa(l).length > 0 && <Inline gap={1} wrap>{acoesDa(l).map((a) => <BotaoDaAcao key={a.chave} acao={a} linha={l} onAbrir={onAbrir} rotuloDe={primeira ? texto(l[primeira.campo], primeira.tipo) : undefined} />)}</Inline>}
                </Stack>
              </Card>
            ))}
          </Stack>
        </>
      )}
      {b.paginacao && b.paginacao.paginas > 1 && (
        <Inline justify="between" align="center" gap={2} className="mt-2" role="navigation" aria-label={`Páginas de ${b.titulo}`}>
          <Text size="sm" tone="muted">{b.paginacao.total} no total · página {b.paginacao.pagina} de {b.paginacao.paginas}</Text>
          <Inline gap={2}>
            <Button size="sm" variant="outline" disabled={b.paginacao.pagina <= 1} onClick={() => ir((b.paginacao?.pagina ?? 2) - 1)}>Anterior</Button>
            <Button size="sm" variant="outline" disabled={b.paginacao.pagina >= b.paginacao.paginas} onClick={() => ir((b.paginacao?.pagina ?? 0) + 1)}>Próxima</Button>
          </Inline>
        </Inline>
      )}
    </section>
  );
}

function Quadro({ b, onAbrir }: { b: Extract<Bloco, { tipo: 'quadro' }>; onAbrir: (a: Aberta) => void }) {
  return (
    <Inline gap={3} align="start" className="overflow-x-auto pb-2" role="group" aria-label="Quadro por etapa" data-bloco={b.id}>
      {b.colunas.map((c) => (
        <section key={c.titulo} aria-label={`${c.titulo}: ${c.total}`} className="w-64 shrink-0">
          <Inline justify="between" align="center" className="mb-2"><h2 className="text-sm font-semibold">{c.titulo}</h2><Text size="sm" tone="muted">{c.total}</Text></Inline>
          <Stack gap={2}>
            {c.cartoes.length === 0 && <Text size="sm" tone="muted">Nenhum caso.</Text>}
            {c.cartoes.map((k) => (
              <Card key={k.id} className="p-3">
                <Stack gap={1}>
                  <Link href={k.href} className="text-sm font-medium underline-offset-4 hover:underline">{k.titulo}</Link>
                  {k.texto && <Text size="xs" tone="muted">{k.texto}</Text>}
                  <Inline justify="between" align="center" gap={2}>
                    {k.selo ? <Badge variant={k.selo.tom} dot>{k.selo.texto}</Badge> : <span />}
                    {b.acao && <BotaoDaAcao acao={b.acao} linha={{ id: k.id } as LinhaComAcoes} onAbrir={onAbrir} rotuloDe={k.titulo} />}
                  </Inline>
                </Stack>
              </Card>
            ))}
            {c.total > c.cartoes.length && <Text size="xs" tone="muted">Mais {c.total - c.cartoes.length} nesta etapa.</Text>}
          </Stack>
        </section>
      ))}
    </Inline>
  );
}

function Filtros({ b }: { b: Extract<Bloco, { tipo: 'filtros' }> }) {
  const campos = b.campos.map((c) => ({ ...c, padrao: b.valores[c.nome] ?? c.padrao }));
  const [v, setV] = useState<Record<string, string>>(() => Object.fromEntries(campos.map((c) => [c.nome, String(c.padrao ?? '')])));
  return (
    <Inline asChild gap={3} align="end" wrap>
    <form role="search" onSubmit={(e) => { e.preventDefault(); router.get(window.location.pathname, v, { preserveScroll: true }); }}>
      {campos.map((c) => (
        <Stack key={c.nome} gap={1} className="w-full sm:w-56">
          <label htmlFor={`f-${c.nome}`} className="text-sm font-medium">{c.rotulo}</label>
          {c.tipo === 'opcao' ? (
            <Escolha id={`f-${c.nome}`} valor={v[c.nome] ?? ''} opcoes={c.opcoes ?? []} onEscolher={(x) => setV((a) => ({ ...a, [c.nome]: x }))} />
          ) : (
            <Input id={`f-${c.nome}`} name={c.nome} type={c.tipo === 'data' ? 'date' : 'text'} value={v[c.nome] ?? ''} onChange={(e) => setV((a) => ({ ...a, [c.nome]: e.target.value }))} />
          )}
        </Stack>
      ))}
      <Button type="submit" size="sm" variant="outline">Filtrar</Button>
    </form>
    </Inline>
  );
}

/** Texto pronto ou aviso. O que a pessoa acabou de pedir vem para a vista, também quando o botão estava lá embaixo. */
function Texto({ b }: { b: Extract<Bloco, { tipo: 'texto' }> }) {
  const [copiado, setCopiado] = useState(false);
  const titulo = useRef<HTMLHeadingElement>(null);
  const copiar = async () => { try { await navigator.clipboard.writeText(b.texto); setCopiado(true); } catch { setCopiado(false); } };
  useEffect(() => {
    if (!b.novo) return;
    // Depois de a janela do formulário fechar, senão o foco volta para o botão dela.
    const t = setTimeout(() => { titulo.current?.scrollIntoView?.({ block: 'center' }); titulo.current?.focus({ preventScroll: true }); }, 50);
    return () => clearTimeout(t);
  }, [b.novo, b.texto]);
  const alerta = b.tom === 'warning' || b.tom === 'danger';
  return (
    <Card className={alerta ? 'border-warning bg-warning-soft p-4' : 'p-4'} role={alerta ? 'alert' : undefined}>
      <Inline justify="between" align="start" gap={3} wrap>
        <Inline gap={2} align="center">
          {alerta && <TriangleAlert className="size-5 text-warning-fg" aria-hidden="true" />}
          <h2 ref={titulo} tabIndex={b.novo ? -1 : undefined} className="text-base font-semibold">{b.titulo}</h2>
        </Inline>
        <Inline gap={2}>
          {b.copiar && <Button size="sm" variant="outline" onClick={copiar}><Copy className="size-4" aria-hidden="true" /> <span role="status">{copiado ? 'Copiado' : 'Copiar'}</span></Button>}
          {b.link && <Button size="sm" variant="outline" asChild><a href={b.link.href} target="_blank" rel="noreferrer">{b.link.rotulo}</a></Button>}
        </Inline>
      </Inline>
      <p className="mt-2 whitespace-pre-wrap text-sm">{b.texto}</p>
    </Card>
  );
}

export default function Painel({ tela }: { tela: Tela }) {
  const [aberta, setAberta] = useState<Aberta>(null);
  // Menu por ramo: seções que já estão na barra do lugar não se repetem. Faltando alguma, a lista fica inteira.
  const secoesNoShell = useTudoNoShell(tela.abas ?? []);
  return (
    <div data-screen-label={`Gestão · ${tela.titulo}`}>
      <PageHeader
        title={tela.titulo}
        subtitle={tela.descricao}
        actions={<Inline gap={2} wrap>
          {tela.voltar && <Button variant="ghost" size="sm" asChild><Link href={tela.voltar.href}><ArrowLeft className="size-4" aria-hidden="true" /> {tela.voltar.rotulo}</Link></Button>}
          {(tela.acoes ?? []).map((a) => <BotaoDaAcao key={a.chave} acao={a} onAbrir={setAberta} />)}
        </Inline>}
        below={tela.abas && tela.abas.length > 1 && !secoesNoShell ? (
          <Inline asChild gap={1} className="overflow-x-auto px-4 pb-2"><nav aria-label="Seções">
            {tela.abas.map((a) => <Button key={a.href} size="sm" variant={a.ativa ? 'secondary' : 'ghost'} asChild><Link href={a.href} aria-current={a.ativa ? 'page' : undefined}>{a.rotulo}</Link></Button>)}
          </nav></Inline>
        ) : undefined}
      />
      <Stack gap={5} className="p-4">
        {tela.blocos.map((b, i) => {
          if (b.tipo === 'numeros') {
            return (
              <section key={i} aria-label={b.titulo ?? 'Números'}>
                {b.titulo && <h2 className="mb-2 text-base font-semibold">{b.titulo}</h2>}
                <Grid fit="sm" gap={3}>{b.itens.map((n) => <KpiCard key={n.rotulo} label={n.rotulo} value={mostrar(n.valor, n.formato)} description={n.dica} tone={n.tom === 'neutral' ? undefined : n.tom} />)}</Grid>
              </section>
            );
          }
          if (b.tipo === 'tabela') return <Tabela key={i} b={b} onAbrir={setAberta} />;
          if (b.tipo === 'quadro') return <Quadro key={i} b={b} onAbrir={setAberta} />;
          if (b.tipo === 'filtros') return <Filtros key={i} b={b} />;
          if (b.tipo === 'formulario') {
            return (
              <Card key={i} className="max-w-2xl p-4">
                <h2 className="text-base font-semibold">{b.titulo}</h2>
                {b.ajuda && <Text size="sm" tone="muted" className="mb-3">{b.ajuda}</Text>}
                <Formulario key={JSON.stringify(b.acao.campos?.map((c) => c.padrao))} acao={b.acao} />
              </Card>
            );
          }
          return <Texto key={i} b={b} />;
        })}
      </Stack>
      <Dialog open={aberta !== null} onOpenChange={(o) => !o && setAberta(null)}>
        <DialogContent className="max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{aberta?.titulo}</DialogTitle>
            <DialogDescription className="sr-only">Preencha e confirme.</DialogDescription>
          </DialogHeader>
          {aberta && <Formulario acao={aberta.acao} linha={aberta.linha} onPronto={() => setAberta(null)} onCancelar={() => setAberta(null)} />}
        </DialogContent>
      </Dialog>
    </div>
  );
}

Painel.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
