// @memcofre
//   tela: /associacoes/associados/importar
//   module: Associacoes
//   stories: PR U1 (U1-04 importar associados de planilha e do WhatsApp)
//   permissao: associacoes.access · conferir e importar exigem associacoes.editar
//
// Importar associados em dois passos: (1) escolher a planilha ou colar a lista do WhatsApp e conferir;
// (2) ver a prévia — quem entra, quem já está nos contatos (entra sem duplicar), quem já é associado,
// quem está repetido e quem tem problema — e só então importar. Nada é gravado antes do clique final,
// e o servidor confere de novo na hora de gravar. O aceite de cada pessoa fica pendente até ela
// confirmar pelo link do portal (ADR 0451 D5): a planilha não dá aceite por ninguém.
import { Link, router } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Download, FileSpreadsheet, MessageCircle, Upload } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { cn } from '@/Lib/utils';
import { trilhaAssociacao } from './_components/trilhaAssociacao';

type Situacao = 'novo' | 'contato_existente' | 'ja_associado' | 'repetido' | 'invalido';
interface LinhaPrevia { linha: number; nome: string; celular: string; cidade: string; entrou_em: string; situacao: Situacao; motivo: string | null }
interface Previa { linhas: LinhaPrevia[]; resumo: Record<Situacao | 'entram', number> }
interface Props {
  pode_editar: boolean;
  modelo: { colunas: string[]; exemplo: string[] };
}

const ROTULO: Record<Situacao, { texto: string; tom: 'success' | 'info' | 'neutral' | 'warning' | 'destructive' }> = {
  novo: { texto: 'Entra', tom: 'success' },
  contato_existente: { texto: 'Entra · já nos contatos', tom: 'info' },
  ja_associado: { texto: 'Já é associado', tom: 'neutral' },
  repetido: { texto: 'Repetido na lista', tom: 'warning' },
  invalido: { texto: 'Precisa corrigir', tom: 'destructive' },
};
const ENTRA: Situacao[] = ['novo', 'contato_existente'];
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
const celularBR = (d: string) => (d.length === 11 ? `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}` : d.length === 10 ? `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}` : d);

function Origem({ ativa, onClick, icone, titulo, detalhe }: { ativa: boolean; onClick: () => void; icone: ReactNode; titulo: string; detalhe: string }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={ativa}
      className={cn('flex min-h-11 items-start gap-3 rounded-lg border p-4 text-left transition-colors', ativa ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/50')}
    >
      <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-full', ativa ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground')} aria-hidden="true">{icone}</span>
      <span>
        <span className="block text-sm font-semibold">{titulo}</span>
        <span className="block text-sm text-muted-foreground">{detalhe}</span>
      </span>
    </button>
  );
}

function Resumo({ previa }: { previa: Previa }) {
  const r = previa.resumo;
  const itens: [string, number, string][] = [
    ['Entram', r.entram, 'text-success'],
    ['Já nos contatos (sem duplicar)', r.contato_existente, 'text-foreground'],
    ['Já são associados', r.ja_associado, 'text-muted-foreground'],
    ['Repetidos na lista', r.repetido, 'text-warning'],
    ['Precisam de correção', r.invalido, 'text-destructive'],
  ];
  return (
    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-5" data-contract="resumo-previa">
      {itens.map(([rotulo, n, cor]) => (
        <div key={rotulo} className="rounded-lg border border-border p-3">
          <dt className="text-xs text-muted-foreground">{rotulo}</dt>
          <dd className={cn('text-2xl font-semibold tabular-nums', cor)}>{n}</dd>
        </div>
      ))}
    </dl>
  );
}

