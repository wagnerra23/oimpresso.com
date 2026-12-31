// @memcofre
//   tela: /meus-direitos/guia
//   module: Direitos
//   stories: US-DIREITOS-001, US-DIREITOS-002 (UC-DRG-01..03)
//   permissao: pública (sem login, sem pacote)
//
// Guia "Meus direitos com fibromialgia" + checklist (gratuitos · ADR 0461). Fora do AppShellV2 para associada, paciente
// e público; quem entrou no sistema abre pelo menu e segue dentro dele. As respostas do checklist ficam só no navegador — nada é enviado nem
// guardado; a regra é a mesma do servidor (ChecklistDireitos), espelhada em _components/checklist.ts.
import { Head } from '@inertiajs/react';
import { lazy, Suspense, useState, type ReactElement } from 'react';
import { BookOpen, ExternalLink, ListChecks, Scale } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { avaliar, type Respostas } from '../_components/checklist';
import type { DireitoChecklist, Pergunta, SecaoGuia } from '../_components/tipos';

interface Props {
  secoes: SecaoGuia[];
  perguntas: Pergunta[];
  direitos: DireitoChecklist[];
  links: { rotulo: string; href: string }[];
  aviso: string;
  versao: { guia: string; checklist: string };
  premium: boolean;
  /** A pessoa entrou no sistema: a página abre dentro dele, com o menu. */
  no_sistema?: boolean;
}

/** Só quem está no sistema carrega o menu; a página pública segue leve. */
const Sistema = lazy(() => import('@/Layouts/AppShellV2'));

const RESUMO = 'O que diz a lei, os caminhos no INSS e os documentos de cada pedido. Responda o checklist para ver o que pode se aplicar a você.';
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

function Aviso({ texto }: { texto: string }) {
  return (
    <p role="note" className="rounded-md border border-border bg-muted p-3 text-sm text-muted-foreground">
      <Scale className="mr-1 inline size-4 align-text-bottom" aria-hidden /> {texto}
    </p>
  );
}

function SimNao({ pergunta, valor, onChange }: { pergunta: Pergunta; valor: boolean | undefined; onChange: (v: boolean | undefined) => void }) {
  const opcao = (v: boolean, rotulo: string) => (
    <button
      type="button"
      aria-pressed={valor === v}
      onClick={() => onChange(valor === v ? undefined : v)}
      className={cn(
        'min-h-11 rounded-md border px-4 text-sm font-medium',
        valor === v ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-background text-foreground',
      )}
    >
      {rotulo}
    </button>
  );

  return (
    <Stack gap={2} className="border-b border-border py-3 last:border-b-0 sm:flex-row sm:items-center sm:justify-between" asChild><li>
      <div>
        <p className="text-sm text-foreground">{pergunta.texto}</p>
        {pergunta.ajuda && <p className="text-xs text-muted-foreground">{pergunta.ajuda}</p>}
      </div>
      <Inline gap={2} className="shrink-0" role="group" aria-label={pergunta.texto}>
        {opcao(true, 'Sim')}
        {opcao(false, 'Não')}
      </Inline>
    </li></Stack>
  );
}

