// @memcofre
//   tela: /crm/negocios/{id}/proposta/{oferta?}
//   module: Crm
//   stories: US-CRM-104 (OfertaController@form/salvar) · US-CRM-106 (desconto acima do limite)
//   permissao: crm.funil.editar
//
// Montar a proposta (PT-02 Form). Charter: ./Index.charter.md · Casos: ./Index.casos.md
// Salvar uma proposta que já foi ao cliente cria a próxima versão; a antiga fica guardada como foi mandada.

import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { ArrowLeft, Copy, Plus, Sparkles, Trash2 } from 'lucide-react';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import CrmCabecalho from '../_components/CrmCabecalho';
import { CRM_BOTAO, CrmCartao } from '../_components/CrmBlocos';
import { crmJson } from '../_components/crmJson';
import { Campo, CrmCorpo, Escolha } from '../_components/vendas';
import { brl, useEnviar, type Opcao } from '../_components/vendasUtil';
import { contaDaOpcao, totalDaLinha, type Item, type OpcaoEditada } from './_components/conta';

interface PrecoDaTabela { id: number; nome: string; tipo: 'mensal' | 'unico'; preco: number; horas: number | null }
interface Comparativo { item: string; hoje: string | null; depois: string | null }
interface Props {
  negocio: { id: number; titulo: string; contato: string | null; uso: string };
  proposta: { id: number; numero: number; versao: number; edicao: number; situacao: string; titulo: string; texto: string | null; valida_ate: string; comparativo: Comparativo[]; opcoes: OpcaoEditada[] } | null;
  /** Proposta já feita, usada como ponto de partida (`?de=`). */
  modelo?: { de: number; texto: string | null; comparativo: Comparativo[]; opcoes: OpcaoEditada[] } | null;
  anteriores?: Opcao[];
  tabela: PrecoDaTabela[]; so_tabela: boolean; limite_desconto: number | null; ia: boolean;
}

