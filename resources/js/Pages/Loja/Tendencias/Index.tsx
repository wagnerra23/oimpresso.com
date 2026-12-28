// Loja/Tendencias — Tendências pelas fotos (/loja/tendencias). Chave `tendencia_por_foto` (UC-VLOJ-698 a 706).
// A compradora envia as fotos que separou; a IA diz só que roupas aparecem, uma foto por vez, e o servidor soma o que se
// repete e compara com o estoque. Nada é buscado em rede social.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { reduzirFoto } from '@/Lib/reduzirFoto';
import AvisoDaIa from '../_shared/AvisoDaIa';
import { dia, primeiroErro, qtd, semVazios } from '../_shared/texto';

export type Situacao = 'falta' | 'acabou' | 'vende_bem' | 'tem' | 'parado';
export interface NaLoja { modelos: number; exemplos: string[]; saldo: number; vendeu: number; situacao: Situacao; categoria_id: number | null; colecao: string | null }
export interface Aberta {
  id: number; nome: string; apaga_em: string; fotos: { id: number; tem: boolean; lida: boolean; pecas: number }[]; previa: { fotos: number; restam: number | null };
  tendencias: { nome: string; fotos: number[]; loja: NaLoja | null }[];
}
export interface TendenciasProps { leituras: { id: number; nome: string; quando: string; fotos: number; lidas: number }[]; aberta: Aberta | null; maximo: number; dias: number; orcamento: boolean; previsao: boolean }

const DIZ: Record<Situacao, { rotulo: string; tom: 'danger' | 'warning' | 'success' | 'neutral' }> = {
  falta: { rotulo: 'Falta na loja', tom: 'danger' }, acabou: { rotulo: 'Vendeu e acabou', tom: 'danger' }, vende_bem: { rotulo: 'Tem e vende bem', tom: 'success' }, tem: { rotulo: 'Tem', tom: 'neutral' }, parado: { rotulo: 'Tem e está parado', tom: 'warning' },
};
const url = (caminho: string, filtros: Record<string, unknown>) => { const q = new URLSearchParams(Object.entries(semVazios(filtros)).map(([k, v]) => [k, String(v)])).toString(); return q ? `${caminho}?${q}` : caminho; };
const respostas = (n: number) => `${n} ${n === 1 ? 'resposta' : 'respostas'} da IA`;

function Foto({ id, tem, nome, grande = false }: { id: number; tem: boolean; nome: string; grande?: boolean }) {
  const tamanho = grande ? 'h-40 w-full' : 'size-16';
  return tem ? <img src={`/loja/tendencias/fotos/${id}`} alt={nome} loading="lazy" className={`${tamanho} rounded-md border border-border object-cover`} /> : <span className={`${tamanho} rounded-md border border-border bg-muted p-2 text-xs text-muted-foreground`}>Foto apagada</span>;
}