export default function Guia({ secoes, perguntas, direitos, links, aviso, versao, premium, no_sistema = false }: Props) {
  const [respostas, setRespostas] = useState<Respostas>({});
  const aplicaveis = avaliar(direitos, respostas);
  const respondidas = Object.values(respostas).filter((v) => v !== undefined).length;
  const tituloDaSecao = (chave: string) => secoes.find((s) => s.chave === chave)?.titulo ?? '';

  const dossie = premium && (
    <Button asChild variant="outline" className="self-start">
      <a href="/meus-direitos">Abrir o dossiê dos pacientes</a>
    </Button>
  );
  // Dentro do sistema o menu já está na tela: o cabeçalho é o das outras telas, e o `<main>` é o do shell.
  const Corpo = no_sistema ? 'div' : 'main';

  return (
    <div className={cn('bg-background text-foreground', !no_sistema && 'min-h-screen')} data-screen-label="Meus direitos">
      <Head title="Meus direitos com fibromialgia" />
      {no_sistema && (
        <div data-contract="cabecalho">
          <PageHeader title="Direitos" suffix=" · Guia de direitos" subtitle={RESUMO} actions={dossie || undefined} />
        </div>
      )}
      <Stack gap={6} className={cn('max-w-3xl px-4 py-6', no_sistema ? 'md:px-6' : 'mx-auto')} asChild><Corpo>
        {no_sistema ? <Aviso texto={aviso} /> : (
          <Stack gap={2} asChild><header data-contract="cabecalho">
            <p className={ROTULO}>Guia gratuito</p>
            <h1 className="text-2xl font-semibold">Meus direitos com fibromialgia</h1>
            <p className="text-sm text-muted-foreground">{RESUMO}</p>
            <Aviso texto={aviso} />
            {dossie}
          </header></Stack>
        )}

        <section aria-labelledby="checklist-titulo" data-contract="checklist" className={CARTAO}>
          <Inline gap={2} align="center" asChild><h2 id="checklist-titulo" className="text-lg font-semibold">
            <ListChecks className="size-5" aria-hidden /> Checklist: o que pode se aplicar a você
          </h2></Inline>
          <p className="text-xs text-muted-foreground">Suas respostas ficam só neste aparelho. Nada é enviado nem guardado.</p>
          <ul className="mt-2">
            {perguntas.map((p) => (
              <SimNao key={p.chave} pergunta={p} valor={respostas[p.chave]} onChange={(v) => setRespostas((r) => ({ ...r, [p.chave]: v }))} />
            ))}
          </ul>
          <Stack gap={3} aria-live="polite" className="mt-4">
            {respondidas === 0 ? (
              <p className="text-sm text-muted-foreground">Responda às perguntas para ver os caminhos.</p>
            ) : aplicaveis.length === 0 ? (
              <p className="text-sm text-muted-foreground">Com essas respostas, nenhum caminho apareceu ainda. Leia o guia abaixo: ele explica cada direito.</p>
            ) : (
              aplicaveis.map((d) => (
                <article key={d.chave} className="rounded-md border border-border p-3">
                  <h3 className="font-semibold">Pode se aplicar: {d.titulo}</h3>
                  <p className="text-sm">{d.por_que}</p>
                  <p className="mt-1 text-sm"><span className="font-medium">Próximo passo:</span> {d.proximo_passo}</p>
                  <p className={cn(ROTULO, 'mt-2')}>Documentos</p>
                  <ul className="list-disc pl-5 text-sm">
                    {d.documentos.map((doc) => <li key={doc}>{doc}</li>)}
                  </ul>
                  <a href={`#${d.guia}`} className="mt-1 inline-block text-sm text-primary underline">Ler no guia: {tituloDaSecao(d.guia)}</a>
                </article>
              ))
            )}
          </Stack>
        </section>

        <Stack gap={4} asChild><section aria-labelledby="guia-titulo" data-contract="guia">
          <Inline gap={2} align="center" asChild><h2 id="guia-titulo" className="text-lg font-semibold">
            <BookOpen className="size-5" aria-hidden /> O guia
          </h2></Inline>
          {secoes.map((s) => (
            <article key={s.chave} id={s.chave} className={CARTAO}>
              <h3 className="text-base font-semibold">{s.titulo}</h3>
              <p className="mt-1 text-sm">{s.resumo}</p>
              <ul className="mt-2 list-disc pl-5 text-sm">
                {s.pontos.map((p) => <li key={p} className="mt-1">{p}</li>)}
              </ul>
              {s.cuidado && <p className="mt-2 rounded-md bg-muted p-2 text-sm"><span className="font-medium">Atenção:</span> {s.cuidado}</p>}
              <p className="mt-2 text-xs text-muted-foreground">Base legal: {s.base_legal.join(' · ')}</p>
            </article>
          ))}
        </section></Stack>

        <Stack gap={2} className="pb-8" asChild><footer>
          <Inline gap={4} wrap className="text-sm" asChild><ul>
            {links.map((l) => (
              <li key={l.href}>
                <a href={l.href} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-primary underline">
                  {l.rotulo} <ExternalLink className="size-3" aria-hidden />
                </a>
              </li>
            ))}
          </ul></Inline>
          <Aviso texto={aviso} />
          <p className="text-xs text-muted-foreground">Guia versão {versao.guia} · checklist versão {versao.checklist}</p>
        </footer></Stack>
      </Corpo></Stack>
    </div>
  );
}

// O Inertia chama esta função duas vezes: com as props, para saber se devolve um elemento, e com a página, para desenhar.
Guia.layout = (x: Props | ReactElement<Props>) => {
  const pagina = x as ReactElement<Props>;
  return (pagina.props ?? (x as Props)).no_sistema ? <Suspense fallback={null}><Sistema>{pagina}</Sistema></Suspense> : <>{pagina}</>;
};
