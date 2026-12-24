// Financeiro · Rotinas (US-FIN-100 e US-FIN-101) — uma tela para todas: escolher a rotina, preencher, ver a prévia e confirmar.
// A prévia e a gravação são do servidor; a tela não calcula valor. Mudou um campo, a prévia some: só se confirma o que se viu.

import { router } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Download } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import FinanceiroAbas from '@/Pages/Financeiro/_shared/FinanceiroAbas';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { planilha, type Quadro } from './_lib/planilha';
import { CampoDaRotina, type Campo } from './_components/CampoDaRotina';

interface Previa extends Quadro { avisos: string[]; marca: string }

interface Props {
  rotinas: { nome: string; titulo: string; descricao: string; consulta: boolean }[];
  aberta: { nome: string; titulo: string; descricao: string; consulta: boolean; campos: Campo[]; historico: { resumo: string; quem: string; quando: string }[] } | null;
}

const FALHOU = 'Não foi possível montar a prévia. Tente de novo.';

function baixar(nome: string, p: Previa) {
  const url = URL.createObjectURL(new Blob([planilha(p)], { type: 'text/csv;charset=utf-8' }));
  const a = document.createElement('a');
  a.href = url;
  a.download = `${nome}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

const abrir = (r?: string) => router.get('/financeiro/rotinas', r ? { r } : {}, { preserveScroll: true });

export default function FinanceiroRotinas({ rotinas, aberta }: Props) {
  return (
    <Stack gap={4} className="mx-auto w-full max-w-5xl p-6">
      <PageHeader title="Financeiro" suffix=" · Rotinas" subtitle="Escolha a rotina, confira a prévia e confirme. Nada é gravado antes disso." below={<FinanceiroAbas active="rotinas" />} />
      {aberta ? <Rotina key={aberta.nome} rotina={aberta} /> : (
        [{ titulo: 'Fazer', consulta: false }, { titulo: 'Consultar', consulta: true }].map((g) => {
          const doGrupo = rotinas.filter((r) => r.consulta === g.consulta);
          return doGrupo.length > 0 && (
            <Stack key={g.titulo} gap={2} asChild>
              <section aria-label={g.titulo}>
                <h2 className="m-0 text-sm font-medium text-muted-foreground">{g.titulo}</h2>
                <Grid cols={3} gap={3} className="max-lg:grid-cols-2 max-sm:grid-cols-1">
                  {doGrupo.map((r) => (
                    <Card key={r.nome}>
                      <CardHeader>
                        <CardTitle className="text-base">{r.titulo}</CardTitle>
                        <CardDescription>{r.descricao}</CardDescription>
                      </CardHeader>
                      <CardContent>
                        <Button size="sm" variant="outline" onClick={() => abrir(r.nome)} aria-label={`Abrir ${r.titulo}`}>Abrir</Button>
                      </CardContent>
                    </Card>
                  ))}
                </Grid>
              </section>
            </Stack>
          );
        })
      )}
    </Stack>
  );
}

function Rotina({ rotina }: { rotina: NonNullable<Props['aberta']> }) {
  const vazio = () => Object.fromEntries(rotina.campos.map((c) => [c.nome, c.padrao ?? (c.tipo === 'varios' ? [] : c.tipo === 'pares' ? {} : '')]));
  const [dados, setDados] = useState<Record<string, unknown>>(vazio);
  const [previa, setPrevia] = useState<Previa | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [ocupada, setOcupada] = useState(false);
  const chave = useRef(novaChaveDeEnvio());
  const quadro = useRef<HTMLDivElement>(null);

  useEffect(() => { if (previa) quadro.current?.focus(); }, [previa]);

  const mudar = (nome: string, valor: unknown) => {
    setDados((d) => ({ ...d, [nome]: valor }));
    setPrevia(null);
    setErro(null);
  };

  const verPrevia = async (e: FormEvent) => {
    e.preventDefault();
    setOcupada(true);
    setErro(null);
    try {
      const r = await fetch(`/financeiro/rotinas/${rotina.nome}/previa`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify({ dados }),
      });
      const corpo = (await r.json()) as Previa & { message?: string };
      if (r.ok) setPrevia(corpo);
      else setErro(corpo.message ?? FALHOU);
    } catch {
      setErro(FALHOU);
    } finally {
      setOcupada(false);
    }
  };

  const confirmar = () => {
    if (!previa) return;
    setOcupada(true);
    router.post(`/financeiro/rotinas/${rotina.nome}`, { dados, marca: previa.marca, idempotency_key: chave.current } as never, {
      preserveScroll: true,
      onSuccess: () => { chave.current = novaChaveDeEnvio(); setDados(vazio()); setPrevia(null); },
      onError: (erros) => { setErro(Object.values(erros)[0] ?? 'Não foi possível gravar.'); setPrevia(null); },
      onFinish: () => setOcupada(false),
    });
  };

  return (
    <Stack gap={4}>
      <Inline gap={2}>
        <Button size="sm" variant="ghost" onClick={() => abrir()}><ArrowLeft aria-hidden /> Todas as rotinas</Button>
      </Inline>
      <Card>
        <CardHeader>
          <CardTitle>{rotina.titulo}</CardTitle>
          <CardDescription>{rotina.descricao}</CardDescription>
        </CardHeader>
        <CardContent>
          <Stack asChild gap={4}>
            <form onSubmit={verPrevia} aria-busy={ocupada}>
              <Grid cols={2} gap={4} className="max-sm:grid-cols-1">
                {rotina.campos.map((c) => <CampoDaRotina key={c.nome} campo={c} valor={dados[c.nome]} onChange={(v) => mudar(c.nome, v)} />)}
              </Grid>
              {erro && <p role="alert" className="m-0 rounded-md border border-destructive/30 bg-destructive-soft px-3 py-2 text-sm text-destructive-fg">{erro}</p>}
              <Inline gap={2} justify="end">
                <Button type="submit" variant={previa ? 'outline' : 'default'} disabled={ocupada}>{ocupada && !previa ? 'Montando…' : rotina.consulta ? 'Consultar' : 'Ver a prévia'}</Button>
              </Inline>
            </form>
          </Stack>
        </CardContent>
      </Card>

      {previa && (
        <Card ref={quadro} tabIndex={-1} aria-label={rotina.consulta ? 'Resultado' : 'Prévia'} className="outline-none">
          <CardHeader>
            <CardTitle className="text-base">{rotina.consulta ? 'Resultado' : 'Prévia'}</CardTitle>
            {!rotina.consulta && <CardDescription>Ainda não foi gravado.</CardDescription>}
          </CardHeader>
          <CardContent>
            <Stack gap={4}>
              {previa.avisos.map((a) => <p key={a} className="m-0 rounded-md border border-warning/40 bg-warning-soft px-3 py-2 text-sm text-warning-fg">{a}</p>)}
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="border-b border-border text-left text-xs text-muted-foreground">
                    <tr>{previa.colunas.map((c) => <th key={c} scope="col" className="px-2 py-2 font-medium">{c}</th>)}</tr>
                  </thead>
                  <tbody>
                    {previa.linhas.map((l, i) => (
                      <tr key={i} className="border-b border-border">{l.map((v, j) => <td key={j} className="px-2 py-2 tabular-nums">{v}</td>)}</tr>
                    ))}
                    {previa.linhas.length === 0 && <tr><td colSpan={previa.colunas.length} className="px-2 py-4 text-muted-foreground">Nada a mostrar.</td></tr>}
                  </tbody>
                </table>
              </div>
              {previa.resumo.map(([rotulo, valor]) => (
                <Inline key={rotulo} justify="between" className="border-b border-border pb-1 text-sm">
                  <span className="text-muted-foreground">{rotulo}</span><b className="tabular-nums">{valor}</b>
                </Inline>
              ))}
              <Inline gap={2} justify="end">
                <Button variant="outline" onClick={() => baixar(rotina.nome, previa)}><Download aria-hidden /> Baixar planilha</Button>
                {!rotina.consulta && <Button onClick={confirmar} disabled={ocupada}>{ocupada ? 'Gravando…' : 'Confirmar e gravar'}</Button>}
              </Inline>
            </Stack>
          </CardContent>
        </Card>
      )}

      {rotina.historico.length > 0 && (
        <Card>
          <CardHeader><CardTitle className="text-base">Últimas vezes</CardTitle></CardHeader>
          <CardContent>
            <Stack gap={2}>
              {rotina.historico.map((h, i) => (
                <Inline key={i} justify="between" gap={3} className="text-sm">
                  <span>{h.resumo}</span><span className="shrink-0 text-muted-foreground">{h.quem} · {h.quando}</span>
                </Inline>
              ))}
            </Stack>
          </CardContent>
        </Card>
      )}
    </Stack>
  );
}

FinanceiroRotinas.layout = (page: ReactNode) => (
  <AppShellV2 title="Rotinas — Financeiro" breadcrumbItems={[{ label: 'Financeiro', href: '/financeiro' }, { label: 'Rotinas' }]}>
    {page}
  </AppShellV2>
);