function Leitura({ aberta: a, maximo, orcamento, previsao }: { aberta: Aberta; maximo: number; orcamento: boolean; previsao: boolean }) {
  const [ocupado, setOcupado] = useState('');
  const [erro, setErro] = useState('');
  const recarregar = () => router.reload({ only: ['aberta', 'leituras', 'jana'] });
  const { fotos: aLer, restam } = a.previa;
  const cabem = maximo - a.fotos.length;
  const existe = new Set(a.fotos.filter((f) => f.tem).map((f) => f.id));

  async function enviar(lista: File[]) {
    setErro(lista.length > cabem ? `Cabem mais ${cabem} fotos nesta leitura: enviei as primeiras.` : '');
    const vao = lista.slice(0, cabem);
    for (const [i, foto] of vao.entries()) {
      setOcupado(`Enviando ${i + 1} de ${vao.length}…`);
      const corpo = new FormData();
      corpo.append('foto', await reduzirFoto(foto));
      const r = await enviarJson(`/loja/tendencias/${a.id}/fotos`, corpo);
      if (!r.ok) { setErro(`${foto.name}: ${primeiroErro(r.erros)}`); break; }
    }
    setOcupado(''); recarregar();
  }
  async function ler() {
    setErro('');
    for (let faltam = aLer; faltam > 0;) {
      setOcupado(`Lendo as fotos: faltam ${faltam}…`);
      const r = await enviarJson<{ faltam: number }>(`/loja/tendencias/${a.id}/ler`, { faltam });
      if (!r.ok) { setErro(primeiroErro(r.erros)); break; }
      if (r.dados.faltam >= faltam) break;
      faltam = r.dados.faltam;
    }
    setOcupado(''); recarregar();
  }
  async function mandar(caminho: string, depois: () => void) {
    const r = await enviarJson(`/loja/tendencias/${caminho}`, {});
    if (r.ok) depois(); else setErro(primeiroErro(r.erros));
  }

  return (
    <>
      <Card>
        <CardHeader><Inline gap={2} justify="between" wrap><CardTitle className="text-base">{a.nome}</CardTitle><Button size="sm" variant="ghost" disabled={ocupado !== ''} onClick={() => void mandar(`${a.id}/excluir`, () => router.get('/loja/tendencias'))}>Excluir leitura e fotos</Button></Inline></CardHeader>
        <CardContent><Stack gap={4} align="stretch">
          {cabem > 0 && <Stack gap={1} align="stretch"><Label htmlFor="ten-fotos">Fotos que você separou (cabem mais {cabem})</Label><Input id="ten-fotos" type="file" accept="image/jpeg,image/png,image/webp" multiple disabled={ocupado !== ''} onChange={(e) => { const l = [...(e.target.files ?? [])]; e.target.value = ''; if (l.length) void enviar(l); }} /></Stack>}
          <p className="text-xs text-muted-foreground">Use fotos que você pode usar. A IA descreve só as roupas, nunca as pessoas. As fotos são apagadas em {dia(a.apaga_em)}.</p>
          {a.fotos.length > 0 && (
            <Grid min="sm" gap={3}>
              {a.fotos.map((f, i) => (
                <Stack key={f.id} gap={1} align="stretch"><Foto id={f.id} tem={f.tem} nome={`Foto ${i + 1}`} grande />
                  <Inline gap={2} justify="between"><span className="text-xs text-muted-foreground">{f.lida ? (f.pecas === 0 ? 'Nenhuma roupa reconhecida' : `${f.pecas} ${f.pecas === 1 ? 'peça lida' : 'peças lidas'}`) : 'Ainda não lida'}</span><Button size="sm" variant="ghost" aria-label={`Tirar a foto ${i + 1}`} disabled={ocupado !== ''} onClick={() => void mandar(`fotos/${f.id}/tirar`, recarregar)}>Tirar</Button></Inline></Stack>
              ))}
            </Grid>
          )}
          {aLer > 0 && (
            <Stack gap={2} align="start">
              <p className="text-sm" data-testid="previa">Ler {aLer} {aLer === 1 ? 'foto' : 'fotos'} gasta {respostas(aLer)}.{restam !== null && ` Você ainda tem ${qtd(restam)} neste mês${restam < aLer ? `: dá para ler ${restam}` : ''}.`}</p>
              <Button disabled={ocupado !== '' || restam === null || restam === 0} onClick={() => void ler()}>Ler as fotos</Button>
              <AvisoDaIa />
            </Stack>
          )}
          {ocupado && <p role="status" className="text-sm">{ocupado}</p>}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack></CardContent>
      </Card>
      {a.fotos.some((f) => f.lida) && (
        <Card>
          <CardHeader><CardTitle className="text-base">O que se repete</CardTitle></CardHeader>
          <CardContent>
            {a.tendencias.length === 0 ? <EmptyState icon="search-x" title="Nada se repetiu ainda" description="Uma tendência aparece quando a mesma combinação está em duas fotos ou mais. Envie mais fotos." /> : (
              <Stack gap={2} align="stretch">
                <ul className="divide-y divide-border">
                  {a.tendencias.map((t) => (
                    <li key={t.nome} className="py-4" data-contract="tendencia">
                      <Stack gap={2} align="stretch">
                        <Inline gap={2} wrap><strong className="text-sm">{t.nome}</strong><span className="text-xs text-muted-foreground">em {t.fotos.length} fotos</span>{t.loja && <Badge variant={DIZ[t.loja.situacao].tom}>{DIZ[t.loja.situacao].rotulo}</Badge>}</Inline>
                        <Inline gap={2} wrap>{t.fotos.map((id) => <Foto key={id} id={id} tem={existe.has(id)} nome={`Foto ${a.fotos.findIndex((f) => f.id === id) + 1}, ${t.nome}`} />)}</Inline>
                        {t.loja && t.loja.modelos > 0 && <span className="text-sm">{t.loja.modelos} {t.loja.modelos === 1 ? 'modelo parecido' : 'modelos parecidos'} ({t.loja.exemplos.join(', ')}{t.loja.modelos > t.loja.exemplos.length ? '…' : ''}): {qtd(t.loja.saldo)} em estoque, {qtd(t.loja.vendeu)} {t.loja.vendeu === 1 ? 'vendida' : 'vendidas'} em 90 dias.</span>}
                        {t.loja && t.loja.modelos === 0 && <span className="text-sm">Nenhuma peça parecida no seu cadastro.</span>}
                        {t.loja && (orcamento || previsao) && (
                          <Inline gap={2} wrap>
                            {orcamento && <Button asChild size="sm" variant="outline"><a href={url('/loja/orcamento', { colecao: t.loja.colecao })} aria-label={`Levar ${t.nome} ao orçamento de compra`}>Levar ao orçamento</a></Button>}
                            {previsao && <Button asChild size="sm" variant="outline"><a href={url('/loja/previsao', { categoria: t.loja.categoria_id })} aria-label={`Ver a previsão de compra de ${t.nome}`}>Ver a previsão de compra</a></Button>}
                          </Inline>
                        )}
                      </Stack>
                    </li>
                  ))}
                </ul>
                <p className="text-xs text-muted-foreground">A comparação é pelo nome, categoria, descrição e cor do cadastro: peça cadastrada só com código não é achada.</p>
              </Stack>
            )}
          </CardContent>
        </Card>
      )}
    </>
  );
}

