// @memcofre
//   tela: /loja/entrada-xml
//   casos: ./Index.casos.md · charter: ./Index.charter.md
//   permissao: purchase.create · peça nova: product.create · fornecedor novo: supplier.create
//   liga por empresa: chave `entrada_xml` (RegrasDaLoja)
import { useRef, useState, type ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack, Text } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import type { Pack } from '@/Pages/Purchase/_components/packs';
import NotaJaLancada from '../_shared/NotaJaLancada';
import { corpo, estadoInicial, falta, type Conferencia, type EstadoDaLinha } from './_components/conferencia';
import { LinhaDaNota } from './_components/LinhaDaNota';

interface Nota { id: number; fornecedor: string; numero: string; emissao: string; origem: string; valor: number; compra: { id: number; ref: string } | null }
export interface EntradaXmlProps {
  notas: Nota[]; conferencia: Conferencia | null; lojas: { id: number; nome: string }[]; categorias: { id: number; nome: string }[];
  grades: { id: string; nome: string; tamanhos: string[] }[]; packs: Pack[]; markup: number; usaParcelas: boolean; pode: { criarPeca: boolean; criarFornecedor: boolean };
}

const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const dia = (iso: string) => iso.split('-').reverse().join('/');
const primeiro = (erros: Record<string, string>) => Object.values(erros)[0] ?? '';
const th = 'px-[10px] py-[7px] font-semibold';
const td = 'px-[10px] py-[5px]';
type Aviso = { ok: boolean; texto: string; compra?: number } | null;

export default function EntradaXml(p: EntradaXmlProps) {
  const arquivo = useRef<HTMLInputElement>(null);
  const [aviso, setAviso] = useState<Aviso>(null);
  const [ocupado, setOcupado] = useState(false);

  async function enviar(f: File | undefined) {
    if (!f) return;
    setOcupado(true); setAviso(null);
    const r = await enviarJson<{ id: number }>('/loja/entrada-xml', { xml: await f.text() });
    setOcupado(false);
    if (arquivo.current) arquivo.current.value = '';
    if (!r.ok) { setAviso({ ok: false, texto: primeiro(r.erros) }); return; }
    router.get('/loja/entrada-xml', { nota: r.dados.id });
  }

  return (
    <>
      <Head title="Entrada pelo XML da nota" />
      <PageHeader
        title="Entrada pelo XML da nota" subtitle="Confira a nota do fornecedor, diga qual peça é cada linha, e ela vira compra com estoque e conta a pagar."
        actions={
          <>
            <input ref={arquivo} type="file" accept=".xml,text/xml" className="sr-only" aria-label="Arquivo XML da nota" onChange={(e) => { void enviar(e.target.files?.[0]); }} />
            <Button disabled={ocupado} onClick={() => arquivo.current?.click()}>{ocupado ? 'Lendo…' : 'Enviar XML'}</Button>
          </>
        }
      />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {aviso && (
          <Inline wrap justify="between" className="rounded-md border p-3 text-sm" role={aviso.ok ? 'status' : 'alert'}>
            <span>{aviso.texto}</span>
            {aviso.compra && <a className="underline" href={`/purchases/${aviso.compra}`}>Abrir a compra</a>}
          </Inline>
        )}
        {p.conferencia
          ? <Conferir key={p.conferencia.id} {...p} c={p.conferencia} avisar={setAviso} />
          : <Notas notas={p.notas} />}
      </Stack>
    </>
  );
}

