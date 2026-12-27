// Contratos da mensalidade — o que vem aí, quem deve, os números, a conferência e as funções (US-RB-072).
// Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Sem protótipo no Cowork: usa as peças das telas irmãs (Faturas e Planos) e os componentes do DS.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Segmented } from '@/Components/ui/segmented';
import { Switch } from '@/Components/ui/switch';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import AcaoDoContratoDialog from '../_components/AcaoDoContratoDialog';
import RecurringBillingSubNav from '../_components/RecurringBillingSubNav';
import { chamar, dia, mesAno, centavosEmReais, type Acao } from '../_components/contrato';

type Aba = 'agenda' | 'atrasados' | 'numeros' | 'conferencia' | 'funcoes';

interface LinhaDaAgenda { id: number; cliente: string; em: string; centavos: number }
interface Agenda {
  reajustes: Array<LinhaDaAgenda & { indice: string | null; percentual: number | null; periodo: [string, string] | null; motivo: string | null; sugerido: number | null }>;
  terminando: Array<LinhaDaAgenda & { renovacao: string | null }>;
  testes: LinhaDaAgenda[];
  cancelamentos: Array<LinhaDaAgenda & { motivo: string | null }>;
  licencas: Array<{ contato: number; cliente: string; contratadas: number; em_uso: number }>;
  risco: Array<{ id: number; cliente: string; motivos: string[]; centavos: number }>;
  lotes: LoteDeReajuste[];
  indice_ate?: string | null;
}
interface LoteDeReajuste { lote: string; quando: string; quem: string | null; quem_id: number; aprovou: string | null; contratos: number; antes: number; depois: number; situacao: 'aguarda' | 'aplicado' | 'recusado' | 'desfeito' }
interface Devedor { contato: number; cliente: string; desde: string; dias: number; faixa: string; centavos: number; encargos: number; faturas: Array<{ id: number; numero: string; vencimento: string; centavos: number }> }
interface Atrasados {
  faixas: Record<string, { clientes: number; centavos: number }>;
  clientes: Devedor[];
  bloqueio: Array<{ contato: number; situacao: string; bloqueia_em: string | null }>;
  protesto: Array<{ contato: number; falta: string[] }>;
}
interface Numeros {
  previsao: Record<string, { contratado: number; suposto: number }>;
  medias: { clientes: number; por_cliente: number | null; meses_de_quem_esta: number | null; meses_de_quem_saiu: number | null };
  permanencia: Array<{ mes: string; entraram: number; ficaram: number[] }>;
  contas: Array<{ id: number; nome: string }>;
  motivos: Array<{ motivo: string; quantidade: number; centavos: number }>;
  movimento: { clientes_inicio: number; clientes_sairam: number; perda_clientes: number | null; perda_receita: number | null; inicio: number; nova: number; volta: number; ampliada: number; reduzida: number; perdida: number; fim: number } | null;
  entrada: Array<{ mes: string; entraram: number; seguem: number; recebido: number; por_cliente: number }>;
  competencia: Record<string, number>;
  comissoes: Record<'vendedores' | 'revendas', Array<{ id: number; nome: string; faturas: number; base: number; centavos: number; contratos?: number; por_mes?: number; lista?: ClienteDaRevenda[] }>>;
}
interface ClienteDaRevenda { id: number; cliente: string; situacao: string; por_mes: number; repasse: number | null }
interface ContratoParado { id: number; cliente: string; atrasados: string[]; volta_em: string }
interface Conferencia {
  contrato_parado?: ContratoParado[];
  contrato_sem_fatura: Array<{ id: number; cliente: string; desde: string | null }>;
  fatura_sem_conta: Array<{ id: number; cliente: string; numero: string }>;
  paga_sem_nota: Array<{ id: number; cliente: string; numero: string }>;
  fatura_do_acordo_viva?: Array<{ id: number; cliente: string; numero: string; paga: boolean }>;
}
interface Funcoes { lista: Array<{ nome: string; texto: string; ligada: boolean }>; parametros: Record<string, number> }

interface CupomCriado { id: number; codigo: string; percentual: number | null; centavos: number | null; vezes: number | null; usados: number; limite: number | null; valido_ate: string | null; vale: boolean }

interface Props {
  aba: Aba;
  podeLigar: boolean;
  podeMexer: boolean;
  podeReajustar: boolean;
  eu: number;
  funcoes: Funcoes;
  agenda?: Agenda;
  atrasados?: Atrasados;
  numeros?: Numeros;
  cupons?: CupomCriado[];
  conferencia?: Conferencia;
}

const PARAMETROS: Record<string, string> = {
  dias_para_bloquear: 'Dias de atraso até bloquear',
  dias_de_confianca: 'Dias do desbloqueio de confiança',
  multa_percentual: 'Multa por atraso, em %',
  juros_ao_mes: 'Juros ao mês, em %',
  dias_para_quebrar_acordo: 'Dias de atraso até quebrar o acordo',
  desconto_sem_aprovacao: 'Desconto sem segunda aprovação, até %',
  avisar_dias_antes: 'Avisar com quantos dias de antecedência',
};
const SITUACAO: Record<string, string> = {
  bloqueado: 'bloqueado', vai_bloquear: 'bloqueia', confianca: 'liberado por confiança', bloqueado_a_mao: 'bloqueado à mão', sem_empresa: 'sem empresa com esse CNPJ',
};

function Bloco({ titulo, vazio, children }: { titulo: string; vazio?: string | false; children: ReactNode }) {
  return (
    <section className="rounded-lg bg-card p-4 shadow-sm ring-1 ring-border" aria-label={titulo}>
      <h2 className="mb-3 text-sm font-semibold text-foreground">{titulo}</h2>
      {vazio ? <p className="text-sm text-muted-foreground">{vazio}</p> : children}
    </section>
  );
}