export default function Tendencias({ leituras, aberta, maximo, dias, orcamento, previsao }: TendenciasProps) {
  const [nome, setNome] = useState('');
  const [erro, setErro] = useState('');
  async function criar() {
    const r = await enviarJson<{ id: number }>('/loja/tendencias', { nome });
    if (r.ok) { setNome(''); setErro(''); router.get('/loja/tendencias', { ver: r.dados.id }); } else setErro(primeiroErro(r.erros));
  }
  return (
    <>
      <Head title="Tendências pelas fotos" />
      <PageHeader title="Tendências pelas fotos" subtitle="Separe fotos de redes sociais ou de desfile e veja o que se repete, e se a sua loja tem." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        <Card><CardContent className="py-4">
          <form onSubmit={(e) => { e.preventDefault(); if (nome.trim()) void criar(); }}>
            <Stack gap={1} align="stretch"><Label htmlFor="ten-nome">Nova leitura</Label><Inline gap={2} wrap><Input id="ten-nome" className="w-72!" maxLength={80} placeholder="Desfiles de inverno" value={nome} onChange={(e) => setNome(e.target.value)} /><Button type="submit" disabled={nome.trim() === ''}>Começar</Button></Inline>
              <span className="text-xs text-muted-foreground">Até {maximo} fotos por leitura, guardadas por {dias} dias.</span>{erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}</Stack>
          </form>
        </CardContent></Card>
        {aberta && <Leitura key={aberta.id} aberta={aberta} maximo={maximo} orcamento={orcamento} previsao={previsao} />}
        {leituras.length > 0 ? (
          <Card><CardHeader><CardTitle className="text-base">Leituras</CardTitle></CardHeader><CardContent><ul className="divide-y divide-border">
            {leituras.map((l) => <li key={l.id}><button type="button" className="w-full py-3 text-left hover:bg-muted" aria-current={l.id === aberta?.id || undefined} onClick={() => router.get('/loja/tendencias', { ver: l.id }, { preserveScroll: true })}><Inline gap={2} justify="between" wrap><strong className="text-sm">{l.nome}</strong><span className="text-xs text-muted-foreground">{dia(l.quando)}, {l.lidas} de {l.fotos} fotos lidas</span></Inline></button></li>)}
          </ul></CardContent></Card>
        ) : <Card><CardContent className="py-4"><EmptyState icon="images" title="Nenhuma leitura ainda" description="Dê um nome, envie as fotos que você separou e mande ler." /></CardContent></Card>}
      </Stack>
    </>
  );
}

Tendencias.layout = (page: ReactNode) => <AppShellV2 title="Tendências pelas fotos" breadcrumbItems={[{ label: 'Compras' }, { label: 'Tendências pelas fotos' }]}>{page}</AppShellV2>;
