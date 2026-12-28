// @memcofre
//   tela: /situacao
//   module: Site
//   stories: página pública de situação do sistema e aviso de parada
//
// Charter: ./Situacao.charter.md · Casos: ./Situacao.casos.md
// Pública. A equipe da plataforma, entrada no sistema, publica e encerra aviso aqui mesmo.

import { type FormEvent, type ReactNode } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { fmtDataBr, fmtDataHoraBr } from '@/Lib/datetime-br';
import SiteLayout from '@/Layouts/SiteLayout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { RegrasDaPlataforma, type RegraDaPlataforma } from './_components/RegrasDaPlataforma';

interface Aviso { id: number; titulo: string; texto: string | null; comecou_em: string; resolvido_em: string | null }
interface Props {
  tudo_certo: boolean;
  partes: { nome: string; ok: boolean }[];
  avisos: Aviso[];
  dias: { dia: string; pct: number | null }[];
  conferido_em: string;
  equipe: boolean;
  ensaio: { perda_horas: number; parada_horas: number; ultimo: { quando: string; ok: boolean; restaurou: boolean; segundos: number; copia_de: string | null } | null } | null;
  regras: RegraDaPlataforma[] | null;
}

function Bloco({ titulo, children }: { titulo: string; children: ReactNode }) {
  return <section className="space-y-3 rounded-lg border border-border bg-card p-5"><h2 className="text-sm font-semibold text-foreground">{titulo}</h2>{children}</section>;
}

function cor(pct: number | null) {
  if (pct === null) return 'bg-muted';
  return pct >= 99 ? 'bg-success' : pct >= 95 ? 'bg-warning' : 'bg-destructive';
}

function NovoAviso() {
  const { data, setData, post, processing, errors, reset } = useForm({ titulo: '', texto: '' });
  const publicar = (e: FormEvent) => { e.preventDefault(); post('/situacao/avisos', { preserveScroll: true, onSuccess: () => reset() }); };

  return (
    <form onSubmit={publicar} className="space-y-3">
      <div className="space-y-1"><Label htmlFor="av-titulo">O que está acontecendo</Label><Input id="av-titulo" maxLength={120} value={data.titulo} onChange={(e) => setData('titulo', e.target.value)} />
        {errors.titulo ? <p role="alert" className="text-sm text-destructive">{errors.titulo}</p> : null}</div>
      <div className="space-y-1"><Label htmlFor="av-texto">Detalhe (opcional)</Label><Textarea id="av-texto" rows={2} maxLength={1000} value={data.texto} onChange={(e) => setData('texto', e.target.value)} /></div>
      <Button type="submit" disabled={processing}>Publicar aviso</Button>
      <p className="text-xs text-muted-foreground">Aparece nesta página e numa faixa para quem está usando o sistema, até você encerrar.</p>
    </form>
  );
}

function Situacao({ tudo_certo, partes, avisos, dias, conferido_em, equipe, ensaio, regras }: Props) {
  const contados = dias.filter((d) => d.pct !== null);
  const media = contados.length ? contados.reduce((s, d) => s + (d.pct ?? 0), 0) / contados.length : null;

  return (
    <>
      <Head title="Situação do sistema" />
      <Stack gap={5} className="mx-auto max-w-2xl px-4 py-12 sm:px-6" data-contract="situacao">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-foreground">{tudo_certo ? 'Tudo funcionando' : 'Há algo fora do normal'}</h1>
          <p className="mt-1 text-sm text-muted-foreground">Conferido em {fmtDataHoraBr(conferido_em)}.</p>
        </div>

        <Bloco titulo="Agora">
          <ul className="divide-y divide-border">
            {partes.map((p) => <Inline asChild key={p.nome} justify="between" className="py-2 text-sm"><li><span>{p.nome}</span><Badge variant={p.ok ? 'secondary' : 'destructive'}>{p.ok ? 'Funcionando' : 'Com problema'}</Badge></li></Inline>)}
          </ul>
        </Bloco>

        {avisos.length ? (
          <Bloco titulo="Avisos">
            <ul className="divide-y divide-border">
              {avisos.map((a) => (
                <Inline asChild key={a.id} wrap justify="between" align="start" gap={3} className="py-3 text-sm"><li>
                  <div className="min-w-0"><p className="font-medium">{a.titulo}</p>{a.texto ? <p className="text-muted-foreground">{a.texto}</p> : null}
                    <p className="text-xs text-muted-foreground">Desde {fmtDataHoraBr(a.comecou_em)}{a.resolvido_em ? `, resolvido em ${fmtDataHoraBr(a.resolvido_em)}` : ''}</p></div>
                  {a.resolvido_em ? <Badge variant="secondary">Resolvido</Badge> : equipe ? <Button size="sm" variant="outline" onClick={() => router.put(`/situacao/avisos/${a.id}`, {}, { preserveScroll: true })}>Marcar como resolvido</Button> : <Badge variant="destructive">Aberto</Badge>}
                </li></Inline>
              ))}
            </ul>
          </Bloco>
        ) : null}

        <Bloco titulo="Últimos 30 dias">
          <Inline gap={1} align="stretch" className="h-8" role="img" aria-label={media === null ? 'Ainda sem dias completos contados' : `Média de ${media.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}% do tempo no ar`}>
            {dias.map((d) => <span key={d.dia} className={`flex-1 rounded-sm ${cor(d.pct)}`} title={`${fmtDataBr(d.dia)}: ${d.pct === null ? 'sem contagem' : `${d.pct.toLocaleString('pt-BR')}% no ar`}`} />)}
          </Inline>
          <p className="text-sm text-muted-foreground">{media === null ? 'A contagem começou agora. O primeiro dia completo aparece amanhã.' : `${media.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}% do tempo no ar, em ${contados.length} dias contados.`}</p>
        </Bloco>

        {equipe ? <Bloco titulo="Publicar aviso"><NovoAviso /></Bloco> : null}
        {regras ? <Bloco titulo="Regras do sistema inteiro (só a equipe vê)"><RegrasDaPlataforma regras={regras} /></Bloco> : null}
        {ensaio ? (
          <Bloco titulo="Cópia de segurança (só a equipe vê)">
            <p className="text-sm">Combinado: perder no máximo {ensaio.perda_horas} horas de dados e voltar em até {ensaio.parada_horas} horas.</p>
            <p className="text-sm text-muted-foreground">{ensaio.ultimo ? `Último ensaio em ${fmtDataHoraBr(ensaio.ultimo.quando)}: ${ensaio.ultimo.ok ? 'passou' : 'não passou'}, ${ensaio.ultimo.restaurou ? 'com o banco restaurado' : 'só com a leitura do arquivo'}, em ${Math.ceil(ensaio.ultimo.segundos / 60)} min.` : 'Nenhum ensaio registrado ainda.'}</p>
          </Bloco>
        ) : null}
      </Stack>
    </>
  );
}

Situacao.layout = (page: ReactNode) => <SiteLayout>{page}</SiteLayout>;

export default Situacao;