function Tabela({ colunas, linhas }: { colunas: string[]; linhas: Array<{ chave: string | number; celulas: ReactNode[] }> }) {
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead>
          <tr className="border-b border-border text-left text-xs text-muted-foreground">
            {colunas.map((c, i) => <th key={`${i}-${c}`} scope="col" className={`py-2 pr-3 font-medium ${i > 0 ? 'whitespace-nowrap' : ''}`}>{c}</th>)}
          </tr>
        </thead>
        <tbody>
          {linhas.map((l) => (
            <tr key={l.chave} className="border-b border-border/60 last:border-0">
              {l.celulas.map((c, i) => <td key={i} className="py-2 pr-3 align-top text-foreground">{c}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

const Contrato = ({ id, children }: { id: number; children: ReactNode }) => (
  <Link href={`/recurring-billing?q=${encodeURIComponent(String(children))}`} className="text-primary underline" title={`Contrato ${id}`}>{children}</Link>
);
const Num = ({ children }: { children: ReactNode }) => <span className="whitespace-nowrap font-mono tabular-nums">{children}</span>;

const pct = (n: number) => `${n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`;
const DO_LOTE = { aguarda: 'espera aprovação', aplicado: 'valendo', recusado: 'recusado', desfeito: 'desfeito' } as const;
interface LinhaDoReajuste { id: number; percentual: number | null; do_indice: number | null; antes: number; depois: number; motivo: string | null }

/** Reajuste pelo índice de cada contrato: escolhe, vê antes e depois, confirma. A soma vista vai junto e o servidor confere. */
function Reajustes({ linhas, lotes, ligado, eu, indiceAte }: { linhas: Agenda['reajustes']; lotes: LoteDeReajuste[]; ligado: boolean; eu: number; indiceAte?: string | null }) {
  const [ids, setIds] = useState<number[]>(linhas.filter((l) => l.motivo === null).map((l) => l.id));
  const [baixar, setBaixar] = useState(false);
  const [previa, setPrevia] = useState<LinhaDoReajuste[] | null>(null);
  const [busy, setBusy] = useState(false);
  const mudar = (f: () => void) => { f(); setPrevia(null); };
  const vao = (previa ?? []).filter((l) => l.motivo === null);
  const soma = (campo: 'antes' | 'depois') => vao.reduce((t, l) => t + l[campo], 0);
  const nome = new Map(linhas.map((l) => [l.id, l.cliente]));

  async function enviar(caminho: string, corpo: Record<string, unknown>) {
    setBusy(true);
    const r = await chamar<{ linhas?: LinhaDoReajuste[] }>(caminho, corpo);
    setBusy(false);
    if (!r.ok) { toast.error(r.msg); return; }
    if (r.dados?.linhas) { setPrevia(r.dados.linhas); return; }
    toast.success(r.dados?.msg ?? 'Feito.');
    setPrevia(null);
    router.reload({ only: ['agenda'] });
  }

  return (
    <>
      {linhas.length > 0 && (
        <Bloco titulo="Reajustes chegando">
          <Tabela colunas={[...(ligado ? ['Reajustar'] : []), 'Cliente', 'Data', 'Hoje', 'Reajuste', 'Fica']} linhas={linhas.map((r) => ({ chave: r.id, celulas: [
            ...(ligado ? [<Checkbox key="x" aria-label={`Reajustar ${r.cliente}`} checked={ids.includes(r.id)} onCheckedChange={(c) => mudar(() => setIds(c === true ? [...ids, r.id] : ids.filter((i) => i !== r.id)))} />] : []),
            <Contrato key="c" id={r.id}>{r.cliente}</Contrato>, dia(r.em), <Num key="h">{centavosEmReais(r.centavos)}</Num>,
            <span key="i">{r.percentual !== null && <>{pct(r.percentual)}{r.periodo && ` de ${mesAno(r.periodo[0])} a ${mesAno(r.periodo[1])}`}{r.motivo && ', '}</>}{r.motivo}</span>,
            <Num key="f">{r.sugerido === null ? '' : centavosEmReais(r.sugerido)}</Num>] }))} />
          {ligado && (
            <Stack gap={3} className="mt-3">
              <Inline gap={2}>
                <Checkbox id="rj-baixar" checked={baixar} onCheckedChange={(c) => mudar(() => setBaixar(c === true))} />
                <Label htmlFor="rj-baixar" className="text-sm font-normal">Baixar o valor de quem tem índice negativo</Label>
              </Inline>
              {previa && (
                <div role="status" className="rounded-md bg-muted px-3 py-2 text-sm">
                  <p>{vao.length} {vao.length === 1 ? 'contrato passa' : 'contratos passam'} de {centavosEmReais(soma('antes'))} para {centavosEmReais(soma('depois'))}. As faturas que já saíram não mudam.</p>
                  <ul className="mt-1">
                    {previa.map((l) => <li key={l.id}>{nome.get(l.id)}: {l.motivo ?? `${centavosEmReais(l.antes)} para ${centavosEmReais(l.depois)}, ${pct(l.percentual!)}${l.percentual! < l.do_indice! ? ' (teto)' : ''}`}</li>)}
                  </ul>
                </div>
              )}
              <Inline gap={2}>
                <Button size="sm" disabled={busy || ids.length === 0 || (previa !== null && vao.length === 0)}
                  onClick={() => void enviar('contratos/reajuste', { contratos: ids, baixar, ...(previa ? { soma: soma('depois') } : {}) })}>
                  {busy ? 'Aguarde…' : previa ? 'Reajustar' : 'Ver antes e depois'}
                </Button>
                {previa && <Button size="sm" variant="ghost" onClick={() => setPrevia(null)}>Voltar</Button>}
              </Inline>
              <Inline gap={2} className="flex-wrap">
                <span className="text-xs text-muted-foreground">{indiceAte ? `IPCA e IGP-M guardados até ${mesAno(indiceAte)}. Atualiza sozinho todo mês.` : 'IPCA e IGP-M ainda não foram buscados.'}</span>
                <Button size="sm" variant="ghost" disabled={busy} onClick={() => void enviar('contratos/indices', {})}>Buscar índices agora</Button>
              </Inline>
            </Stack>
          )}
        </Bloco>
      )}
      {lotes.length > 0 && (
        <Bloco titulo="Reajustes feitos">
          <Tabela colunas={['Quando', 'Quem', 'Contratos', 'De', 'Para', 'Situação', '']} linhas={lotes.map((l) => ({ chave: l.lote, celulas: [
            dia(l.quando), `${l.quem ?? 'sistema'}${l.aprovou ? `, ${l.situacao === 'recusado' ? 'recusado' : 'aprovado'} por ${l.aprovou}` : ''}`, l.contratos, <Num key="a">{centavosEmReais(l.antes)}</Num>, <Num key="d">{centavosEmReais(l.depois)}</Num>, DO_LOTE[l.situacao],
            <Inline key="b" gap={2}>
              {l.situacao === 'aguarda' && l.quem_id !== eu && <Button size="sm" variant="outline" disabled={busy} onClick={() => void enviar(`contratos/reajuste/${l.lote}/aprovar`, {})}>Aprovar</Button>}
              {l.situacao === 'aguarda' && <Button size="sm" variant="ghost" disabled={busy} onClick={() => void enviar(`contratos/reajuste/${l.lote}/recusar`, {})}>Recusar</Button>}
              {l.situacao === 'aplicado' && <Button size="sm" variant="ghost" disabled={busy} onClick={() => void enviar(`contratos/reajuste/${l.lote}/desfazer`, {})}>Desfazer</Button>}
            </Inline>] }))} />
        </Bloco>
      )}
    </>
  );
}

function AbaAgenda({ a, reajustar, eu, ia }: { a: Agenda; reajustar: boolean; eu: number; ia: boolean }) {
  const nada = Object.values(a).every((l) => !Array.isArray(l) || l.length === 0);
  if (nada) return <EmptyState title="Nada vencendo por agora" description="Reajuste, fim de contrato, teste grátis e cancelamento marcado aparecem aqui antes da data." />;
  return (
    <Stack gap={4}>
      <Reajustes key={a.reajustes.map((r) => r.id).join()} linhas={a.reajustes} lotes={reajustar ? a.lotes : []} ligado={reajustar} eu={eu} indiceAte={a.indice_ate} />
      {a.terminando.length > 0 && (
        <Bloco titulo="Contratos terminando">
          <Tabela colunas={['Cliente', 'Vai até', 'Mensalidade', 'No fim']} linhas={a.terminando.map((r) => ({ chave: r.id, celulas: [<Contrato key="c" id={r.id}>{r.cliente}</Contrato>, dia(r.em), <Num key="m">{centavosEmReais(r.centavos)}</Num>,
            r.renovacao === 'automatica' ? 'renova sozinho' : r.renovacao === 'encerra' ? 'para de cobrar' : 'sem renovação definida'] }))} />
        </Bloco>
      )}
      {a.testes.length > 0 && (
        <Bloco titulo="Testes grátis acabando">
          <Tabela colunas={['Cliente', 'Acaba em', 'Depois paga']} linhas={a.testes.map((r) => ({ chave: r.id, celulas: [<Contrato key="c" id={r.id}>{r.cliente}</Contrato>, dia(r.em), <Num key="m">{centavosEmReais(r.centavos)}</Num>] }))} />
        </Bloco>
      )}
      {a.cancelamentos.length > 0 && (
        <Bloco titulo="Cancelamentos marcados">
          <Tabela colunas={['Cliente', 'Sai em', 'Mensalidade', 'Motivo']} linhas={a.cancelamentos.map((r) => ({ chave: r.id, celulas: [<Contrato key="c" id={r.id}>{r.cliente}</Contrato>, dia(r.em), <Num key="m">{centavosEmReais(r.centavos)}</Num>, r.motivo ?? ''] }))} />
        </Bloco>
      )}
      {a.risco.length > 0 && <Risco linhas={a.risco} ia={ia} />}
      {a.licencas.length > 0 && (
        <Bloco titulo="Usam mais licenças do que contrataram">
          <Tabela colunas={['Cliente', 'Contratou', 'Usa']} linhas={a.licencas.map((r) => ({ chave: r.contato, celulas: [r.cliente, r.contratadas, r.em_uso] }))} />
        </Bloco>
      )}
    </Stack>
  );
}

const ACORDO: Acao = {
  chave: 'acordo', titulo: 'Fazer acordo', confirmar: 'Fechar acordo', previa: true, texto: 'As faturas escolhidas são canceladas e viram parcelas novas.', campos: [],
};

/** O acordo tem prévia própria (parcelas), por isso não passa pelo AcaoDoContratoDialog genérico. */
function Acordo({ d, onFeito, onClose }: { d: Devedor; onFeito: () => void; onClose: () => void }) {
  const [ids, setIds] = useState<number[]>(d.faturas.map((f) => f.id));
  const [parcelas, setParcelas] = useState('3');
  const [primeira, setPrimeira] = useState('');
  const [desconto, setDesconto] = useState('');
  const [previa, setPrevia] = useState<{ divida: number; encargos: number; desconto: number; total: number; parcelas: Array<{ vencimento: string; centavos: number }> } | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const mudar = (f: () => void) => { f(); setPrevia(null); };

  async function enviar() {
    setBusy(true);
    setErro(null);
    const corpo = { faturas: ids, parcelas: Number(parcelas), primeira, desconto: Number(desconto.replace(',', '.')) || 0 };
    const r = await chamar<{ acordo?: NonNullable<typeof previa> }>('contratos/acordo', previa ? corpo : { ...corpo, simular: true });
    setBusy(false);
    if (!r.ok) setErro(r.msg);
    else if (!previa) setPrevia(r.dados?.acordo ?? null);
    else { toast.success(r.dados?.msg ?? 'Acordo fechado.'); onFeito(); }
  }

  return (
    <form aria-label={`Acordo com ${d.cliente}`} className="mt-2 rounded-md border border-border p-3" onSubmit={(e) => { e.preventDefault(); void enviar(); }}>
      <Stack gap={3}>
        <p className="text-sm text-muted-foreground">{ACORDO.texto}</p>
        <Stack gap={1}>
          {d.faturas.map((f) => (
            <Inline key={f.id} gap={2}>
              <Checkbox id={`ac-${f.id}`} checked={ids.includes(f.id)} onCheckedChange={(c) => mudar(() => setIds(c === true ? [...ids, f.id] : ids.filter((i) => i !== f.id)))} />
              <Label htmlFor={`ac-${f.id}`} className="text-sm font-normal">{f.numero}, venceu em {dia(f.vencimento)}, {centavosEmReais(f.centavos)}</Label>
            </Inline>
          ))}
        </Stack>
        <Grid cols={3} gap={3}>
          <div><Label htmlFor="ac-n" className="text-xs">Parcelas</Label><Input id="ac-n" inputMode="numeric" value={parcelas} onChange={(e) => mudar(() => setParcelas(e.target.value.replace(/\D/g, '')))} /></div>
          <div><Label htmlFor="ac-d" className="text-xs">Primeira em</Label><Input id="ac-d" type="date" value={primeira} onChange={(e) => mudar(() => setPrimeira(e.target.value))} /></div>
          <div><Label htmlFor="ac-p" className="text-xs">Desconto, em %</Label><Input id="ac-p" inputMode="decimal" value={desconto} onChange={(e) => mudar(() => setDesconto(e.target.value))} /></div>
        </Grid>
        {previa && (
          <div role="status" className="rounded-md bg-muted px-3 py-2 text-sm">
            <p>Dívida de {centavosEmReais(previa.divida)}{previa.encargos > 0 ? `, mais ${centavosEmReais(previa.encargos)} de multa e juros` : ''}{previa.desconto > 0 ? `, menos ${centavosEmReais(previa.desconto)}` : ''}: {centavosEmReais(previa.total)}.</p>
            <ul className="mt-1">{previa.parcelas.map((p) => <li key={p.vencimento}>{dia(p.vencimento)}: {centavosEmReais(p.centavos)}</li>)}</ul>
          </div>
        )}
        {erro && <p role="alert" className="text-sm text-destructive-fg">{erro}</p>}
        <Inline gap={2}>
          <Button type="submit" size="sm" disabled={busy || ids.length === 0 || !primeira || !parcelas}>{busy ? 'Aguarde…' : previa ? ACORDO.confirmar : 'Ver parcelas'}</Button>
          <Button type="button" size="sm" variant="ghost" disabled={busy} onClick={onClose}>Voltar</Button>
        </Inline>
      </Stack>
    </form>
  );
}

function AbaAtrasados({ a, ligadas, podeMexer }: { a: Atrasados; ligadas: Record<string, boolean>; podeMexer: boolean }) {
  const [acordo, setAcordo] = useState<number | null>(null);
  const recarregar = () => { setAcordo(null); router.reload({ only: ['atrasados'] }); };
  const bloqueio = new Map(a.bloqueio.map((b) => [b.contato, b]));
  const protesto = new Map(a.protesto.map((p) => [p.contato, p]));

  const [aviso, setAviso] = useState<string | null>(null);

  async function liberar(como: 'confiar' | 'desbloquear', contato: number) {
    const r = await chamar<{ texto?: string }>(`contratos/${como}/${contato}`, {});
    if (r.ok) { toast.success(r.dados?.msg ?? 'Liberado.'); setAviso(r.dados?.texto ?? null); recarregar(); } else toast.error(r.msg);
  }

  if (a.clientes.length === 0) return <EmptyState title="Ninguém em atraso" description="Fatura vencida e não paga aparece aqui, da mais antiga para a mais nova." variant="success" />;
  return (
    <Stack gap={4}>
      {aviso && (
        <div role="status" className="rounded-md bg-muted p-3 text-sm text-foreground">
          <p>Aviso pronto para mandar ao cliente. Nada foi enviado.</p>
          <p className="mt-1 text-muted-foreground">{aviso}</p>
          <Inline gap={2} className="mt-2">
            <Button size="sm" onClick={() => void navigator.clipboard.writeText(aviso).then(() => toast.success('Aviso copiado.'), () => toast.error('Não foi possível copiar. Selecione e copie à mão.'))}>Copiar</Button>
            <Button size="sm" variant="ghost" onClick={() => setAviso(null)}>Fechar</Button>
          </Inline>
        </div>
      )}
      <Grid gap={3} className="grid-cols-2 md:grid-cols-4">
        {Object.entries(a.faixas).map(([faixa, f]) => (
          <div key={faixa} className="rounded-lg bg-card p-4 shadow-sm ring-1 ring-border">
            <div className="text-xs text-muted-foreground">{faixa} dias</div>
            <div className="mt-1 text-lg font-semibold tabular-nums text-foreground">{centavosEmReais(f.centavos)}</div>
            <div className="text-xs text-muted-foreground">{f.clientes} {f.clientes === 1 ? 'cliente' : 'clientes'}</div>
          </div>
        ))}
      </Grid>
      <Bloco titulo="Quem deve">
        <ul className="divide-y divide-border">
          {a.clientes.map((c) => {
            const b = bloqueio.get(c.contato);
            const p = protesto.get(c.contato);
            return (
              <li key={c.contato} className="py-3">
                <Inline gap={3} className="flex-wrap justify-between">
                  <div>
                    <div className="text-sm font-medium text-foreground">{c.cliente}</div>
                    <div className="text-xs text-muted-foreground">
                      {c.faturas.length} {c.faturas.length === 1 ? 'fatura' : 'faturas'}, desde {dia(c.desde)}, {c.dias} {c.dias === 1 ? 'dia' : 'dias'}
                      {b && ` · ${SITUACAO[b.situacao] ?? b.situacao}${b.situacao === 'vai_bloquear' && b.bloqueia_em ? ` em ${dia(b.bloqueia_em)}` : ''}`}
                      {p && (p.falta.length === 0 ? ' · cadastro pronto para protesto' : ` · para protesto falta ${p.falta.join(', ')}`)}
                    </div>
                  </div>
                  <Inline gap={2}>
                    <div className="text-right">
                      <Num>{centavosEmReais(c.centavos)}</Num>
                      {c.encargos > 0 && <div className="text-xs text-muted-foreground">com multa e juros, {centavosEmReais(c.centavos + c.encargos)}</div>}
                    </div>
                    {podeMexer && b?.situacao === 'bloqueado' && <Button size="sm" variant="outline" onClick={() => void liberar('confiar', c.contato)}>Liberar por confiança</Button>}
                    {podeMexer && b?.situacao === 'bloqueado' && <Button size="sm" variant="ghost" onClick={() => void liberar('desbloquear', c.contato)}>Foi engano</Button>}
                    {podeMexer && ligadas.acordo && acordo !== c.contato && <Button size="sm" variant="outline" onClick={() => setAcordo(c.contato)}>Fazer acordo</Button>}
                  </Inline>
                </Inline>
                {acordo === c.contato && <Acordo d={c} onFeito={recarregar} onClose={() => setAcordo(null)} />}
              </li>
            );
          })}
        </ul>
      </Bloco>
    </Stack>
  );
}

function Barras({ dados }: { dados: Record<string, number> }) {
  const max = Math.max(1, ...Object.values(dados));
  return (
    <ul className="space-y-1.5 text-xs">
      {Object.entries(dados).map(([m, v]) => (
        <Inline asChild key={m} gap={2}><li>
          <span className="w-14 text-muted-foreground">{mesAno(m)}</span>
          <span className="h-3 flex-1 overflow-hidden rounded bg-muted" aria-hidden="true"><span className="block h-full bg-primary" style={{ width: `${(v / max) * 100}%` }} /></span>
          <span className="w-28 text-right font-mono tabular-nums text-foreground">{centavosEmReais(v)}</span>
        </li></Inline>
      ))}
    </ul>
  );
}

const meses = (n: number | null) => (n === null ? 'sem dado' : `${n.toLocaleString('pt-BR')} ${n === 1 ? 'mês' : 'meses'}`);

/** Assinado com prazo em cor cheia; o que só se supõe, em cor clara. */
function Previsao({ dados }: { dados: Numeros['previsao'] }) {
  const max = Math.max(1, ...Object.values(dados).map((v) => v.contratado + v.suposto));
  return (
    <>
      <ul className="space-y-1.5 text-xs">
        {Object.entries(dados).map(([m, v]) => (
          <Inline asChild key={m} gap={2}><li>
            <span className="w-14 text-muted-foreground">{mesAno(m)}</span>
            <span className="relative h-3 flex-1 overflow-hidden rounded bg-muted" aria-hidden="true">
              <span className="absolute inset-y-0 left-0 bg-primary/40" style={{ width: `${((v.contratado + v.suposto) / max) * 100}%` }} />
              <span className="absolute inset-y-0 left-0 bg-primary" style={{ width: `${(v.contratado / max) * 100}%` }} />
            </span>
            <span className="w-24 text-right font-mono tabular-nums text-foreground" title={`Assinado ${centavosEmReais(v.contratado)}, suposto ${centavosEmReais(v.suposto)}`}>{centavosEmReais(v.contratado + v.suposto)}</span>
          </li></Inline>
        ))}
      </ul>
      <p className="mt-2 text-xs text-muted-foreground">A parte cheia da barra está assinada com prazo. A parte clara se supõe: contrato sem prazo, renovação e teste grátis.</p>
    </>
  );
}

function CustoPorCliente({ contas }: { contas: Numeros['contas'] }) {
  const [v, setV] = useState({ de: '', ate: '', gasto: 0, conta: '' });
  const [r, setR] = useState<{ novos: number; gasto: number | null; custo: number | null; por_mes: number; meses_para_pagar: number | null } | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const mudar = (x: Partial<typeof v>) => { setV({ ...v, ...x }); setR(null); };

  async function calcular() {
    const x = await chamar<{ custo: NonNullable<typeof r> }>('contratos/custo', { de: v.de, ate: v.ate, ...(v.gasto > 0 ? { gasto_centavos: Math.round(v.gasto * 100) } : { conta: Number(v.conta) || null }) });
    setErro(x.ok ? null : x.msg);
    setR(x.ok ? (x.dados?.custo ?? null) : null);
  }

  return (
    <Bloco titulo="Quanto custa trazer um cliente">
      <form onSubmit={(e) => { e.preventDefault(); void calcular(); }}>
        <Grid cols={2} gap={3}>
          <div><Label htmlFor="cc-de" className="text-xs">De</Label><Input id="cc-de" type="month" value={v.de} onChange={(e) => mudar({ de: e.target.value })} /></div>
          <div><Label htmlFor="cc-ate" className="text-xs">Até</Label><Input id="cc-ate" type="month" value={v.ate} onChange={(e) => mudar({ ate: e.target.value })} /></div>
          <div><Label htmlFor="cc-g" className="text-xs">Gasto com vendas e anúncio</Label><NumericInputPtBR id="cc-g" value={v.gasto} onChange={(n) => mudar({ gasto: n })} /></div>
          {contas.length > 0 && (
            <div>
              <Label htmlFor="cc-c" className="text-xs">Ou somar da conta</Label>
              <Select value={v.conta} onValueChange={(conta) => mudar({ conta })} disabled={v.gasto > 0}>
                <SelectTrigger variant="shadcn" id="cc-c" className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
                <SelectContent>{contas.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.nome}</SelectItem>)}</SelectContent>
              </Select>
            </div>
          )}
        </Grid>
        <Button type="submit" size="sm" className="mt-3" disabled={!v.de || !v.ate || (v.gasto <= 0 && !v.conta)}>Calcular</Button>
      </form>
      {erro && <p role="alert" className="mt-2 text-sm text-destructive-fg">{erro}</p>}
      {r && (
        <p role="status" className="mt-2 text-sm text-foreground">
          {r.novos === 0 ? 'Nenhum cliente novo nesse período.' : r.custo === null ? 'Sem gasto lançado nesse período, não há o que dividir.'
            : `${r.novos} ${r.novos === 1 ? 'cliente novo' : 'clientes novos'}, ${centavosEmReais(r.custo)} cada um.${r.meses_para_pagar === null ? '' : ` Com ${centavosEmReais(r.por_mes)} por mês, cada um se paga em ${meses(r.meses_para_pagar)}.`}`}
        </p>
      )}
    </Bloco>
  );
}

/** Quem pode sair: os sinais são do sistema; a IA, se ligada, só explica e sugere o primeiro passo. */
function Risco({ linhas, ia }: { linhas: Agenda['risco']; ia: boolean }) {
  const [r, setR] = useState<Record<number, { por_que: string; fazer: string }> | null>(null);
  const [busy, setBusy] = useState(false);

  async function explicar() {
    setBusy(true);
    const x = await chamar<{ clientes: Array<{ id: number; por_que: string; fazer: string }> }>('contratos/risco/ia', {});
    setBusy(false);
    if (x.ok) setR(Object.fromEntries((x.dados?.clientes ?? []).map((c) => [c.id, c]))); else toast.error(x.msg);
  }

  return (
    <Bloco titulo="Quem pode sair">
      <Tabela colunas={['Cliente', 'Por mês', 'Sinais', ...(r ? ['O que a IA diz'] : [])]} linhas={linhas.map((l) => ({ chave: l.id, celulas: [<Contrato key="c" id={l.id}>{l.cliente}</Contrato>, <Num key="m">{centavosEmReais(l.centavos)}</Num>, l.motivos.join('; '),
        ...(r ? [r[l.id] ? `${r[l.id]!.por_que} ${r[l.id]!.fazer}` : ''] : [])] }))} />
      {ia && <Button size="sm" variant="outline" className="mt-3" disabled={busy} onClick={() => void explicar()}>{busy ? 'Pensando…' : 'Pedir à IA por onde começar'}</Button>}
    </Bloco>
  );
}

const STATUS: Record<string, string> = { active: 'ativo', trialing: 'em teste', past_due: 'atrasado', paused: 'pausado' };

function AbaNumeros({ n, fotoLigada }: { n: Numeros; fotoLigada: boolean }) {
  const comissoes = [...n.comissoes.vendedores.map((c) => ({ ...c, papel: 'vendedor' })), ...n.comissoes.revendas.map((c) => ({ ...c, papel: 'revenda' }))];
  return (
    <Grid gap={4} className="lg:grid-cols-2">
      <Bloco titulo="O que deve faturar nos próximos 12 meses"><Previsao dados={n.previsao} /></Bloco>
      <Bloco titulo="Quanto vale um cliente" vazio={n.medias.clientes === 0 && 'Nenhum cliente pagando ainda.'}>
        <Tabela colunas={['', '']} linhas={[
          ['Clientes que pagam', n.medias.clientes], ['Paga por mês, em média', n.medias.por_cliente === null ? 'sem dado' : <Num key="v">{centavosEmReais(n.medias.por_cliente)}</Num>],
          ['Quem está, está há', meses(n.medias.meses_de_quem_esta)], ['Quem saiu, ficou', meses(n.medias.meses_de_quem_saiu)],
        ].map(([r, v]) => ({ chave: String(r), celulas: [r, v] }))} />
      </Bloco>
      <CustoPorCliente contas={n.contas} />
      <Bloco titulo="Quantos ficaram, mês a mês" vazio={n.permanencia.length === 0 && 'Nenhum contrato ainda.'}>
        <Tabela colunas={['Entrou em', 'Clientes', ...Array.from({ length: Math.max(0, ...n.permanencia.map((p) => p.ficaram.length)) }, (_, k) => (k === 0 ? 'No mês' : `+${k}`))]}
          linhas={n.permanencia.map((p) => ({ chave: p.mes, celulas: [mesAno(p.mes), p.entraram, ...p.ficaram.map((f, k) => <Num key={k}>{Math.round((f / p.entraram) * 100)}%</Num>)] }))} />
      </Bloco>
      <Bloco titulo="Recebido separado pelo mês a que pertence"><Barras dados={n.competencia} /></Bloco>
      <Bloco titulo="Movimento do mês passado" vazio={n.movimento === null && (fotoLigada ? 'Compara dois meses fechados. A foto sai sozinha no começo de cada mês; com duas, os números aparecem aqui.' : 'Precisa de duas fotos do mês. Ligue "Foto do mês" em Funções.')}>
        {n.movimento && (
          <Tabela colunas={['', 'Por mês']} linhas={([['Começou com', n.movimento.inicio], ['Entrou', n.movimento.nova], ['Voltou', n.movimento.volta], ['Aumentou', n.movimento.ampliada], ['Diminuiu', -n.movimento.reduzida], ['Saiu', -n.movimento.perdida], ['Terminou com', n.movimento.fim]] as const)
            .map(([r, v]) => ({ chave: r, celulas: [r, <Num key="v">{centavosEmReais(v)}</Num>] }))} />
        )}
        {n.movimento?.perda_clientes != null && (
          <p className="mt-2 text-sm text-muted-foreground">Saíram {n.movimento.clientes_sairam} de {n.movimento.clientes_inicio} clientes, {pct(n.movimento.perda_clientes)}, e {pct(n.movimento.perda_receita ?? 0)} da receita.</p>
        )}
      </Bloco>
      <Bloco titulo="Por que saíram, em 12 meses" vazio={n.motivos.length === 0 && 'Nenhum cancelamento.'}>
        <Tabela colunas={['Motivo', 'Clientes', 'Por mês']} linhas={n.motivos.map((m) => ({ chave: m.motivo, celulas: [m.motivo, m.quantidade, <Num key="v">{centavosEmReais(m.centavos)}</Num>] }))} />
      </Bloco>
      <Bloco titulo="Clientes por mês de entrada" vazio={n.entrada.length === 0 && 'Nenhum contrato ainda.'}>
        <Tabela colunas={['Entrou em', 'Clientes', 'Seguem', 'Pagou por cliente']} linhas={n.entrada.slice(-24).reverse().map((e) => ({ chave: e.mes, celulas: [mesAno(e.mes), e.entraram, `${e.seguem} (${Math.round((e.seguem / e.entraram) * 100)}%)`, <Num key="v">{centavosEmReais(e.por_cliente)}</Num>] }))} />
      </Bloco>
      <Bloco titulo="Comissão e repasse deste mês" vazio={comissoes.length === 0 && 'Nenhum contrato com vendedor ou revenda teve pagamento neste mês.'}>
        <Tabela colunas={['Quem', 'Faturas pagas', 'Sobre', 'Recebe']} linhas={comissoes.map((c) => ({ chave: `${c.papel}-${c.id}`, celulas: [`${c.nome}, ${c.papel}${c.contratos !== undefined ? `, ${c.contratos} ${c.contratos === 1 ? 'contrato' : 'contratos'} de ${centavosEmReais(c.por_mes ?? 0)} por mês` : ''}`, c.faturas, <Num key="b">{centavosEmReais(c.base)}</Num>, <Num key="v">{centavosEmReais(c.centavos)}</Num>] }))} />
      </Bloco>
      {n.comissoes.revendas.filter((r) => (r.lista?.length ?? 0) > 0).map((r) => (
        <Bloco key={r.id} titulo={`Clientes de ${r.nome}`}>
          <Tabela colunas={['Cliente', 'Situação', 'Por mês', 'Repasse']} linhas={r.lista!.map((l) => ({ chave: l.id, celulas: [<Contrato key="c" id={l.id}>{l.cliente}</Contrato>, STATUS[l.situacao] ?? l.situacao, <Num key="m">{centavosEmReais(l.por_mes)}</Num>, l.repasse === null ? 'sem repasse' : pct(l.repasse)] }))} />
        </Bloco>
      ))}
    </Grid>
  );
}

/** Contrato de antes que parou de cobrar: mostra o que venceu e só volta com alguém confirmando (UC-RBCTR-77). */
function Parados({ linhas, podeMexer }: { linhas: ContratoParado[]; podeMexer: boolean }) {
  const [volta, setVolta] = useState<ContratoParado | null>(null);
  const venceu = (l: ContratoParado) => (l.atrasados.length === 0 ? 'Nada venceu ainda.' : `${l.atrasados.length} ${l.atrasados.length === 1 ? 'vencimento parado' : 'vencimentos parados'}: ${l.atrasados.slice(0, 6).map(dia).join(', ')}${l.atrasados.length > 6 ? ' e outros' : ''}`);
  return (
    <Bloco titulo={`Contrato parado: ${linhas.length}`}>
      <p className="mb-2 text-sm text-muted-foreground">A fatura foi cancelada ou apagada e o contrato deixou de cobrar. Ele segue parado até alguém mandar voltar.</p>
      <Tabela colunas={['Cliente', 'O que venceu', '']} linhas={linhas.map((l) => ({ chave: l.id, celulas: [<Contrato key="c" id={l.id}>{l.cliente}</Contrato>, venceu(l),
        podeMexer ? <Button key="b" size="sm" variant="outline" onClick={() => setVolta(l)}>Voltar a cobrar</Button> : ''] }))} />
      {volta && (
        <AcaoDoContratoDialog url={`${volta.id}/contrato/voltar_a_cobrar`} onClose={() => setVolta(null)} onFeito={() => router.reload({ only: ['conferencia'] })}
          acao={{ chave: 'voltar', titulo: `Voltar a cobrar ${volta.cliente}`, campos: [], confirmar: 'Voltar a cobrar',
            texto: `A próxima fatura vence em ${dia(volta.volta_em)}.${volta.atrasados.length > 0 ? ' O que venceu parado não é cobrado.' : ''}` }} />
      )}
    </Bloco>
  );
}

function AbaConferencia({ c, podeMexer }: { c: Conferencia; podeMexer: boolean }) {
  const parados = c.contrato_parado ?? [];
  const blocos: Array<[string, string, Array<{ id: number; cliente: string; detalhe: string }>]> = [
    ['Contrato que devia ter gerado fatura', 'A data já passou e a fatura não saiu.', c.contrato_sem_fatura.map((l) => ({ ...l, detalhe: l.desde ? `desde ${dia(l.desde)}` : 'sem data de cobrança' }))],
    ['Fatura sem conta a receber', 'A fatura existe, mas não está no financeiro.', c.fatura_sem_conta.map((l) => ({ ...l, detalhe: l.numero }))],
    ['Fatura que já virou acordo e segue viva', 'O valor também está nas parcelas do acordo. A rotina tenta cancelar no banco todo dia; se o cliente pagou a antiga, acerte as parcelas.',
      (c.fatura_do_acordo_viva ?? []).map((l) => ({ ...l, detalhe: `${l.numero}, ${l.paga ? 'paga' : 'o banco ainda não cancelou'}` }))],
    ['Fatura paga sem nota', 'O contrato emite NFS-e e a nota não saiu, nos últimos 60 dias.', c.paga_sem_nota.map((l) => ({ ...l, detalhe: l.numero }))],
  ];
  if (parados.length === 0 && blocos.every(([, , l]) => l.length === 0)) return <EmptyState title="Tudo confere" description="Contrato, fatura, conta a receber e nota batem." variant="success" />;
  return (
    <Stack gap={4}>
      {parados.length > 0 && <Parados linhas={parados} podeMexer={podeMexer} />}
      {blocos.filter(([, , l]) => l.length > 0).map(([titulo, texto, linhas]) => (
        <Bloco key={titulo} titulo={`${titulo}: ${linhas.length}`}>
          <p className="mb-2 text-sm text-muted-foreground">{texto}</p>
          <Tabela colunas={['Cliente', '']} linhas={linhas.map((l) => ({ chave: l.id, celulas: [l.cliente, l.detalhe] }))} />
        </Bloco>
      ))}
    </Stack>
  );
}

const NOME: Record<string, string> = {
  valor_do_contrato: 'Valor do contrato', teste_gratis: 'Teste grátis', itens: 'Itens, descontos e créditos', proporcional: 'Troca no meio do mês', licencas: 'Preço por licença',
  vigencia: 'Fim, renovação e reabertura', bloqueio: 'Bloqueio por atraso', acordo: 'Acordo de dívida', encargos: 'Multa e juros', portal: 'Página do cliente', adiar_fatura: 'Adiar uma fatura',
  fatura_unica: 'Fatura única', cupom: 'Cupom', reajuste: 'Reajuste pelo índice', ia: 'Ajuda da IA', foto_do_mes: 'Foto do mês', segunda_aprovacao: 'Segunda aprovação',
  perda: 'Dar fatura como perda', devolucao: 'Devolver valor pago', ciclo_em_dias: 'Plano a cada tantos dias', volta_da_pausa: 'Volta da pausa', nota_automatica: 'Nota automática da mensalidade', pix_automatico: 'Pix Automático',
};

const comVirgula = (p: Record<string, number>) => Object.fromEntries(Object.entries(p).map(([k, v]) => [k, String(v).replace('.', ',')]));

function AbaFuncoes({ f, podeLigar }: { f: Funcoes; podeLigar: boolean }) {
  const [parametros, setParametros] = useState<Record<string, string>>(comVirgula(f.parametros));
  const [busy, setBusy] = useState<string | null>(null);

  /** Campo vazio volta ao valor de fábrica; o que não é número não vai. */
  function gravarPrazos() {
    const lidos = Object.entries(parametros).map(([k, v]) => [k, v.trim() === '' ? null : Number(v.replace(',', '.'))] as const);
    const ruim = lidos.find(([, v]) => v !== null && !Number.isFinite(v));
    if (ruim) { toast.error(`Escreva só números em "${PARAMETROS[ruim[0]] ?? ruim[0]}".`); return; }
    void enviar('parametros', { parametros: Object.fromEntries(lidos) });
  }

  async function enviar(chave: string, corpo: Record<string, unknown>) {
    setBusy(chave);
    const r = await chamar<{ funcoes?: Funcoes }>('contratos/funcoes', corpo);
    if (r.ok && corpo.parametros && r.dados?.funcoes) setParametros(comVirgula(r.dados.funcoes.parametros));
    setBusy(null);
    if (r.ok) { toast.success(r.dados?.msg ?? 'Gravado.'); router.reload({ only: ['funcoes'] }); } else toast.error(r.msg);
  }

  return (
    <Stack gap={4}>
      <Bloco titulo="Funções desta empresa">
        <p className="mb-3 text-sm text-muted-foreground">Tudo nasce desligado. Ligar vale só para esta empresa e só daqui para a frente.</p>
        <ul className="divide-y divide-border">
          {f.lista.map((x) => (
            <li key={x.nome} className="py-2.5">
              <Inline gap={3} className="justify-between">
                <Label htmlFor={`fn-${x.nome}`} className="block text-sm font-normal">
                  <span className="font-medium text-foreground">{NOME[x.nome] ?? x.nome}</span>
                  <span className="block text-xs text-muted-foreground">{x.texto}</span>
                </Label>
                <Switch id={`fn-${x.nome}`} checked={x.ligada} disabled={!podeLigar || busy !== null} onCheckedChange={(l) => void enviar(x.nome, { funcao: x.nome, ligar: l })} />
              </Inline>
            </li>
          ))}
        </ul>
        {!podeLigar && <p className="mt-2 text-xs text-muted-foreground">Seu usuário vê, mas não liga. Peça a quem administra as configurações da cobrança.</p>}
      </Bloco>
      <Bloco titulo="Prazos e limites">
        <p className="mb-3 text-sm text-muted-foreground">Campo vazio volta ao valor de fábrica.</p>
        <form onSubmit={(e) => { e.preventDefault(); gravarPrazos(); }}>
          <Grid min="sm" gap={3}>
            {Object.entries(parametros).map(([k, v]) => (
              <div key={k}>
                <Label htmlFor={`p-${k}`} className="text-xs">{PARAMETROS[k] ?? k}</Label>
                <Input id={`p-${k}`} inputMode="decimal" value={v} disabled={!podeLigar} onChange={(e) => setParametros({ ...parametros, [k]: e.target.value })} />
              </div>
            ))}
          </Grid>
          {podeLigar && <Button type="submit" size="sm" className="mt-3" disabled={busy !== null}>Gravar</Button>}
        </form>
      </Bloco>
    </Stack>
  );
}

interface Planilha { linhas: Array<{ linha: number; cliente: string; valor: string; vencimento: string; situacao: 'ok' | 'erro' | 'repetida'; motivo: string | null }>; validas: number; com_erro: number; repetidas: number; criadas: number }

function Importar() {
  const entrada = useRef<HTMLInputElement>(null);
  const [arquivo, setArquivo] = useState<File | null>(null);
  const [r, setR] = useState<Planilha | null>(null);
  const [busy, setBusy] = useState(false);

  async function enviar(f: File, gravar: boolean) {
    setBusy(true);
    const corpo = new FormData();
    corpo.append('arquivo', f);
    if (gravar) corpo.append('gravar', '1');
    const x = await chamar<{ planilha: Planilha }>('contratos/importar', corpo);
    setBusy(false);
    if (!x.ok) { toast.error(x.msg); return; }
    if (gravar) { toast.success(x.dados?.msg ?? 'Gravado.'); setR(null); setArquivo(null); return; }
    setR(x.dados?.planilha ?? null);
  }

  return (
    <>
      <input ref={entrada} type="file" accept=".csv" className="sr-only" aria-label="Planilha de contratos"
        onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) { setArquivo(f); void enviar(f, false); } }} />
      <Button size="sm" variant="outline" disabled={busy} onClick={() => entrada.current?.click()}>{busy ? 'Conferindo…' : 'Importar planilha'}</Button>
      {r && arquivo && (
        <div className="mt-3 w-full basis-full rounded-lg bg-card p-4 shadow-sm ring-1 ring-border" role="region" aria-label="Conferência da planilha">
          <p className="mb-2 text-sm text-foreground">{r.validas} prontos para criar, {r.com_erro} com erro, {r.repetidas} já importados. Nada foi gravado ainda.</p>
          {r.linhas.some((l) => l.situacao !== 'ok') && (
            <Tabela colunas={['Linha', 'Cliente', 'Problema']} linhas={r.linhas.filter((l) => l.situacao !== 'ok').slice(0, 100).map((l) => ({ chave: l.linha, celulas: [l.linha, l.cliente, l.motivo ?? ''] }))} />
          )}
          <Inline gap={2} className="mt-3">
            <Button size="sm" disabled={busy || r.validas === 0} onClick={() => void enviar(arquivo, true)}>Criar {r.validas} contratos</Button>
            <Button size="sm" variant="ghost" onClick={() => { setR(null); setArquivo(null); }}>Descartar</Button>
          </Inline>
        </div>
      )}
    </>
  );
}

const CUPOM: Acao = {
  chave: 'cupom-novo', titulo: 'Criar cupom', confirmar: 'Criar', texto: 'Vale para os contratos em que alguém aplicar o código.',
  campos: [
    { nome: 'codigo', rotulo: 'Código', tipo: 'texto', obrigatorio: true },
    { nome: 'percentual', rotulo: 'Desconto em %', tipo: 'percentual' },
    { nome: 'valor_centavos', rotulo: 'Ou desconto em reais', tipo: 'dinheiro', quando: (v) => !v.percentual },
    { nome: 'vezes', rotulo: 'Em quantas faturas', tipo: 'numero', dica: 'Vazio vale em todas.' },
    { nome: 'valido_ate', rotulo: 'Pode ser usado até', tipo: 'data' },
    { nome: 'limite', rotulo: 'Quantos contratos podem usar', tipo: 'numero' },
  ],
};

/** Os cupons da empresa: quanto dão, quantos já usaram, e o botão para ninguém mais usar. */
function Cupons({ lista, podeEncerrar }: { lista: CupomCriado[]; podeEncerrar: boolean }) {
  const [fim, setFim] = useState<CupomCriado | null>(null);
  const desconto = (c: CupomCriado) => `${c.percentual !== null ? pct(c.percentual) : centavosEmReais(c.centavos ?? 0)} ${c.vezes === null ? 'em toda fatura' : c.vezes === 1 ? 'em 1 fatura' : `em ${c.vezes} faturas`}`;
  return (
    <div className="mt-4">
      <Bloco titulo="Cupons" vazio={lista.length === 0 && 'Nenhum cupom criado ainda.'}>
        <Tabela colunas={['Código', 'Desconto', 'Usado', 'Até', '']} linhas={lista.map((c) => ({ chave: c.id, celulas: [c.codigo, desconto(c), c.limite === null ? `${c.usados}` : `${c.usados} de ${c.limite}`, dia(c.valido_ate) || 'sem prazo',
          !c.vale ? 'não vale mais' : podeEncerrar ? <Button key="b" size="sm" variant="outline" onClick={() => setFim(c)}>Encerrar</Button> : ''] }))} />
      </Bloco>
      {fim && (
        <AcaoDoContratoDialog url={`contratos/cupons/${fim.id}/encerrar`} onClose={() => setFim(null)} onFeito={() => router.reload({ only: ['cupons'] })}
          acao={{ chave: 'encerrar-cupom', titulo: `Encerrar o cupom ${fim.codigo}`, campos: [], confirmar: 'Encerrar', texto: 'Ninguém mais aplica. Quem já aplicou segue com o desconto.' }} />
      )}
    </div>
  );
}

const Carregando = () => <div className="h-40 animate-pulse rounded-lg bg-card ring-1 ring-border" aria-label="Carregando" />;

export default function ContratosIndex(props: Props) {
  const [aba, setAba] = useState<Aba>(props.aba);
  const [cupom, setCupom] = useState(false);
  const ligadas = Object.fromEntries(props.funcoes.lista.map((f) => [f.nome, f.ligada]));

  function trocar(nova: string) {
    setAba(nova as Aba);
    window.history.replaceState(window.history.state, '', `?aba=${nova}`);
  }

  return (
    <>
      <Head title="Contratos · cobrança recorrente" />
      <div className="min-h-screen bg-muted p-4 md:p-6">
        <header className="mb-4" data-contract="cabecalho">
          <Inline gap={4} className="flex-wrap justify-between">
            <div>
              <h1 className="text-2xl font-semibold tracking-tight text-foreground">Contratos</h1>
              <p className="mt-1 text-sm text-muted-foreground">O que vem aí, quem deve e o que está combinado com cada cliente.</p>
            </div>
            <Inline gap={2} className="flex-wrap">
              {props.podeReajustar && ligadas.cupom && <Button size="sm" variant="outline" onClick={() => setCupom(true)}>Criar cupom</Button>}
              <Button size="sm" variant="outline" asChild><a href="/recurring-billing/contratos/exportar/contratos">Exportar contratos</a></Button>
              <Button size="sm" variant="outline" asChild><a href="/recurring-billing/contratos/exportar/faturas">Exportar faturas</a></Button>
              {props.podeMexer && <Importar />}
            </Inline>
          </Inline>
        </header>
        <RecurringBillingSubNav ativa="contratos" />
        <div className="mb-4 overflow-x-auto" data-contract="abas">
          <Segmented value={aba} onValueChange={trocar} options={[{ value: 'agenda', label: 'O que vem aí' }, { value: 'atrasados', label: 'Atrasados' }, { value: 'numeros', label: 'Números' },
            { value: 'conferencia', label: 'Conferência' }, { value: 'funcoes', label: 'Funções' }]} />
        </div>
        {aba === 'agenda' && <DeferredComErro data="agenda" fallback={<Carregando />}>{props.agenda && <AbaAgenda a={props.agenda} reajustar={props.podeReajustar && !!ligadas.reajuste} eu={props.eu} ia={props.podeMexer && !!ligadas.ia} />}</DeferredComErro>}
        {aba === 'atrasados' && <DeferredComErro data="atrasados" fallback={<Carregando />}>{props.atrasados && <AbaAtrasados a={props.atrasados} ligadas={ligadas} podeMexer={props.podeMexer} />}</DeferredComErro>}
        {aba === 'numeros' && <DeferredComErro data="numeros" fallback={<Carregando />}>{props.numeros && <AbaNumeros n={props.numeros} fotoLigada={!!ligadas.foto_do_mes} />}</DeferredComErro>}
        {aba === 'conferencia' && <DeferredComErro data="conferencia" fallback={<Carregando />}>{props.conferencia && <AbaConferencia c={props.conferencia} podeMexer={props.podeMexer} />}</DeferredComErro>}
        {aba === 'funcoes' && <AbaFuncoes f={props.funcoes} podeLigar={props.podeLigar} />}
        {aba === 'funcoes' && ligadas.cupom && <DeferredComErro data="cupons" fallback={<Carregando />}>{props.cupons && <Cupons lista={props.cupons} podeEncerrar={props.podeReajustar} />}</DeferredComErro>}
      </div>
      {cupom && <AcaoDoContratoDialog acao={CUPOM} url="contratos/cupons" onClose={() => setCupom(false)} onFeito={() => router.reload({ only: ['cupons'] })} />}
    </>
  );
}

ContratosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