const ITEM: Item = { tabela_id: null, descricao: '', tipo: 'mensal', loja: '', quantidade: 1, preco: 0, desconto_pct: 0, horas: null };
const daquiA = (dias: number) => { const d = new Date(); d.setDate(d.getDate() + dias); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const TIPOS = [{ value: 'mensal', label: 'Por mês' }, { value: 'unico', label: 'Uma vez' }];

export default function PropostaIndex({ negocio, proposta, modelo = null, anteriores = [], tabela, so_tabela, limite_desconto, ia }: Props) {
  const { ocupado, erros, enviar } = useEnviar();
  const base = proposta ?? modelo;
  const [f, setF] = useState({ titulo: proposta?.titulo ?? negocio.titulo, texto: base?.texto ?? '', valida_ate: proposta?.valida_ate.slice(0, 10) ?? daquiA(15) });
  const [opcoes, setOpcoes] = useState<OpcaoEditada[]>(base?.opcoes.length ? base.opcoes.map((o) => ({ ...o, itens: o.itens.map((i) => ({ ...i, loja: i.loja ?? '' })) })) : [{ nome: 'Opção 1', itens: [ITEM] }]);
  const [comparativo, setComparativo] = useState<Comparativo[]>(base?.comparativo ?? (negocio.uso === 'migracao' ? [{ item: '', hoje: '', depois: '' }] : []));
  const [escrevendo, setEscrevendo] = useState(false);

  const mudaOpcao = (n: number, x: Partial<OpcaoEditada>) => setOpcoes((l) => l.map((o, i) => (i === n ? { ...o, ...x } : o)));
  const mudaItem = (n: number, k: number, x: Partial<Item>) => setOpcoes((l) => l.map((o, i) => (i === n ? { ...o, itens: o.itens.map((it, j) => (j === k ? { ...it, ...x } : it)) } : o)));
  const doPreco = (id: string): Partial<Item> => {
    const t = tabela.find((x) => String(x.id) === id);
    return t ? { tabela_id: t.id, descricao: t.nome, tipo: t.tipo, preco: t.preco, horas: t.horas } : { tabela_id: null };
  };
  const contas = opcoes.map(contaDaOpcao);
  const espera = limite_desconto !== null && contas.some((c) => c.maior_linha > limite_desconto);
  const falta = !f.titulo.trim() ? 'Dê um título.' : opcoes.some((o) => o.itens.some((i) => (so_tabela ? i.tabela_id === null : !i.descricao.trim()))) ? 'Todo item precisa de nome.' : opcoes.some((o) => o.itens.some((i) => i.quantidade <= 0)) ? 'A quantidade precisa ser maior que zero.' : so_tabela && opcoes.some((o) => o.itens.some((i) => !Number.isInteger(i.quantidade))) ? 'A quantidade é um número inteiro. Para cobrar menos, use o desconto.' : null;

  const rascunho = async () => {
    setEscrevendo(true);
    const r = await crmJson<{ texto: string }>(`/crm/negocios/${negocio.id}/ia`, 'POST', { pedido: 'proposta' });
    setEscrevendo(false);
    if (r.ok && r.dados) setF((a) => ({ ...a, texto: r.dados!.texto }));
    else toast.error(r.msg ?? 'A IA não respondeu. Tente de novo.');
  };
  const salvar = () => enviar('post', `/crm/negocios/${negocio.id}/proposta${proposta ? `/${proposta.id}` : ''}`, { ...f, ...(proposta ? { edicao: proposta.edicao } : {}), texto: f.texto.trim() || null, opcoes, comparativo: comparativo.filter((c) => c.item.trim()) });

  return (
      <form noValidate onSubmit={(e) => e.preventDefault() /* Enter num campo não salva pela metade; só o botão salva */}>
      <CrmCabecalho aba={proposta ? `Proposta nº ${proposta.numero}` : 'Nova proposta'}
        acoes={<Button asChild variant="outline" size="sm"><Link href={`/crm/negocios/${negocio.id}`}><ArrowLeft aria-hidden /> Voltar ao negócio</Link></Button>} />
      <CrmCorpo>
      {proposta && !['rascunho', 'aprovacao', 'liberada'].includes(proposta.situacao) && <Alert><AlertDescription>Esta proposta já foi ao cliente. Ao salvar, nasce a versão {proposta.versao + 1} e o link antigo deixa de valer.</AlertDescription></Alert>}

      <CrmCartao data-contract="proposta-dados" titulo="Proposta" nota={negocio.contato ?? undefined}>
        <Stack gap={4}>
          {anteriores.length > 0 && <Campo id="o-de" rotulo="Começar de uma proposta já feita (opcional)" ajuda="Traz o texto e os itens. Os preços da tabela vêm atualizados ao salvar."><Escolha id="o-de" className="max-w-md" valor={modelo ? String(modelo.de) : ''} vazio="Começar do zero" opcoes={anteriores} aoMudar={(v) => router.get(`/crm/negocios/${negocio.id}/proposta`, v ? { de: v } : {}, { preserveScroll: true })} /></Campo>}
          <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_180px]">
            <Campo id="o-titulo" rotulo="Título" erro={erros.titulo}><Input id="o-titulo" maxLength={191} value={f.titulo} onChange={(e) => setF({ ...f, titulo: e.target.value })} /></Campo>
            <Campo id="o-validade" rotulo="Válida até" erro={erros.valida_ate}><Input id="o-validade" type="date" value={f.valida_ate} onChange={(e) => setF({ ...f, valida_ate: e.target.value })} /></Campo>
          </div>
          <Campo id="o-texto" rotulo="Apresentação (opcional)" erro={erros.texto} ajuda="O cliente lê isto antes dos valores.">
            <Textarea id="o-texto" rows={4} maxLength={10000} value={f.texto} onChange={(e) => setF({ ...f, texto: e.target.value })} />
          </Campo>
          {ia && <Button type="button" variant="ghost" size="sm" className={`${CRM_BOTAO} self-start`} disabled={escrevendo} onClick={rascunho}><Sparkles aria-hidden /> {escrevendo ? 'Escrevendo…' : 'Rascunhar com a IA'}</Button>}
        </Stack>
      </CrmCartao>

      {opcoes.map((o, n) => (
        <CrmCartao key={n} data-contract="proposta-opcao" titulo={opcoes.length > 1 ? `Opção ${n + 1}` : 'Itens'}
          acao={opcoes.length > 1 ? <Button type="button" variant="ghost" size="sm" className={CRM_BOTAO} onClick={() => setOpcoes(opcoes.filter((_, i) => i !== n))}><Trash2 aria-hidden /> Tirar opção</Button> : undefined}>
          <Stack gap={3}>
            {opcoes.length > 1 && <Campo id={`op-${n}`} rotulo="Nome da opção"><Input id={`op-${n}`} className="max-w-xs" maxLength={80} value={o.nome} onChange={(e) => mudaOpcao(n, { nome: e.target.value })} /></Campo>}
            {o.itens.map((i, k) => (
              <div key={k} className="rounded-lg border p-3" data-testid={`item-${n}-${k}`}>
                <Grid fit="xs" gap={3}>
                  {tabela.length > 0 && <div className="col-span-full sm:col-span-2"><Campo id={`i-tab-${n}-${k}`} rotulo="Da tabela de preços"><Escolha id={`i-tab-${n}-${k}`} valor={i.tabela_id ? String(i.tabela_id) : ''} vazio={so_tabela ? undefined : 'Escrever outro'} opcoes={tabela.map((t) => ({ value: String(t.id), label: `${t.nome} · ${brl(t.preco)}${t.tipo === 'mensal' ? ' por mês' : ''}` }))} aoMudar={(v) => mudaItem(n, k, doPreco(v))} /></Campo></div>}
                  {!so_tabela && i.tabela_id === null && <div className="col-span-full sm:col-span-2"><Campo id={`i-desc-${n}-${k}`} rotulo="Item" erro={erros[`opcoes.${n}.itens.${k}.descricao`]}><Input id={`i-desc-${n}-${k}`} maxLength={191} value={i.descricao} onChange={(e) => mudaItem(n, k, { descricao: e.target.value })} /></Campo></div>}
                  {!so_tabela && i.tabela_id === null && <Campo id={`i-tipo-${n}-${k}`} rotulo="Cobrança"><Escolha id={`i-tipo-${n}-${k}`} valor={i.tipo} opcoes={TIPOS} aoMudar={(v) => mudaItem(n, k, { tipo: v as Item['tipo'] })} /></Campo>}
                  <Campo id={`i-qtd-${n}-${k}`} rotulo="Quantidade"><NumericInputPtBR id={`i-qtd-${n}-${k}`} value={i.quantidade} onChange={(v) => mudaItem(n, k, { quantidade: v })} /></Campo>
                  <Campo id={`i-preco-${n}-${k}`} rotulo="Preço (R$)"><NumericInputPtBR id={`i-preco-${n}-${k}`} value={i.preco} disabled={so_tabela || i.tabela_id !== null} onChange={(v) => mudaItem(n, k, { preco: v })} /></Campo>
                  <Campo id={`i-desconto-${n}-${k}`} rotulo="Desconto (%)"><NumericInputPtBR id={`i-desconto-${n}-${k}`} value={i.desconto_pct} onChange={(v) => mudaItem(n, k, { desconto_pct: Math.min(100, Math.max(0, v)) })} /></Campo>
                  {i.tipo === 'unico' && <Campo id={`i-horas-${n}-${k}`} rotulo="Horas"><Input id={`i-horas-${n}-${k}`} type="number" min={0} max={9999} value={i.horas ?? ''} onChange={(e) => mudaItem(n, k, { horas: e.target.value === '' ? null : Number(e.target.value) })} /></Campo>}
                  <Campo id={`i-loja-${n}-${k}`} rotulo="Loja (opcional)"><Input id={`i-loja-${n}-${k}`} maxLength={120} value={i.loja} onChange={(e) => mudaItem(n, k, { loja: e.target.value })} /></Campo>
                </Grid>
                <Inline justify="between" gap={3} className="mt-2">
                  <Inline gap={1}>
                    <Button type="button" variant="ghost" size="sm" className={CRM_BOTAO} aria-label={`Repetir ${i.descricao || 'item'}`} onClick={() => mudaOpcao(n, { itens: [...o.itens.slice(0, k + 1), { ...i }, ...o.itens.slice(k + 1)] })}><Copy aria-hidden /> Repetir</Button>
                    <Button type="button" variant="ghost" size="sm" className={CRM_BOTAO} aria-label={`Tirar ${i.descricao || 'item'}`} disabled={o.itens.length === 1} onClick={() => mudaOpcao(n, { itens: o.itens.filter((_, j) => j !== k) })}><Trash2 aria-hidden /> Tirar</Button>
                  </Inline>
                  <span className="text-sm font-medium tabular-nums">{brl(totalDaLinha(i))}{i.tipo === 'mensal' ? ' por mês' : ''}</span>
                </Inline>
              </div>
            ))}
            <Inline justify="between" gap={3} wrap>
              <Button type="button" variant="outline" size="sm" disabled={o.itens.length >= 60} onClick={() => mudaOpcao(n, { itens: [...o.itens, ITEM] })}><Plus aria-hidden /> Outro item</Button>
              <span className="text-right text-sm" aria-live="polite">
                <strong className="font-semibold tabular-nums">{brl(contas[n]!.mensal)}</strong> por mês e <strong className="font-semibold tabular-nums">{brl(contas[n]!.unico)}</strong> uma vez
                {contas[n]!.desconto > 0 && <span className="block text-xs text-muted-foreground">Desconto de {brl(contas[n]!.desconto)} ({contas[n]!.desconto_pct.toLocaleString('pt-BR')}%)</span>}
              </span>
            </Inline>
          </Stack>
        </CrmCartao>
      ))}
      {opcoes.length < 3 && <Button type="button" variant="outline" size="sm" className="self-start" onClick={() => setOpcoes([...opcoes, { nome: `Opção ${opcoes.length + 1}`, itens: (opcoes.at(-1)?.itens ?? [ITEM]).map((i) => ({ ...i })) }])}><Plus aria-hidden /> Oferecer outra opção</Button>}

      <CrmCartao data-contract="proposta-comparativo" titulo="Hoje e depois" nota="opcional"
        acao={<Button type="button" variant="outline" size="sm" className={CRM_BOTAO} disabled={comparativo.length >= 20} onClick={() => setComparativo([...comparativo, { item: '', hoje: '', depois: '' }])}><Plus aria-hidden /> Linha</Button>}>
        {comparativo.length === 0 ? <p className="m-0 text-sm text-muted-foreground">Mostre ao cliente o que muda do sistema de hoje para o novo.</p> : (
          <Stack gap={3}>
            {comparativo.map((c, i) => (
              <div key={i} className="grid items-end gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
                {(['item', 'hoje', 'depois'] as const).map((k) => <Campo key={k} id={`c-${k}-${i}`} rotulo={{ item: 'O quê', hoje: 'Hoje', depois: 'Depois' }[k]}><Input id={`c-${k}-${i}`} maxLength={k === 'item' ? 120 : 200} value={c[k] ?? ''} onChange={(e) => setComparativo(comparativo.map((x, j) => (j === i ? { ...x, [k]: e.target.value } : x)))} /></Campo>)}
                <Button type="button" variant="ghost" size="icon" aria-label="Tirar linha" onClick={() => setComparativo(comparativo.filter((_, j) => j !== i))}><Trash2 aria-hidden /></Button>
              </div>
            ))}
          </Stack>
        )}
      </CrmCartao>

      <Inline justify="end" gap={3} wrap className="sticky bottom-0 border-t bg-background/95 py-3" data-contract="proposta-acoes">
        {(falta ?? espera) && <span id="proposta-aviso" className="text-sm text-muted-foreground">{falta ?? `Desconto acima de ${limite_desconto?.toLocaleString('pt-BR')}%: a proposta espera aprovação antes de ir ao cliente.`}</span>}
        <Button asChild variant="outline"><Link href={`/crm/negocios/${negocio.id}`}>Cancelar</Link></Button>
        <Button disabled={ocupado || falta !== null} aria-describedby={falta ? 'proposta-aviso' : undefined} type="button" onClick={salvar}>{ocupado ? 'Salvando…' : 'Salvar proposta'}</Button>
      </Inline>
      </CrmCorpo>
      </form>
  );
}

PropostaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