export default function Importar({ pode_editar, modelo }: Props) {
  const [origem, setOrigem] = useState<'planilha' | 'whatsapp'>('planilha');
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [texto, setTexto] = useState('');
  const [previa, setPrevia] = useState<Previa | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const [ver, setVer] = useState<'problemas' | 'todos'>('problemas');

  const conferir = async (e: FormEvent) => {
    e.preventDefault();
    setErro(null);
    setEnviando(true);
    const corpo = new FormData();
    corpo.append('origem', origem);
    if (origem === 'planilha' && arquivo) corpo.append('arquivo', arquivo);
    if (origem === 'whatsapp') corpo.append('texto', texto);
    const res = await fetch('/associacoes/associados/importar/previa', {
      method: 'POST',
      body: corpo,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    }).catch(() => null);
    setEnviando(false);
    const json = res ? await res.json().catch(() => ({})) : {};
    if (res?.ok && json.previa) {
      setPrevia(json.previa as Previa);
      setVer((json.previa as Previa).linhas.some((l) => !ENTRA.includes(l.situacao)) ? 'problemas' : 'todos');
      return;
    }
    const erros = (json.errors ?? {}) as Record<string, string[]>;
    setErro(Object.values(erros)[0]?.[0] ?? 'Não foi possível conferir agora. Tente de novo em instantes.');
  };

  const importar = () => {
    if (!previa) return;
    setEnviando(true);
    router.post('/associacoes/associados/importar', {
      linhas: previa.linhas.map((l) => ({ nome: l.nome, celular: l.celular, cidade: l.cidade, entrou_em: l.entrou_em })),
    }, {
      onError: (e) => setErro(Object.values(e)[0] ?? 'Não foi possível importar.'),
      onFinish: () => setEnviando(false),
    });
  };

  const visiveis = useMemo(() => {
    if (!previa) return [];
    return ver === 'todos' ? previa.linhas : previa.linhas.filter((l) => !ENTRA.includes(l.situacao));
  }, [previa, ver]);
  const podeConferir = origem === 'planilha' ? arquivo !== null : texto.trim().length > 0;

  return (
    <div data-screen-label="Associação · Importar associados">
      <div data-contract="cabecalho">
        <PageHeader
          title="Importar associados"
          subtitle="De uma planilha ou da lista do WhatsApp. Você confere tudo antes de gravar."
          actions={<Button variant="outline" asChild className="min-h-11"><Link href="/associacoes/associadas"><ArrowLeft className="size-4" aria-hidden="true" /> Associados</Link></Button>}
        />
      </div>
      <div className="flex flex-col gap-4 p-4">
        {!pode_editar && (
          <Card><CardContent className="pt-6 text-sm">Só quem cadastra na diretoria pode importar. Peça a essa pessoa para trazer a lista.</CardContent></Card>
        )}

        {pode_editar && previa === null && (
          <form onSubmit={conferir} className="flex flex-col gap-4" data-contract="passo-escolher">
            <div className="grid gap-3 sm:grid-cols-2">
              <Origem ativa={origem === 'planilha'} onClick={() => setOrigem('planilha')} icone={<FileSpreadsheet className="size-5" />} titulo="Planilha" detalhe="Excel (.xlsx) ou .csv, uma pessoa por linha." />
              <Origem ativa={origem === 'whatsapp'} onClick={() => setOrigem('whatsapp')} icone={<MessageCircle className="size-5" />} titulo="Lista do WhatsApp" detalhe="Copie os contatos do grupo e cole aqui." />
            </div>

            {origem === 'planilha' ? (
              <Card>
                <CardHeader><CardTitle className="text-base">Escolha a planilha</CardTitle></CardHeader>
                <CardContent className="flex flex-col gap-4">
                  <p className="text-sm text-muted-foreground">
                    Use as colunas <strong className="text-foreground">{modelo.colunas.join(' · ')}</strong>. Só nome e celular são obrigatórios.
                    Baixe o modelo se preferir começar dele.
                  </p>
                  <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild className="min-h-11"><a href="/associacoes/associados/importar/modelo.xlsx" download><Download className="size-4" aria-hidden="true" /> Modelo Excel</a></Button>
                    <Button variant="outline" asChild className="min-h-11"><a href="/associacoes/associados/importar/modelo.csv" download><Download className="size-4" aria-hidden="true" /> Modelo CSV</a></Button>
                  </div>
                  <Label htmlFor="importar-arquivo" className="flex min-h-24 cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-border p-4 text-center hover:bg-muted/40">
                    <Upload className="size-6 text-muted-foreground" aria-hidden="true" />
                    <span className="text-sm font-medium">{arquivo ? arquivo.name : 'Toque para escolher o arquivo'}</span>
                    <span className="text-xs text-muted-foreground">.xlsx ou .csv, até 5 MB</span>
                  </Label>
                  <input id="importar-arquivo" type="file" accept=".xlsx,.xls,.csv,.ods,.txt" className="sr-only" onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} />
                </CardContent>
              </Card>
            ) : (
              <Card>
                <CardHeader><CardTitle className="text-base">Cole a lista</CardTitle></CardHeader>
                <CardContent className="flex flex-col gap-2">
                  <Label htmlFor="importar-texto">Uma pessoa por linha, com o nome e o celular</Label>
                  <Textarea id="importar-texto" rows={8} value={texto} onChange={(e) => setTexto(e.target.value)} placeholder={'Maria Exemplo - (48) 90000-0001\nJoão Exemplo: +55 48 90000-0002'} />
                  <p className="text-xs text-muted-foreground">No WhatsApp: abra o grupo › dados do grupo › participantes, copie e cole aqui.</p>
                </CardContent>
              </Card>
            )}

            {erro && <p className="text-sm text-destructive" role="alert">{erro}</p>}
            <Button type="submit" className="min-h-11 sm:self-start" disabled={!podeConferir || enviando}>{enviando ? 'Conferindo…' : 'Conferir antes de importar'}</Button>
          </form>
        )}

        {pode_editar && previa !== null && (
          <div className="flex flex-col gap-4" data-contract="passo-previa">
            <Resumo previa={previa} />
            <p className="text-sm text-muted-foreground">
              Duplicados não entram: quem tem o mesmo celular de outra linha, ou já é associado, fica de fora.
              O aceite de cada pessoa fica <strong className="text-foreground">pendente</strong> até ela confirmar pelo link do portal.
            </p>
            <div className="flex gap-2" role="group" aria-label="O que mostrar">
              <Button variant={ver === 'problemas' ? 'default' : 'outline'} className="min-h-11" aria-pressed={ver === 'problemas'} onClick={() => setVer('problemas')}>
                Fora da importação ({previa.linhas.length - previa.resumo.entram})
              </Button>
              <Button variant={ver === 'todos' ? 'default' : 'outline'} className="min-h-11" aria-pressed={ver === 'todos'} onClick={() => setVer('todos')}>
                Todas as linhas ({previa.linhas.length})
              </Button>
            </div>
            {visiveis.length === 0 ? (
              <p className="rounded-lg border border-border p-4 text-sm">Nenhuma linha fora da importação: todas as pessoas entram.</p>
            ) : (
              <ul className="flex flex-col divide-y divide-border rounded-lg border border-border" aria-label="Prévia da importação">
                {visiveis.slice(0, 300).map((l) => (
                  <li key={l.linha} className="flex flex-col gap-1 p-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                      <p className="truncate text-sm font-medium"><span className="mr-2 tabular-nums text-muted-foreground">{l.linha}</span>{l.nome || 'Sem nome'}</p>
                      <p className="text-sm tabular-nums text-muted-foreground">{[l.celular ? celularBR(l.celular) : 'sem celular', l.cidade].filter(Boolean).join(' · ')}</p>
                      {l.motivo && <p className="text-xs text-muted-foreground">{l.motivo}</p>}
                    </div>
                    <Badge variant={ROTULO[l.situacao].tom} className="self-start sm:self-center">{ROTULO[l.situacao].texto}</Badge>
                  </li>
                ))}
              </ul>
            )}
            {erro && <p className="text-sm text-destructive" role="alert">{erro}</p>}
            <div className="flex flex-col gap-2 sm:flex-row">
              <Button className="min-h-11" disabled={previa.resumo.entram === 0 || enviando} onClick={importar}>
                {enviando ? 'Importando…' : previa.resumo.entram === 1 ? 'Importar 1 associado' : `Importar ${previa.resumo.entram} associados`}
              </Button>
              <Button variant="outline" className="min-h-11" disabled={enviando} onClick={() => { setPrevia(null); setErro(null); }}>Escolher outro arquivo</Button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}

Importar.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Associados', '/associacoes/associadas', 'Importar')}>{page}</AppShellV2>;