function Notas({ notas }: { notas: Nota[] }) {
  if (notas.length === 0) {
    return <EmptyState icon="file-text" title="Nenhuma nota esperando" description="Envie o arquivo XML que o fornecedor mandou por e-mail. As notas que a SEFAZ entrega também aparecem aqui." />;
  }
  return (
    <div className="overflow-x-auto rounded-lg border">
      <table className="w-full text-[12.5px]">
        <caption className="sr-only">Notas do fornecedor</caption>
        <thead className="bg-muted text-[10px] uppercase leading-[1.2] tracking-[.05em] text-muted-foreground">
          <tr>
            <th scope="col" className={`${th} text-left`}>Fornecedor</th><th scope="col" className={`${th} text-left`}>Nota</th><th scope="col" className={`${th} text-left`}>Emissão</th>
            <th scope="col" className={`${th} text-right`}>Valor</th><th scope="col" className={`${th} text-left`}>Situação</th>
          </tr>
        </thead>
        <tbody>
          {notas.map((n) => (
            <tr key={n.id} className="border-t">
              <td className={td}>{n.fornecedor}</td><td className={`${td} font-mono text-xs`}>{n.numero}</td><td className={td}>{dia(n.emissao)}</td>
              <td className={`${td} text-right font-mono text-xs tabular-nums`}>{brl(n.valor)}</td>
              <td className={td}>
                {n.compra
                  ? <a className="underline" href={`/purchases/${n.compra.id}`}>Compra {n.compra.ref}</a>
                  : <Button size="sm" variant="outline" aria-label={`Conferir a nota ${n.numero} de ${n.fornecedor}`} onClick={() => router.get('/loja/entrada-xml', { nota: n.id })}>Conferir</Button>}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Conferir({ c, avisar, ...p }: EntradaXmlProps & { c: Conferencia; avisar: (a: Aviso) => void }) {
  const [estados, setEstados] = useState<Record<number, EstadoDaLinha>>(() => Object.fromEntries(c.linhas.map((l) => [l.item_id, estadoInicial(l)])));
  const [aberta, setAberta] = useState<number | null>(() => c.linhas.find((l) => falta(l, estadoInicial(l)))?.item_id ?? null);
  const [loja, setLoja] = useState(p.lojas.length === 1 ? String(p.lojas[0]?.id) : '');
  const [chegou, setChegou] = useState(true);
  const [parcelas, setParcelas] = useState(p.usaParcelas && c.conta.parcelas.length > 0);
  const [ocupado, setOcupado] = useState(false);
  const [repetida, setRepetida] = useState('');
  const de = (id: number) => estados[id] ?? estadoInicial(c.linhas.find((l) => l.item_id === id)!);
  const pendentes = c.linhas.filter((l) => falta(l, de(l.item_id)) !== null).length;
  const semFornecedor = !c.fornecedor.cadastrado && !p.pode.criarFornecedor;
  const trava = c.conta.erro ?? (semFornecedor ? 'O fornecedor não está no cadastro, e seu usuário não cadastra fornecedor.' : null)
    ?? (pendentes > 0 ? `${pendentes === 1 ? 'Falta conferir 1 linha' : `Faltam conferir ${pendentes} linhas`}.` : null) ?? (loja ? null : 'Escolha a loja que recebe.');

  async function gerar(mesmoAssim = false) {
    setOcupado(true); avisar(null);
    const r = await enviarJson<{ compra_id: number; ref: string }>(`/loja/entrada-xml/${c.id}/compra`, {
      ...corpo(c.linhas, estados, { location_id: Number(loja), chegou, parcelas }), ...(mesmoAssim ? { confirmar_repetida: true } : {}),
    });
    setOcupado(false);
    setRepetida(r.erros.repetida ?? '');
    if (r.erros.repetida) return;
    if (!r.ok) { avisar({ ok: false, texto: primeiro(r.erros) }); window.scrollTo({ top: 0 }); return; }
    avisar({ ok: true, texto: `Nota ${c.numero} lançada na compra ${r.dados.ref}.`, compra: r.dados.compra_id });
    router.get('/loja/entrada-xml', {}, { preserveState: true });
  }

  const partes = ([['Produtos', c.conta.produtos], ['Desconto', -c.conta.desconto], ['Frete', c.conta.frete], ['IPI, ST e outras', c.conta.outras]] as const).filter(([, v]) => v !== 0);
  return (
    <Stack gap={4} align="stretch">
      <Inline wrap justify="between" gap={3}>
        <Stack gap={0} align="start">
          <Inline gap={2} wrap>
            <Text weight="medium">{c.fornecedor.cadastrado?.nome ?? c.fornecedor.nome}</Text>
            {!c.fornecedor.cadastrado && <Badge variant="info">Fornecedor novo: entra no cadastro com a compra</Badge>}
          </Inline>
          <Text size="sm" tone="muted">Nota {c.numero} de {dia(c.emissao)} · {partes.map(([n, v]) => `${n} ${brl(v)}`).join(' · ')} · Total {brl(c.valor)}</Text>
        </Stack>
        <Button variant="ghost" size="sm" onClick={() => router.get('/loja/entrada-xml')}>Voltar às notas</Button>
      </Inline>
      {c.conta.erro && <Text size="sm" tone="destructive" role="alert">{c.conta.erro}</Text>}

      {c.linhas.map((l) => (
        <LinhaDaNota key={l.item_id} linha={l} estado={de(l.item_id)} aberta={aberta === l.item_id} loja={loja ? Number(loja) : null}
          opcoes={{ categorias: p.categorias, grades: p.grades, packs: p.packs, markup: p.markup, podeCriar: p.pode.criarPeca }}
          abrir={(sim) => setAberta(sim ? l.item_id : null)} mudar={(e) => setEstados((s) => ({ ...s, [l.item_id]: e }))} />
      ))}

      <Inline wrap gap={4} className="rounded-lg border p-3">
        <Inline gap={2}>
          <Label htmlFor="xml-loja">Loja que recebe</Label>
          <Select value={loja} onValueChange={setLoja}>
            <SelectTrigger id="xml-loja" className="w-52"><SelectValue placeholder="Escolha a loja" /></SelectTrigger>
            <SelectContent>{p.lojas.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.nome}</SelectItem>)}</SelectContent>
          </Select>
        </Inline>
        <Label className="font-normal"><Checkbox checked={chegou} onCheckedChange={(v) => setChegou(v === true)} /> A mercadoria já chegou (entra no estoque agora)</Label>
        {p.usaParcelas && c.conta.parcelas.length > 0 && (
          <Label className="font-normal"><Checkbox checked={parcelas} onCheckedChange={(v) => setParcelas(v === true)} /> Usar os {c.conta.parcelas.length} vencimentos da nota</Label>
        )}
        <Button disabled={ocupado || trava !== null} onClick={() => { void gerar(); }}>{ocupado ? 'Gerando…' : 'Gerar compra'}</Button>
        {trava && <Text size="sm" tone="muted" role="status">{trava}</Text>}
      </Inline>
      {repetida && <NotaJaLancada motivo={repetida} ocupado={ocupado} onConfirmar={() => { void gerar(true); }} />}
    </Stack>
  );
}

EntradaXml.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
