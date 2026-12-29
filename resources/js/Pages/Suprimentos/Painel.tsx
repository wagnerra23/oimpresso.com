// @memcofre
//   tela: /suprimentos/{grupo}/{assunto}
//   module: Estoque (US-ESTOQUE-012)
//   tipo: LIST + formulário em janela, desenhados pelo que o servidor manda
//   rules: o servidor confere empresa, filial, permissão e tipo de cada campo; número vai puro (21.375) · Tier 0
//   adrs: 0093, 0104

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import EscolherVariacao from '@/Components/shared/EscolherVariacao';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import SupplierCombobox from '@/Pages/Purchase/_components/SupplierCombobox';
import EscolherClienteDoCadastro from './_components/EscolherClienteDoCadastro';
import { casasDe } from '@/Lib/numberPtBR';
import { pedir } from '@/Lib/pedir';
import { linkWhatsApp } from '@/Lib/whatsapp';
import { router } from '@inertiajs/react';
import { Download, Plus, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';

type Tom = 'success' | 'warning' | 'destructive' | 'neutral';
type TipoDeColuna = 'texto' | 'qtd' | 'dinheiro' | 'custo' | 'pct' | 'data' | 'selo' | 'conversa' | 'abrir';

export interface Campo {
  chave: string;
  rotulo: string;
  tipo: 'texto' | 'area' | 'numero' | 'dinheiro' | 'data' | 'hora' | 'escolha' | 'produto' | 'fornecedor' | 'cliente' | 'local' | 'sim' | 'itens';
  livre?: boolean;
  /** A pessoa não acrescenta, tira nem troca: a lista veio pronta. */
  fixo?: boolean;
  ajuda?: string;
  inicial?: unknown;
  opcoes?: { valor: string; texto: string }[];
  campos?: Campo[];
}

interface Acao {
  rotulo: string;
  confirma?: string;
  campos: Campo[];
}

interface Linha {
  id: string;
  celulas: Record<string, unknown>;
  acoes: string[];
  valores: Record<string, Record<string, unknown>>;
}

export interface PainelPageProps {
  grupo: { chave: string; titulo: string };
  assuntos: { chave: string; titulo: string }[];
  assunto: { chave: string; titulo: string; explica: string; botao: string };
  busca: string;
  /** Datas que escolhem o que a lista mostra. */
  filtros?: { chave: string; rotulo: string; valor: string }[];
  colunas: { chave: string; rotulo: string; tipo: TipoDeColuna }[];
  linhas: Linha[];
  total: number;
  numeros: { rotulo: string; valor: unknown; tipo: TipoDeColuna; nota?: string }[];
  campos: Campo[];
  acoes: Record<string, Acao>;
}

type Valores = Record<string, unknown>;
interface Escolhido {
  id: number;
  label: string;
}

const NUMERICA: TipoDeColuna[] = ['qtd', 'dinheiro', 'custo', 'pct'];

function mostrar(v: unknown, tipo: TipoDeColuna): ReactNode {
  // Só abre a conversa com o texto pronto: quem envia é a pessoa.
  if (tipo === 'conversa') return Array.isArray(v) ? <Button asChild size="sm" variant="outline"><a href={linkWhatsApp(String(v[0]), String(v[1]))} target="_blank" rel="noopener noreferrer">Abrir conversa</a></Button> : null;
  if (tipo === 'abrir') return Array.isArray(v) ? <Button asChild size="sm"><a href={String(v[1])}>{String(v[0])}</a></Button> : null;
  if (v === null || v === undefined || v === '') return <span className="text-muted-foreground">sem dado</span>;
  if (tipo === 'selo' && Array.isArray(v)) return <Badge variant={v[1] as Tom} dot>{String(v[0])}</Badge>;
  if (tipo === 'data') return String(v).slice(0, 10).split('-').reverse().join('/');
  if (!NUMERICA.includes(tipo)) return String(v);
  // Custo pequeno precisa das quatro casas (0,0812 por ilhós); a partir de cem, os centavos bastam.
  const casas = tipo === 'qtd' ? 4 : tipo === 'pct' ? 1 : tipo === 'custo' && Math.abs(Number(v)) < 100 ? 4 : 2;
  const n = Number(Number(v).toFixed(casas)) || 0; // sem "-0%"
  if (tipo === 'qtd') return n.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
  if (tipo === 'pct') return `${n.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
  return n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: casas });
}

const vazio = (campos: Campo[], ja: Valores = {}): Valores => Object.fromEntries(campos.map((c) => [c.chave, ja[c.chave] ?? c.inicial ?? (c.tipo === 'itens' ? [] : c.tipo === 'sim' ? false : null)]));

/** O que vai ao servidor: produto, fornecedor e cliente guardam o nome na tela e mandam só o número. */
const limpar = (campos: Campo[], v: Valores): Valores => Object.fromEntries(campos.map((c) => {
  const x = v[c.chave];
  if (c.tipo === 'itens') return [c.chave, (x as Valores[]).map((i) => limpar(c.campos ?? [], i))];
  return [c.chave, ['produto', 'fornecedor', 'cliente'].includes(c.tipo) ? ((x as Escolhido | null)?.id ?? null) : x];
}));

function EntradaDoCampo({ campo, id, valor, onChange }: { campo: Campo; id: string; valor: unknown; onChange: (v: unknown) => void }) {
  switch (campo.tipo) {
    case 'numero':
    case 'dinheiro':
      return <NumericInputPtBR id={id} value={Number(valor ?? 0)} precision={campo.tipo === 'dinheiro' ? 2 : casasDe(Number(valor ?? 0))} onChange={onChange} />;
    case 'escolha':
    case 'local':
      return (
        <Select value={valor === null ? '' : String(valor)} onValueChange={onChange}>
          <SelectTrigger id={id} className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
          <SelectContent>{(campo.opcoes ?? []).map((o) => <SelectItem key={o.valor} value={o.valor}>{o.texto}</SelectItem>)}</SelectContent>
        </Select>
      );
    case 'produto': {
      const p = valor as Escolhido | null;
      if (campo.fixo && p) return <p id={id} className="py-1.5 text-sm font-medium">{p.label}</p>;
      return p ? (
        <Button type="button" variant="outline" className="w-full justify-between" aria-label={`Trocar ${p.label}`} onClick={() => onChange(null)}>
          {p.label} <X className="h-4 w-4" />
        </Button>
      ) : <EscolherVariacao rotulo="Buscar produto" onEscolher={(v) => onChange({ id: v.variation_id, label: v.nome })} />;
    }
    case 'fornecedor':
      return <SupplierCombobox value={valor as Escolhido | null} onChange={onChange} />;
    case 'cliente':
      return <EscolherClienteDoCadastro id={id} valor={valor as Escolhido | null} onChange={onChange} />;
    case 'area':
      return <Textarea id={id} rows={4} value={String(valor ?? '')} onChange={(e) => onChange(e.target.value)} />;
    default:
      return <Input id={id} type={campo.tipo === 'data' ? 'date' : campo.tipo === 'hora' ? 'time' : 'text'} value={String(valor ?? '')} onChange={(e) => onChange(e.target.value)} />;
  }
}

function Itens({ campo, valor, onChange }: { campo: Campo; valor: Valores[]; onChange: (v: Valores[]) => void }) {
  const campos = campo.campos ?? [];
  return (
    <Stack gap={2}>
      {valor.map((item, n) => (
        <div key={n} className="rounded-md border border-border p-3">
          <Campos apertado campos={campos} valores={item} prefixo={`${campo.chave}-${n}`} onChange={(v) => onChange(valor.map((x, i) => (i === n ? v : x)))} />
          {!campo.fixo && <Button type="button" size="sm" variant="ghost" className="mt-1" onClick={() => onChange(valor.filter((_, i) => i !== n))}>Tirar este item</Button>}
        </div>
      ))}
      {!campo.fixo && <Inline><Button type="button" size="sm" variant="outline" onClick={() => onChange([...valor, vazio(campos)])}><Plus className="mr-1 h-4 w-4" /> Item</Button></Inline>}
    </Stack>
  );
}

function Campos({ campos, valores, prefixo, apertado, onChange }: { campos: Campo[]; valores: Valores; prefixo: string; apertado?: boolean; onChange: (v: Valores) => void }) {
  return (
    <Grid {...(apertado ? { fit: 'xs' as const } : { min: 'sm' as const })} gap={3}>
      {campos.map((c) => {
        const id = `${prefixo}-${c.chave}`;
        const largo = ['itens', 'area', 'produto', 'fornecedor', 'cliente'].includes(c.tipo);
        const muda = (v: unknown) => onChange({ ...valores, [c.chave]: v });
        if (c.fixo && c.tipo === 'texto') return <p key={c.chave} className="col-span-full text-sm font-medium">{String(valores[c.chave] ?? '')}</p>;
        if (c.tipo === 'sim') {
          return (
            <Inline key={c.chave} gap={2}>
              <Switch id={id} checked={valores[c.chave] === true} onCheckedChange={muda} />
              <Label htmlFor={id}>{c.rotulo}</Label>
            </Inline>
          );
        }
        return (
          <div key={c.chave} className={largo ? 'col-span-full' : undefined}>
            <Label htmlFor={id}>{c.rotulo}{c.livre || c.fixo ? '' : ' *'}</Label>
            <div className="mt-1">
              {c.tipo === 'itens' ? <Itens campo={c} valor={valores[c.chave] as Valores[]} onChange={muda} /> : <EntradaDoCampo campo={c} id={id} valor={valores[c.chave]} onChange={muda} />}
            </div>
            {c.ajuda && <p className="mt-1 text-xs text-muted-foreground">{c.ajuda}</p>}
          </div>
        );
      })}
    </Grid>
  );
}

function Janela({ titulo, confirma, botao, campos, valores, url, onFechar }: {
  titulo: string; confirma?: string; botao: string; campos: Campo[]; valores?: Valores; url: string; onFechar: () => void;
}) {
  const [v, setV] = useState<Valores>(() => vazio(campos, valores));
  const [erro, setErro] = useState<string | null>(null);
  const [indo, setIndo] = useState(false);

  const gravar = async () => {
    setIndo(true);
    setErro(null);
    try {
      const { mensagem } = await pedir<{ mensagem: string }>(url, limpar(campos, v));
      toast.success(mensagem);
      onFechar();
      router.reload();
    } catch (e) {
      setErro((e as Error).message);
      setIndo(false);
    }
  };

  return (
    <Dialog open onOpenChange={(aberta) => { if (!aberta) onFechar(); }}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <form onSubmit={(e) => { e.preventDefault(); void gravar(); }}>
          <DialogHeader>
            <DialogTitle>{titulo}</DialogTitle>
            <DialogDescription>{confirma ?? 'O campo com * é obrigatório.'}</DialogDescription>
          </DialogHeader>
          <div className="py-4"><Campos campos={campos} valores={v} prefixo="campo" onChange={setV} /></div>
          <FieldError className="mb-3">{erro}</FieldError>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={onFechar}>Voltar</Button>
            <Button type="submit" disabled={indo}>{botao}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

export function Painel({ grupo, assuntos, assunto, busca, filtros = [], colunas, linhas, total, numeros, campos, acoes }: PainelPageProps) {
  const base = `/suprimentos/${grupo.chave}/${assunto.chave}`;
  const [texto, setTexto] = useState(busca);
  const [datas, setDatas] = useState<Record<string, string>>(() => Object.fromEntries(filtros.map((f) => [f.chave, f.valor])));
  const [nova, setNova] = useState(false);
  const [agindo, setAgindo] = useState<{ linha: Linha; nome: string } | null>(null);
  const acao = agindo ? acoes[agindo.nome] : undefined;
  const temAcoes = linhas.some((l) => l.acoes.length > 0);
  const botoes = (l: Linha) => l.acoes.map((nome) => <Button key={nome} type="button" size="sm" variant="outline" onClick={() => setAgindo({ linha: l, nome })}>{acoes[nome]?.rotulo}</Button>);
  const planilha = `${base}?${new URLSearchParams({ ...(busca ? { busca } : {}), ...Object.fromEntries(filtros.map((f) => [f.chave, f.valor])), planilha: '1' })}`;

  const buscar = () => {
    const q = new URLSearchParams({ ...(texto.trim() ? { busca: texto.trim() } : {}), ...datas }).toString();
    router.visit(q ? `${base}?${q}` : base);
  };

  return (
    <div>
      <PageHeader
        leading={<Icon name="clipboard-list" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title={grupo.titulo}
        subtitle={assunto.explica}
        actions={campos.length > 0 ? (
          <Button type="button" size="sm" onClick={() => setNova(true)}><Plus className="mr-1 h-4 w-4" /> {assunto.botao}</Button>
        ) : undefined}
      />
      <Stack className="px-6 pb-8 pt-4">
        {assuntos.length > 1 && (
          <Inline asChild wrap gap={1}>
            <nav aria-label={grupo.titulo}>
              {assuntos.map((a) => (
                <Button key={a.chave} type="button" size="sm" variant={a.chave === assunto.chave ? 'secondary' : 'ghost'} aria-current={a.chave === assunto.chave ? 'page' : undefined}
                  onClick={() => router.visit(`/suprimentos/${grupo.chave}/${a.chave}`)}>{a.titulo}</Button>
              ))}
            </nav>
          </Inline>
        )}

        {numeros.length > 0 && (
          <Grid fit="xs" gap={3}>
            {numeros.map((n) => (
              <Card key={n.rotulo} className="gap-0 py-3">
                <CardContent className="px-3">
                  <p className="text-xs text-muted-foreground">{n.rotulo}</p>
                  <p className="text-xl font-semibold tabular-nums">{mostrar(n.valor, n.tipo)}</p>
                  {n.nota && <p className="text-xs text-muted-foreground">{n.nota}</p>}
                </CardContent>
              </Card>
            ))}
          </Grid>
        )}

        <Inline asChild wrap gap={2}>
          <form onSubmit={(e) => { e.preventDefault(); buscar(); }}>
            {filtros.map((f) => (
              <Inline key={f.chave} gap={2}>
                <Label htmlFor={`filtro-${f.chave}`}>{f.rotulo}</Label>
                <Input id={`filtro-${f.chave}`} type="date" required value={datas[f.chave] ?? ''} onChange={(e) => setDatas((d) => ({ ...d, [f.chave]: e.target.value }))} />
              </Inline>
            ))}
            <div className="w-64"><Input value={texto} onChange={(e) => setTexto(e.target.value)} placeholder="Buscar na lista" aria-label="Buscar na lista" /></div>
            <Button type="submit" variant="outline">Buscar</Button>
            <Button asChild variant="ghost"><a href={planilha}><Download className="mr-1 h-4 w-4" /> Planilha</a></Button>
          </form>
        </Inline>

        <Card className="py-0" data-contract="suprimentos-lista">
          <CardContent className="overflow-x-auto rounded-[inherit] p-0">
            {linhas.length === 0 ? (
              <p className="py-10 text-center text-sm text-muted-foreground">{busca ? 'Nada com essa busca.' : 'Nada por aqui ainda.'}</p>
            ) : (
              <>
              {/* No celular cada linha vira um bloco: a tabela esconderia os números atrás da rolagem. */}
              <ul className="divide-y divide-border md:hidden">
                {linhas.map((l) => (
                  <li key={l.id} className="px-4 py-3 text-sm">
                    <Inline justify="between" align="start" gap={2}>
                      <span className="font-medium">{mostrar(l.celulas[colunas[0]!.chave], colunas[0]!.tipo)}</span>
                      {colunas.filter((c) => c.tipo === 'selo').map((c) => <span key={c.chave} className="shrink-0">{mostrar(l.celulas[c.chave], c.tipo)}</span>)}
                    </Inline>
                    <Grid fit="xs" gap={2} className="mt-2">
                      {colunas.slice(1).filter((c) => c.tipo !== 'selo').map((c) => (
                        <div key={c.chave}>
                          <p className="text-xs text-muted-foreground">{c.rotulo}</p>
                          <p className="tabular-nums">{mostrar(l.celulas[c.chave], c.tipo)}</p>
                        </div>
                      ))}
                    </Grid>
                    {l.acoes.length > 0 && <Inline gap={2} className="mt-3">{botoes(l)}</Inline>}
                  </li>
                ))}
              </ul>
              <table className="hidden w-full text-sm md:table">
                <thead>
                  <tr className="border-b border-border text-xs text-muted-foreground">
                    {colunas.map((c) => <th key={c.chave} className={`whitespace-nowrap px-4 py-2 font-medium ${NUMERICA.includes(c.tipo) ? 'text-right' : 'text-left'}`}>{c.rotulo}</th>)}
                    {temAcoes && <th className="sticky right-0 bg-card px-4 py-2"><span className="sr-only">Ações</span></th>}
                  </tr>
                </thead>
                <tbody>
                  {linhas.map((l) => (
                    <tr key={l.id} className="border-b border-border last:border-0">
                      {colunas.map((c) => (
                        <td key={c.chave} className={`px-4 py-2.5 ${NUMERICA.includes(c.tipo) ? 'whitespace-nowrap text-right tabular-nums' : c.tipo === 'texto' ? 'min-w-28' : 'whitespace-nowrap'}`}>{mostrar(l.celulas[c.chave], c.tipo)}</td>
                      ))}
                      {temAcoes && (
                        <td className="sticky right-0 bg-card px-4 py-1.5">
                          <Inline justify="end" gap={1}>{botoes(l)}</Inline>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
              </>
            )}
            {total > linhas.length && <p className="px-4 py-3 text-sm text-muted-foreground">Mostrando {linhas.length} de {total.toLocaleString('pt-BR')}. A busca e a planilha alcançam todas.</p>}
          </CardContent>
        </Card>
      </Stack>

      {nova && <Janela titulo={assunto.botao} botao="Gravar" campos={campos} url={base} onFechar={() => setNova(false)} />}
      {agindo && acao && (
        <Janela titulo={acao.rotulo} confirma={acao.confirma} botao={acao.rotulo} campos={acao.campos} valores={agindo.linha.valores[agindo.nome]}
          url={`${base}/${agindo.linha.id}/${agindo.nome}`} onFechar={() => setAgindo(null)} />
      )}
    </div>
  );
}

Painel.layout = (page: ReactNode) => <AppShellV2 title="Suprimentos">{page}</AppShellV2>;

export default Painel;
