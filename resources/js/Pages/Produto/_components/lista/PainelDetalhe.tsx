// Painel de detalhe do produto — `DetalheDrawer` do protótipo (produto-blade.jsx) com o conteúdo da
// janela "Ver" da lista Blade. Os dados chegam prontos de ProductController::buildProdutoDetalhe, com os
// gates da Blade: chave de preço ausente = sem permissão (nunca zero).
//
// O painel monta DENTRO do `.cockpit` (prop `container` do Sheet). Medido em produção em
// 2026-10-11: no <body>, fora do `.cockpit`, `--text`, `--text-mute`, `--border`, `--accent`,
// `--surface` e a fonte chegavam vazios — fonte do sistema, rótulos sem esmaecer, selo sem cor,
// tabelas sem linha e borda branca no rodapé. Dentro dele os tokens da fundação chegam sozinhos,
// sem redefinir nenhum (ADR UI-0013). As medidas da moldura são as do `DetalheDrawer` do protótipo.

import { useEffect, useState, type ReactNode } from 'react';
import { Pencil, Printer, X } from 'lucide-react';
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline } from '@/Components/layout';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { brl, qtdComUnidade } from './formato';
import { TIPO_ROTULO, dataBr, type LotesDoProdutoNoPainel, type ReceitaDoProdutoNoPainel, oQueE, type AbaDoDetalhe, type DetalheProdutoDados, type PrecoPropostoDoProduto, type RoteiroDoProduto } from './tipos';
import { ORIGENS_MERCADORIA } from '../origem-mercadoria';
import { nomeDoTipoDoItem, textoDaOrigem } from '../tipo-do-item';

type Aba = AbaDoDetalhe;

const qtd = (n: number) => n.toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
const dinheiro = (n: number | undefined | null) => (n === undefined || n === null ? '—' : brl(n));
/** `tax_type` do produto como a tela o chama; vazio quando o cadastro não diz. */
const tipoDeImposto = (t: string) => (t === 'inclusive' ? 'inclusivo' : t === 'exclusive' ? 'exclusivo' : '');

/** Menor e maior valor, como a faixa de preço da lista ("A – B"); um valor só quando são iguais. */
function faixa(valores: Array<number | undefined>): string {
  const v = valores.filter((n): n is number => n !== undefined);
  if (v.length === 0) return '';
  const min = Math.min(...v);
  const max = Math.max(...v);
  return min === max ? brl(min) : `${brl(min)} – ${brl(max)}`;
}

/**
 * A linha tem preço com imposto diferente do sem imposto? Sem imposto os dois são iguais e a tabela
 * mostra uma coluna só (decisão [F] 2026-10-26). Decide pelos valores que vieram: sem a permissão a
 * chave não vem e a coluna já some.
 */
type ParDePreco = { compra_exc?: number; compra_inc?: number; venda_exc?: number; venda_inc?: number };
const difere = (a: number | undefined, b: number | undefined) => a !== undefined && b !== undefined && Math.abs(a - b) >= 0.005;
const temImposto = (linhas: ParDePreco[]) => linhas.some((l) => difere(l.compra_exc, l.compra_inc) || difere(l.venda_exc, l.venda_inc));

// Tabela A da NF-e (origem da mercadoria): os mesmos nomes do campo do cadastro.
const ORIGENS = new Map(ORIGENS_MERCADORIA.map(([codigo, nome]) => [String(codigo), nome]));
const rotuloOrigem = (o: string) => (ORIGENS.has(o) ? `${o} — ${ORIGENS.get(o)}` : '');

const temNcm = (f: { ncm: string }) => !!f.ncm && f.ncm !== '0';

/**
 * A aba Fiscal começa dizendo se o produto está pronto para nota (decisão [F] 2026-10-26). Sem NCM a
 * nota não trava: sai com o NCM padrão da empresa.
 */
function ProntoParaNota({ f }: { f: { ncm: string } }) {
  return (
    <p className="pb-help mb-2.5" data-contract="produto-fiscal-pronto">
      {temNcm(f) ? (
        <>
          <span className="pb-pill combo">Pronto para nota</span> NCM preenchido.
        </>
      ) : (
        <>
          <span className="pb-pill off">Sem NCM</span> A nota sai com o NCM padrão da empresa. Se for serviço, a nota é a NFS-e, que
          não usa NCM.
        </>
      )}
    </p>
  );
}

/**
 * Texto de ajuda da aba Fiscal quando há NCM (UC-PIDX-25). Parte do protótipo, corrigido onde ele
 * afirma o que a emissão não faz: o CEST NÃO troca o CFOP da nota (a `NfeService` não lê o CEST). A
 * ordem da regra é a do simulador da Tributação: exceção do produto → regra do NCM → padrão da empresa.
 * Sem NCM, quem fala é a linha "Sem NCM" do topo da aba.
 */
function ajudaFiscal(f: { cest: string }): string {
  const base = 'O NCM escolhe a tributação da nota: primeiro a exceção do produto, depois a regra do NCM e, por fim, o padrão da empresa. Confira antes de emitir.';
  return f.cest
    ? `${base} CEST preenchido indica produto com substituição tributária; a nota não troca o CFOP sozinha — confira a regra do NCM.`
    : base;
}
// Produto único tem uma variação interna chamada DUMMY; o protótipo a mostra como "Padrão".
const nomeDaVariacao = (n: string | null | undefined) => (!n || n === 'DUMMY' ? 'Padrão' : n);

// Cores do rodapé no protótipo (`.os-btn` em styles.css), só neste painel — o `Button` do DS fica
// como está. O par `dark:` é obrigatório: no tema escuro o `outline` traz `dark:bg-input/30`, que
// venceria um `bg-…` sem prefixo. Medido em produção (biz 1, tema escuro) em 2026-10-14.
// Borda de 1px transparente no principal e no "Fechar": o `.os-btn` do protótipo tem borda em todos
// os botões, e sem ela os dois saíam 2px mais estreitos que no protótipo (medido 2026-11-30, 1440px:
// 125,5 × 127,6 e 63 × 65). Transparente mostra o fundo do próprio botão, então a cor não muda.
/** Principal: texto branco (`.os-btn.primary`). */
const BOTAO_PRINCIPAL = 'border border-transparent text-white hover:bg-[var(--accent-2)]';
/** Contorno: fundo sólido da superfície (`.os-btn`), não translúcido, e sem a sombra do `outline`
 *  (o `.os-btn` do protótipo não tem sombra; medido 2026-11-30). */
const BOTAO_CONTORNO =
  'bg-[var(--surface)] text-[var(--text)] shadow-none hover:bg-[var(--border-2)] hover:text-[var(--text)] dark:bg-[var(--surface)] dark:hover:bg-[var(--border-2)]';
/** "Fechar": texto esmaecido (`.os-btn.ghost`). */
// Botão pequeno do corpo (`os-btn sm` do protótipo): 26px de altura, 11,5px e o mesmo fundo sólido
// do contorno do rodapé. Medido em produção em 2026-11-23: com o `outline` do DS puro o fundo saía
// translúcido (`input` a 30%) em "Abrir histórico de estoque" e "Abrir no módulo Fiscal".
const BOTAO_PEQUENO = `h-[26px] px-[10px] text-[11.5px] ${BOTAO_CONTORNO}`;
const BOTAO_FECHAR ='border border-transparent text-[var(--text-dim)] hover:bg-[var(--border-2)] hover:text-[var(--text)] dark:hover:bg-[var(--border-2)]';

/** Fechar do protótipo: 28×28, raio 6, esmaecido. */
function Fechar() {
  return (
    <SheetClose asChild>
      <Button
        variant="ghost"
        size="icon"
        aria-label="Fechar painel"
        className="ml-auto size-7 rounded-md text-[var(--text-mute)] hover:bg-[var(--bg-2)] hover:text-[var(--text)]"
      >
        <X size={16} aria-hidden />
      </Button>
    </SheetClose>
  );
}

/** Título de seção do protótipo (`.os-drawer-section h3`): 11px, 700, maiúsculas, esmaecido, altura de linha 1,2. */
function TituloDaSecao({ children }: { children: ReactNode }) {
  return <h3 className="mb-3 text-[11px] leading-[1.2] font-bold uppercase tracking-[0.06em] text-[var(--text-mute)]">{children}</h3>;
}

// Faixa do código + selo + fechar: a do `Drawer` do DS no protótipo (padding 14px 18px e
// `border-bottom: 1px solid var(--border)`). A borda é a linha entre a faixa e o título; sem ela a
// faixa compensava com 15px embaixo. Altura igual nos dois: 14 + 28 + 14 + 1 = 57px.
const TOPO = 'border-b border-[var(--border)] pt-[14px] pr-[18px] pb-[14px] pl-[19px]';

/**
 * Os 3 indicadores da aba Estoque do protótipo (`.pb-kpi`, 3 colunas). Nada é calculado aqui: os
 * totais chegam somados do servidor (`estoque_totais`, a soma das linhas da tabela logo abaixo, pela
 * mesma função do rodapé do relatório de estoque). Valor null = sem permissão de ver valores do
 * estoque — aparece "—", nunca zero. A legenda do custo diz o que o campo é (preço pago nas
 * compras); o protótipo dizia "preço de compra padrão", que não é a conta do relatório.
 */
function IndicadoresDoEstoque({ d }: { d: DetalheProdutoDados }) {
  const t = d.estoque_totais;
  if (!t) return null;
  const unidade = d.dados.unidade_curta || d.dados.unidade;
  const legendaDoEstoque = [unidade, d.dados.alerta === null ? '' : `alerta em ${qtd(d.dados.alerta)}`].filter(Boolean).join(' · ');
  const semPermissao = 'sem permissão para ver valores do estoque';
  return (
    <Grid cols={3} className="gap-[10px]" data-contract="produto-detalhe-estoque-indicadores">
      <div className="pb-kpi">
        <small>Estoque atual</small>
        <b>{qtd(t.estoque)}</b>
        <div className="ln">{legendaDoEstoque || '—'}</div>
      </div>
      <div className="pb-kpi">
        <small>Valor pelo custo</small>
        <b>{dinheiro(t.valor_compra)}</b>
        <div className="ln">{t.valor_compra === null ? semPermissao : 'pelo preço pago nas compras'}</div>
      </div>
      <div className="pb-kpi">
        <small>Valor pela venda</small>
        <b>{dinheiro(t.valor_venda)}</b>
        <div className="ln">{t.lucro_potencial === null ? semPermissao : `lucro potencial ${brl(t.lucro_potencial)}`}</div>
      </div>
    </Grid>
  );
}

/**
 * Imagens das variações / dos itens — `variation_images` da janela "Ver" da Blade, que as punha numa
 * coluna da tabela. Aqui ficam numa seção à parte: medido em produção em 2026-10-14, a tabela da
 * composição com todas as colunas da Blade chegaria a 973 px num painel de 779 px.
 */
function ImagensDasVariacoes({ titulo, itens }: { titulo: string; itens: Array<{ nome: string; imagens: string[] }> }) {
  const comImagem = itens.filter((i) => i.imagens.length > 0);
  if (comImagem.length === 0) return null;
  return (
    <section aria-label={titulo} className="mt-[18px]" data-contract="produto-detalhe-imagens">
      <TituloDaSecao>{titulo}</TituloDaSecao>
      <Inline gap={3} wrap align="start">
        {comImagem.flatMap((i) =>
          i.imagens.map((url, n) => (
            <figure key={`${i.nome}-${n}-${url}`} className="m-0 w-[88px]">
              <img
                src={url}
                alt={`Imagem ${n + 1} de ${i.nome}`}
                loading="lazy"
                className="size-[88px] rounded-[8px] border border-[var(--border)] object-cover"
              />
              <figcaption className="mt-1 truncate text-[11px]" style={{ color: 'var(--text-mute)' }} title={i.nome}>
                {i.nome}
              </figcaption>
            </figure>
          )),
        )}
      </Inline>
    </section>
  );
}

/**
 * Preço da própria composição. A Blade mostrava o "Preço de venda padrão" (com imposto) abaixo da
 * tabela; o protótipo, o preço sem imposto e o % de lucro. Vêm os dois preços e o %, com os gates
 * das variações (sem permissão a chave não vem e a linha some).
 */
function PrecoDaComposicao({ v }: { v: DetalheProdutoDados['variacoes'][number] | undefined }) {
  if (!v || (v.venda_exc === undefined && v.venda_inc === undefined)) return null;
  // Primeiro o preço que a venda cobra (com imposto); o sem imposto só quando é diferente.
  return (
    <p className="pb-help" data-contract="produto-detalhe-preco-composicao">
      Preço de venda padrão da composição: <b>{dinheiro(v.venda_inc)}</b>
      {difere(v.venda_exc, v.venda_inc) && <> (sem imposto {dinheiro(v.venda_exc)})</>}
      {v.lucro_percentual !== undefined && <> · % de lucro {qtd(v.lucro_percentual)} %</>}
    </p>
  );
}

/**
 * Preços propostos pela compra recebida que aguardam aprovação (UC-PIDX-28 · UC-FLX-17). Só aviso:
 * aprovar e recusar ficam no detalhe da compra (US-COM-028), porque a consulta não altera preço
 * (charter, Automation Anti-hooks). O link só vem para quem pode abrir a compra.
 */
function PrecosPropostos({ itens, irPara }: { itens: PrecoPropostoDoProduto[]; irPara: (url: string) => void }) {
  if (itens.length === 0) return null;
  return (
    <section aria-label="Preço proposto pela compra" style={{ gridColumn: '1 / -1' }} data-contract="produto-detalhe-precos-propostos">
      <TituloDaSecao>Preço proposto pela compra</TituloDaSecao>
      <table className="pb-tbl">
        <caption className="sr-only">Preços propostos aguardando aprovação</caption>
        <thead>
          <tr>
            <th>Variação</th>
            <th className="r">Preço atual</th>
            <th className="r">Proposto</th>
            <th>Compra</th>
            <th aria-label="Abrir a compra" />
          </tr>
        </thead>
        <tbody>
          {itens.map((p) => (
            <tr key={p.id}>
              <td>{nomeDaVariacao(p.variacao)}</td>
              <td className="r">{brl(p.preco_atual)}</td>
              <td className="r">
                <b>{brl(p.preco_proposto)}</b>
              </td>
              <td>
                {[p.compra_ref, p.compra_data && p.compra_data.split('-').reverse().join('/')].filter(Boolean).join(' · ') || '—'}
              </td>
              <td className="r">
                {p.compra_url && (
                  <Button variant="outline" size="sm" className={BOTAO_CONTORNO} onClick={() => irPara(p.compra_url as string)}>
                    Abrir a compra
                  </Button>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      <p className="pb-help">
        Aguardando aprovação. Aprove ou recuse no detalhe da compra.
        {itens.some((p) => p.preco_mudou) && ' O preço de alguma variação mudou depois da proposta: essa só pode ser recusada.'}
      </p>
    </section>
  );
}

/**
 * Roteiro de produção do produto, na ordem das etapas, com o posto e o setor de cada uma (UC-PIDX-29 ·
 * UC-FLX-07 · UC-FLX-08). O responsável não aparece: ele é escolhido na OS, entre os operadores do
 * posto (US-PCP-030).
 */
/**
 * UC-PIDX-48 (D-29): a receita da Fabricação, só leitura — insumos, quantidades, custo e margem, com
 * "Abrir receita" na Fabricação, que é onde ela se edita. Nada é calculado aqui: os números chegam do
 * servidor, pela mesma conta da tela de Receitas.
 */
function ReceitaDoProdutoSecao({ r, irPara }: { r: ReceitaDoProdutoNoPainel; irPara: (url: string) => void }) {
  const semPermissao = 'sem permissão para ver o custo';
  return (
    <div className="space-y-3" data-contract="produto-detalhe-receita">
      <TituloDaSecao>{`Receita: ${r.nome}`}</TituloDaSecao>
      <p className="pb-help">{`Rende ${qtd(r.rendimento)}${r.unidade ? ` ${r.unidade}` : ''}. A receita se edita na Fabricação.`}</p>
      <Grid cols={3} className="gap-[10px]">
        <div className="pb-kpi">
          <small>Custo da receita</small>
          <b>{dinheiro(r.custo_total)}</b>
          <div className="ln">{r.custo_total === null ? semPermissao : 'insumos e custo de produção'}</div>
        </div>
        <div className="pb-kpi">
          <small>Custo por unidade</small>
          <b>{dinheiro(r.custo_unitario)}</b>
          <div className="ln">{r.custo_unitario === null ? semPermissao : 'custo da receita ÷ rendimento'}</div>
        </div>
        <div className="pb-kpi">
          <small>Margem</small>
          <b>{r.margem === null ? '—' : `${r.margem.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`}</b>
          <div className="ln">{r.margem === null ? semPermissao : 'a mesma da tela de Receitas'}</div>
        </div>
      </Grid>
      {r.insumos.length === 0 ? (
        <p className="pb-help">A receita não tem insumos cadastrados.</p>
      ) : (
        <table className="pb-tbl">
          <caption className="sr-only">Insumos da receita</caption>
          <thead>
            <tr>
              <th>Insumo</th>
              <th>SKU</th>
              <th className="r">Qtd</th>
            </tr>
          </thead>
          <tbody>
            {r.insumos.map((i, n) => (
              <tr key={`${n}-${i.sku}`}>
                <td>
                  <b>{i.nome}</b>
                </td>
                <td className="m">{i.sku}</td>
                <td className="r">{qtdComUnidade(i.quantidade, i.unidade)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {r.link && (
        <Button variant="outline" size="sm" className={BOTAO_PEQUENO} onClick={() => irPara(r.link as string)}>
          Abrir receita
        </Button>
      )}
    </div>
  );
}

/**
 * UC-PIDX-49 (CV3): os lotes do produto que têm saldo (numa comunicação visual, cada rolo é um lote), com o
 * botão que abre o relatório de Lotes já filtrado no produto, onde ficam os lotes zerados e o rastreio do
 * lote por OS. Nada é calculado aqui: o saldo é o do relatório.
 */
function LotesDoProdutoSecao({ l, irPara }: { l: LotesDoProdutoNoPainel; irPara: (url: string) => void }) {
  const comVariacao = l.lotes.some((x) => x.variacao !== null);
  return (
    <div className="space-y-3" data-contract="produto-detalhe-lotes">
      <TituloDaSecao>Lotes com saldo</TituloDaSecao>
      <table className="pb-tbl">
        <caption className="sr-only">Lotes do produto com saldo</caption>
        <thead>
          <tr>
            <th>Lote</th>
            {comVariacao && <th>Variação</th>}
            <th>Validade</th>
            <th className="r">Saldo</th>
          </tr>
        </thead>
        <tbody>
          {l.lotes.map((x) => (
            <tr key={`${x.variacao ?? ''}-${x.lote}`}>
              <td className="m">{x.lote}</td>
              {comVariacao && <td>{x.variacao ?? '—'}</td>}
              <td>
                {x.validade || '—'} {x.vencido && <span className="pb-pill off">Vencido</span>}
              </td>
              <td className="r">{qtdComUnidade(x.estoque, x.unidade)}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {l.mais && <p className="pb-help">Há mais lotes com saldo. O relatório mostra todos.</p>}
      <Button variant="outline" size="sm" className={BOTAO_PEQUENO} onClick={() => irPara(l.link)}>
        Abrir no relatório de Lotes
      </Button>
    </div>
  );
}

function RoteiroDoProdutoSecao({ r }: { r: RoteiroDoProduto }) {
  return (
    <div data-contract="produto-detalhe-roteiro">
      <TituloDaSecao>{`Roteiro: ${r.nome}`}</TituloDaSecao>
      {!r.ativo && <p className="pb-help">Roteiro inativo.</p>}
      {r.etapas.length === 0 ? (
        <p className="pb-help">O roteiro não tem etapas cadastradas.</p>
      ) : (
        <table className="pb-tbl">
          <caption className="sr-only">Etapas do roteiro</caption>
          <thead>
            <tr>
              <th className="r">#</th>
              <th>Etapa</th>
              <th>Posto</th>
              <th>Setor</th>
              <th className="r">Horas</th>
            </tr>
          </thead>
          <tbody>
            {r.etapas.map((e, i) => (
              <tr key={`${i}-${e.nome}`}>
                <td className="r">{i + 1}</td>
                <td>
                  {e.nome}
                  {e.opcional && <span className="text-[var(--text-mute)]"> · opcional</span>}
                  {e.paralela && <span className="text-[var(--text-mute)]"> · em paralelo</span>}
                </td>
                <td>{e.posto ?? '—'}</td>
                <td>{e.setor ?? '—'}</td>
                <td className="r">{e.horas === null ? '—' : qtd(e.horas)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      <p className="pb-help">A OS de cada venda copia estas etapas. O responsável é escolhido na OS, entre os operadores do posto.</p>
    </div>
  );
}

/** UC-PIDX-32: o método de custo da variação, com a data da última compra recebida. */
function textoMetodoCusto(m: { metodo: 'medio' | 'ultimo' | null; ultima_compra_em: string | null }): string {
  if (m.metodo === null) return 'sem método definido';
  const base = m.metodo === 'medio' ? 'custo médio' : 'última compra';
  return m.ultima_compra_em ? `${base} · ${dataBr(m.ultima_compra_em)}` : `${base} · sem compra recebida`;
}

/** UC-PIDX-31: a natureza fiscal como a tela a chama. */
function rotuloNatureza(n: { natureza: string; codigo_servico: string | null }): string {
  if (n.natureza === 'servico') return `Serviço (NFS-e)${n.codigo_servico ? ` · item ${n.codigo_servico} da LC 116` : ''}`;
  if (n.natureza === 'pendente') return 'A decidir pelo contador';
  return 'Mercadoria (NF-e)';
}

function Dt({ rotulo, valor }: { rotulo: string; valor: string | null | undefined }) {
  return (
    <div className="pb-dt">
      <span>{rotulo}</span>
      <b>{valor ? valor : '—'}</b>
    </div>
  );
}

interface Props {
  aberto: boolean;
  detalhe: DetalheProdutoDados | null | undefined;
  /**
   * Aba ativa — quem abre o painel é o dono dela. "Ver" abre em Dados, "Dados fiscais" abre em
   * Fiscal, e cada abertura recomeça na aba pedida (o painel fica montado entre uma e outra).
   */
  aba: AbaDoDetalhe;
  aoMudarAba: (aba: AbaDoDetalhe) => void;
  aoFechar: () => void;
  podeEditar: boolean;
  /** UC-PIDX-47 (#10765): só `product.armazenagem`: o rodapé leva ao Editar só com os locais. */
  podeArmazenagem?: boolean;
  podePrecos: boolean;
  /** UC-PIDX-54: a permissão da transferência de estoque (`purchase.create`). */
  podeTransferir?: boolean;
  /** A empresa emite nota (módulo Fiscal no pacote): só então a aba Fiscal existe. */
  emiteNota: boolean;
  irPara: (url: string) => void;
}

export default function PainelDetalheProduto({ aberto, detalhe: d, aba, aoMudarAba, aoFechar, podeEditar, podeArmazenagem, podePrecos, podeTransferir = false, emiteNota, irPara }: Props) {
  // O `.cockpit` é o contêiner que entrega os tokens e a fonte do Design System.
  const [cockpit, setCockpit] = useState<HTMLElement | null>(null);
  useEffect(() => setCockpit(document.querySelector<HTMLElement>('.cockpit')), []);
  const combo = d?.tipo === 'combo';
  const custo = (d?.variacoes ?? []).some((v) => v.compra_exc !== undefined);
  const venda = (d?.variacoes ?? []).some((v) => v.venda_exc !== undefined);
  const lucro = (d?.variacoes ?? []).some((v) => v.lucro_percentual !== undefined);
  // UC-PIDX-32: só quando a empresa gravou a regra de custo (o servidor manda o campo).
  const metodoCusto = (d?.variacoes ?? []).some((v) => v.custo_metodo !== undefined);
  const grupos = d?.variacoes[0]?.grupos ?? [];
  // Imposto não é segredo (sai impresso na nota), então nada aqui depende de permissão; aparece onde
  // é útil (decisão [F] 2026-10-26): junto do preço na aba Dados, e as tabelas só separam "sem" e
  // "com imposto" quando os dois valores diferem.
  const variacoesComImposto = temImposto(d?.variacoes ?? []);
  const itensComImposto = temImposto(d?.composicao ?? []);
  // UC-PIDX-54: "Transferir" por local na aba Estoque — mesmas regras do item do menu da linha
  // (UC-PIDX-52): a permissão, estoque controlado, não é kit (D-30) nem excluído.
  const transfere = !!d && podeTransferir && !d.excluido && d.dados.controla_estoque && !combo;

  const abas = d
    ? [
        { key: 'dados', label: 'Dados', href: '#' },
        combo
          ? { key: 'composicao', label: 'Composição', href: '#', badge: d.composicao.length }
          : { key: 'variacoes', label: 'Variações', href: '#', badge: d.variacoes.length },
        // Produto que não controla estoque também tem a aba, com o aviso (protótipo). Sem a
        // permissão de ver o relatório de estoque, a aba segue fora.
        ...(d.estoque !== null || !d.dados.controla_estoque ? [{ key: 'estoque', label: 'Estoque', href: '#' }] : []),
        // UC-PIDX-49 (CV3): só aparece quando o produto tem lote com saldo.
        ...(d.lotes && d.lotes.lotes.length > 0 ? [{ key: 'lotes', label: 'Lotes', href: '#', badge: d.lotes.lotes.length }] : []),
        // UC-PIDX-48 (D-29): só aparece quando o produto tem receita na Fabricação.
        ...(d.receitas && d.receitas.length > 0
          ? [{ key: 'receita', label: 'Receita', href: '#', badge: d.receitas.reduce((n, r) => n + r.insumos.length, 0) }]
          : []),
        // UC-PIDX-29: só aparece quando o produto tem roteiro de produção.
        ...(d.roteiro ? [{ key: 'roteiro', label: 'Roteiro', href: '#', badge: d.roteiro.etapas.length }] : []),
        // NCM, CEST, CFOP e origem só servem a quem emite nota: a mesma regra do botão "Abrir no
        // módulo Fiscal" (módulo no pacote). Quem vende sem nota não vê a aba.
        ...(emiteNota ? [{ key: 'fiscal', label: 'Fiscal', href: '#' }] : []),
        { key: 'prateleira', label: 'Prateleira', href: '#' },
      ]
    : [];
  const abaAtiva: Aba = abas.some((a) => a.key === aba) ? aba : 'dados';

  return (
    <Sheet open={aberto} onOpenChange={(v) => !v && aoFechar()}>
      {/* `pb-root` de novo: o conteúdo fica fora do `.pb-root` da lista e perderia o escopo do bundle
          (lápide §5 2026-07-10 — re-aplicar o wrapper no conteúdo do portal). */}
      <SheetContent
        side="right"
        container={cockpit}
        showCloseButton={false}
        className="pb-root w-[820px] max-w-[95vw] gap-0 border-[var(--border)] bg-[var(--surface)] p-0 leading-[1.45] text-[var(--text)] sm:max-w-[820px]"
      >
        {!d ? (
          <div aria-busy="true">
            <Inline className={TOPO}>
              <Fechar />
            </Inline>
            <SheetTitle className="sr-only">Carregando produto</SheetTitle>
            <div className="space-y-3 px-5 pb-6">
              <Skeleton className="h-6 w-2/3" />
              <Skeleton className="h-4 w-1/2" />
              <Skeleton className="h-40 w-full" />
            </div>
          </div>
        ) : (
          <>
            <Inline className={TOPO}>
              <Inline wrap gap={2}>
                <span className="font-mono text-[11px] uppercase tracking-[0.06em] text-[var(--text-dim)]">{d.sku}</span>
                {/* UC-PIDX-46: o "O que é" no lugar do tipo do cadastro (a cor do selo segue a do tipo). */}
                <span className={`pb-pill ${d.tipo}`} title={`O que é · cadastro: ${TIPO_ROTULO[d.tipo] ?? d.tipo}`} data-contract="produto-detalhe-o-que-e">
                  {oQueE(d.uso, d.tipo, d.variacoes.length, d.composicao.length)}
                </span>
                {d.excluido ? <span className="pb-pill off">Excluído</span> : d.inativo && <span className="pb-pill off">Inativo</span>}
              </Inline>
              <Fechar />
            </Inline>
            <SheetHeader className="gap-1 pt-4 pr-[18px] pb-4 pl-[19px]">
              <SheetTitle className="text-[17px] leading-[1.3] font-semibold tracking-[-0.01em] text-[var(--text)]">{d.nome}</SheetTitle>
              <SheetDescription className="text-[12.5px] leading-[1.45] text-[var(--text-dim)]">
                {[d.dados.categoria, d.dados.subcategoria, d.dados.marca, d.dados.unidade && `unidade ${d.dados.unidade_curta || d.dados.unidade}`]
                  .filter(Boolean)
                  .join(' · ')}
              </SheetDescription>
            </SheetHeader>

            {/* Abas com 39px, a altura da faixa do protótipo (o componente compartilhado tem 36), e as
                cores de texto e do contador do protótipo (`tone="prototype"`, só neste painel). */}
            <div className="border-b border-[var(--border)] bg-[var(--bg)] px-3 [&_a]:h-[39px]">
              <PageHeaderTabs
                density="compact"
                tone="prototype"
                activeGhostKey={abaAtiva}
                onGhostChange={(k) => aoMudarAba(k as Aba)}
                ghosts={abas}
              />
            </div>

            {/* Corpo com o fundo mais escuro do protótipo (`--bg-2`), abaixo do cabeçalho e do rodapé em
                `--surface`: sem ele o corpo herdava o `--surface` e os cartões e a caixa "Sem imagem"
                sumiam no fundo. Medido em produção, tema escuro, 2026-10-15. */}
            <div className="flex-1 overflow-y-auto bg-[var(--bg-2)] px-5 py-4" data-contract="produto-detalhe">
              {abaAtiva === 'dados' && (
                <Grid gap={4} className="grid-cols-[1fr_168px]">
                  <div className="pb-drawer-grid">
                    {/* O preço que a venda cobra, com nota ou sem: o com imposto (`sell_price_inc_tax`).
                        É o que o vendedor informa ao cliente. O sem imposto e o imposto só aparecem
                        quando o produto tem imposto. */}
                    {venda && <Dt rotulo="Preço de venda" valor={faixa(d.variacoes.map((v) => v.venda_inc))} />}
                    {venda && variacoesComImposto && <Dt rotulo="Preço sem imposto" valor={faixa(d.variacoes.map((v) => v.venda_exc))} />}
                    {d.dados.imposto && (
                      <Dt rotulo="Imposto aplicável" valor={[d.dados.imposto, tipoDeImposto(d.dados.tipo_imposto)].filter(Boolean).join(' · ')} />
                    )}
                    <Dt rotulo="SKU" valor={d.sku} />
                    {/* UC-PIDX-57: os códigos que o produto já teve, com a data da troca quando houver. */}
                    {(d.dados.codigos_anteriores ?? []).length > 0 && (
                      <div data-contract="produto-detalhe-codigos-anteriores">
                        <Dt
                          rotulo="Códigos anteriores"
                          valor={(d.dados.codigos_anteriores ?? [])
                            .map((c) => (c.trocado_em ? `${c.codigo} (até ${dataBr(c.trocado_em)})` : c.codigo))
                            .join(', ')}
                        />
                      </div>
                    )}
                    <Dt rotulo="Tipo de código de barras" valor={d.dados.codigo_de_barras} />
                    <Dt rotulo="Unidade" valor={d.dados.unidade} />
                    <Dt rotulo="Marca" valor={d.dados.marca} />
                    <Dt rotulo="Categoria" valor={d.dados.categoria} />
                    <Dt rotulo="Subcategoria" valor={d.dados.subcategoria} />
                    <Dt rotulo="Peso" valor={d.dados.peso} />
                    <Dt rotulo="Gerenciar estoque" valor={d.dados.controla_estoque ? 'Sim' : 'Não'} />
                    <Dt rotulo="Quantidade de alerta" valor={d.dados.alerta === null ? '' : qtd(d.dados.alerta)} />
                    <Dt
                      rotulo="Expira em"
                      valor={
                        d.dados.validade
                          ? `${qtd(d.dados.validade.periodo)} ${d.dados.validade.tipo === 'days' ? 'dias' : 'meses'}`
                          : 'Não aplicável'
                      }
                    />
                    <Dt rotulo="Disponível nos locais" valor={d.dados.locais.join(', ') || 'Nenhum'} />
                    <Dt rotulo="Não para venda" valor={d.dados.nao_para_venda ? 'Sim' : 'Não'} />
                    <Dt rotulo="Garantia" valor={d.dados.garantia} />
                    {d.dados.tempo_preparo !== null && <Dt rotulo="Tempo de preparo" valor={`${d.dados.tempo_preparo} min`} />}
                    {/* UC-PIDX-56: o tipo do item e, só quando o produto veio do Delphi, como o tipo era lá. */}
                    <Dt rotulo="Tipo do item" valor={nomeDoTipoDoItem(d.dados.tipo_item)} />
                    {textoDaOrigem(d.dados.tipo_origem) && (
                      <div data-contract="produto-detalhe-tipo-origem">
                        <Dt rotulo="Veio do Delphi como" valor={textoDaOrigem(d.dados.tipo_origem)} />
                      </div>
                    )}
                    {d.dados.campos.map((c, i) => (
                      <Dt key={i} rotulo={c.rotulo || 'Campo personalizado'} valor={c.valor} />
                    ))}
                  </div>
                  {d.imagem ? (
                    <img
                      src={d.imagem}
                      alt={"Imagem de " + d.nome}
                      className="size-[168px] rounded-[10px] border border-[var(--border)] object-cover"
                    />
                  ) : (
                    <div className="pb-img">Sem imagem</div>
                  )}
                  {venda && variacoesComImposto && (
                    <p className="pb-help" style={{ gridColumn: '1 / -1' }} data-contract="produto-detalhe-preco-cobrado">
                      O preço de venda já inclui o imposto aplicável. É o valor que a venda cobra, com nota ou sem.
                    </p>
                  )}
                  {d.dados.descricao && (
                    <p className="text-[12.5px] leading-relaxed text-[var(--text-dim)]" style={{ gridColumn: '1 / -1' }}>
                      {d.dados.descricao}
                    </p>
                  )}
                  <PrecosPropostos itens={d.precos_propostos ?? []} irPara={irPara} />
                </Grid>
              )}

              {abaAtiva === 'lotes' && d.lotes && <LotesDoProdutoSecao l={d.lotes} irPara={irPara} />}

              {abaAtiva === 'receita' && (d.receitas ?? []).map((r) => <ReceitaDoProdutoSecao key={r.sku} r={r} irPara={irPara} />)}

              {abaAtiva === 'roteiro' && d.roteiro && <RoteiroDoProdutoSecao r={d.roteiro} />}

              {abaAtiva === 'variacoes' && (
                <div>
                  <TituloDaSecao>Variações</TituloDaSecao>
                  <table className="pb-tbl">
                    <caption className="sr-only">Variações e preços</caption>
                    <thead>
                      <tr>
                        <th>Variação</th>
                        <th>SKU</th>
                        {custo && variacoesComImposto && <th className="r">Compra sem imposto</th>}
                        {custo && <th className="r">{variacoesComImposto ? 'Compra com imposto' : 'Compra'}</th>}
                        {metodoCusto && <th>Método do custo</th>}
                        {lucro && <th className="r">% lucro</th>}
                        {venda && variacoesComImposto && <th className="r">Venda sem imposto</th>}
                        {venda && <th className="r">{variacoesComImposto ? 'Venda com imposto' : 'Venda'}</th>}
                      </tr>
                    </thead>
                    <tbody>
                      {d.variacoes.map((v) => (
                        <tr key={v.sku}>
                          <td>{nomeDaVariacao(v.nome)}</td>
                          <td className="m">{v.sku}</td>
                          {custo && variacoesComImposto && <td className="r">{dinheiro(v.compra_exc)}</td>}
                          {custo && <td className="r">{dinheiro(v.compra_inc)}</td>}
                          {metodoCusto && <td data-contract="produto-detalhe-metodo-custo">{v.custo_metodo ? textoMetodoCusto(v.custo_metodo) : '—'}</td>}
                          {lucro && <td className="r">{v.lucro_percentual === undefined ? '—' : `${qtd(v.lucro_percentual)} %`}</td>}
                          {venda && variacoesComImposto && <td className="r">{dinheiro(v.venda_exc)}</td>}
                          {venda && <td className="r">{dinheiro(v.venda_inc)}</td>}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  {grupos.length > 0 && (
                    <div className="mt-[18px]">
                      <TituloDaSecao>Preços por grupo</TituloDaSecao>
                    </div>
                  )}
                  {grupos.length > 0 && (
                    <table className="pb-tbl">
                      <caption className="sr-only">Preços por grupo</caption>
                      <thead>
                        <tr>
                          <th>Variação</th>
                          {grupos.map((g) => (
                            <th key={g.grupo} className="r">
                              {g.grupo}
                            </th>
                          ))}
                        </tr>
                      </thead>
                      <tbody>
                        {d.variacoes.map((v) => (
                          <tr key={v.sku}>
                            <td>{nomeDaVariacao(v.nome)}</td>
                            {v.grupos.map((g) => (
                              <td key={g.grupo} className="r">
                                {dinheiro(g.preco)}
                              </td>
                            ))}
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  )}
                  <ImagensDasVariacoes
                    titulo="Imagens das variações"
                    itens={d.variacoes.map((v) => ({ nome: nomeDaVariacao(v.nome), imagens: v.imagens }))}
                  />
                  {!custo && !venda && <p className="pb-help">Os preços aparecem para quem tem permissão de vê-los.</p>}
                </div>
              )}

              {abaAtiva === 'composicao' && (
                <div className="space-y-3">
                  <TituloDaSecao>Composição</TituloDaSecao>
                  <table className="pb-tbl">
                    <caption className="sr-only">Composição</caption>
                    <thead>
                      <tr>
                        <th>Produto</th>
                        <th>SKU</th>
                        <th className="r">Qtd</th>
                        {custo && <th className="r">{itensComImposto ? 'Compra sem imposto' : 'Compra'}</th>}
                        {custo && <th className="r">{itensComImposto ? 'Total sem imposto' : 'Total'}</th>}
                      </tr>
                    </thead>
                    <tbody>
                      {d.composicao.map((c) => (
                        <tr key={c.sku}>
                          <td>
                            <b>{c.nome}</b>
                          </td>
                          <td className="m">{c.sku}</td>
                          <td className="r">{qtdComUnidade(c.quantidade, c.unidade)}</td>
                          {custo && <td className="r">{dinheiro(c.compra_exc)}</td>}
                          {custo && <td className="r">{dinheiro(c.total_exc)}</td>}
                        </tr>
                      ))}
                    </tbody>
                    {custo && d.composicao_total_exc !== null && (
                      <tfoot>
                        <tr>
                          <td colSpan={4}>
                            <b>Total líquido</b>
                          </td>
                          <td className="r">
                            <b>{dinheiro(d.composicao_total_exc)}</b>
                          </td>
                        </tr>
                      </tfoot>
                    )}
                  </table>
                  {/* UC-PIDX-40: o saldo do kit sai do componente mais escasso. */}
                  {d.kits_por_local && d.kits_por_local.length > 0 && (
                    <div className="pt-[6px]" data-contract="produto-detalhe-kits">
                      <TituloDaSecao>Quantos kits dá para vender</TituloDaSecao>
                      <table className="pb-tbl">
                        <caption className="sr-only">Kits disponíveis por local</caption>
                        <thead>
                          <tr>
                            <th>Local</th>
                            <th className="r">Kits</th>
                            <th>Limita</th>
                          </tr>
                        </thead>
                        <tbody>
                          {d.kits_por_local.map((k) => (
                            <tr key={k.local}>
                              <td>{k.local}</td>
                              <td className={'r' + (k.kits === 0 ? ' font-semibold text-[var(--neg)]' : '')}>
                                {k.kits} {k.kits === 1 ? 'kit' : 'kits'}
                              </td>
                              <td>{k.limita}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                  <PrecoDaComposicao v={d.variacoes[0]} />
                  {(custo || venda) && d.composicao.length > 0 && (
                    <div className="pt-[6px]">
                      <TituloDaSecao>Preços dos itens</TituloDaSecao>
                      <table className="pb-tbl">
                        <caption className="sr-only">Preços dos itens da composição</caption>
                        <thead>
                          <tr>
                            <th>Item</th>
                            {custo && <th className="r">{itensComImposto ? 'Compra com imposto' : 'Compra'}</th>}
                            {lucro && <th className="r">% lucro</th>}
                            {venda && itensComImposto && <th className="r">Venda sem imposto</th>}
                            {venda && <th className="r">{itensComImposto ? 'Venda com imposto' : 'Venda'}</th>}
                          </tr>
                        </thead>
                        <tbody>
                          {d.composicao.map((c) => (
                            <tr key={c.sku}>
                              <td>{c.nome}</td>
                              {custo && <td className="r">{dinheiro(c.compra_inc)}</td>}
                              {lucro && <td className="r">{c.lucro_percentual === undefined ? '—' : `${qtd(c.lucro_percentual)} %`}</td>}
                              {venda && itensComImposto && <td className="r">{dinheiro(c.venda_exc)}</td>}
                              {venda && <td className="r">{dinheiro(c.venda_inc)}</td>}
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                  <ImagensDasVariacoes titulo="Imagens dos itens" itens={d.composicao.map((c) => ({ nome: c.nome, imagens: c.imagens }))} />
                </div>
              )}

              {abaAtiva === 'estoque' && d.estoque !== null && (
                <div className="space-y-3">
                  <TituloDaSecao>Detalhes de estoque</TituloDaSecao>
                  <IndicadoresDoEstoque d={d} />
                  {/* Espaços do protótipo: tabela → texto 10px, texto → botão 16px. */}
                  <table className="pb-tbl mb-[10px]">
                    <caption className="sr-only">Estoque por local</caption>
                    <thead>
                      <tr>
                        <th>Local</th>
                        {d.tipo === 'variable' && <th>Variação</th>}
                        <th className="r">Saldo</th>
                        <th className="r">Alerta</th>
                        <th className="r">Vendido</th>
                        <th>Situação</th>
                        {transfere && <th><span className="sr-only">Ação</span></th>}
                      </tr>
                    </thead>
                    <tbody>
                      {d.estoque.map((e, i) => (
                        <tr key={`${e.sku}-${e.local}-${i}`}>
                          <td>{e.local || '—'}</td>
                          {d.tipo === 'variable' && <td>{e.variacao}</td>}
                          <td className="r">
                            <span className={`pb-stock${e.alerta ? ' low' : ''}`}>
                              {e.estoque === null ? '--' : qtdComUnidade(e.estoque, e.unidade)}
                            </span>
                          </td>
                          <td className="r">{d.dados.alerta === null ? '—' : qtd(d.dados.alerta)}</td>
                          {/* O "Total vendido" do Relatório de estoque para este local (vendas finalizadas
                              menos devoluções), que o servidor já manda na linha — nenhuma conta aqui. */}
                          <td className="r"><span className="pb-stock">{qtdComUnidade(e.vendido, e.unidade)}</span></td>
                          <td>{e.alerta ? <span className="pb-pill off">Repor</span> : <span className="pb-pill combo">Suficiente</span>}</td>
                          {transfere && (
                            <td>
                              {/* UC-PIDX-54: só de um local com saldo — sem saldo a transferência não aceita a linha. */}
                              {e.local_id && (e.estoque ?? 0) > 0 && (
                                <Button
                                  variant="outline"
                                  size="sm"
                                  className={BOTAO_PEQUENO}
                                  aria-label={`Transferir de ${e.local}`}
                                  onClick={() => irPara(`/stock-transfers/create?produto=${d.id}&origem=${e.local_id}`)}
                                >
                                  Transferir
                                </Button>
                              )}
                            </td>
                          )}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <p className="pb-help mb-4">Saldo e vendido por local, os mesmos de Relatórios → Estoque. O histórico completo fica em Histórico de estoque.</p>
                  {/* UC-PIDX-41 (D8): giro e últimas compras. Os números vêm prontos do servidor. */}
                  {d.vendido_90_dias != null && (
                    <p className="pb-help mb-3" data-contract="produto-detalhe-giro">
                      Vendido nos últimos 90 dias: <b>{qtdComUnidade(d.vendido_90_dias, d.dados.unidade_curta)}</b>
                    </p>
                  )}
                  {d.ultimas_compras && (
                    <div className="mb-4" data-contract="produto-detalhe-ultimas-compras">
                      <TituloDaSecao>Últimas compras</TituloDaSecao>
                      {d.ultimas_compras.length === 0 ? (
                        <p className="pb-help">Nenhuma compra recebida deste produto.</p>
                      ) : (
                        <table className="pb-tbl">
                          <caption className="sr-only">Últimas compras recebidas</caption>
                          <thead>
                            <tr>
                              <th>Data</th>
                              <th>Fornecedor</th>
                              <th>Local</th>
                              <th className="r">Quantidade</th>
                              <th>Compra</th>
                            </tr>
                          </thead>
                          <tbody>
                            {d.ultimas_compras.map((c) => (
                              <tr key={c.id}>
                                <td>{dataBr(c.data)}</td>
                                <td>{c.fornecedor ?? '—'}</td>
                                <td>{c.local || '—'}</td>
                                <td className="r">{qtdComUnidade(c.quantidade, d.dados.unidade_curta)}</td>
                                <td>
                                  <button type="button" className="text-[var(--accent)] hover:underline" onClick={() => irPara(c.url)}>
                                    {c.numero || 'Abrir'}
                                  </button>
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      )}
                    </div>
                  )}
                  {/* UC-PIDX-30 (UC-FLX-19): requisição de compra aberta, do estoque mínimo ou feita à mão. */}
                  {d.requisicao && (
                    <div className="mb-4" data-contract="produto-detalhe-requisicao">
                      <p className="pb-help mb-1.5">
                        Requisição de compra <b>{d.requisicao.numero}</b> aberta em {dataBr(d.requisicao.data)}
                        {d.requisicao.fornecedor ? `, para ${d.requisicao.fornecedor}` : ''}.
                      </p>
                      <Button variant="outline" size="sm" className={BOTAO_PEQUENO} onClick={() => d.requisicao && irPara(d.requisicao.url)}>
                        Abrir a requisição
                      </Button>
                    </div>
                  )}
                  {/* Botão pequeno do protótipo (`os-btn sm`): 26px de altura, 11,5px. */}
                  <Button variant="outline" size="sm" className={BOTAO_PEQUENO} onClick={() => irPara(`/products/stock-history/${d.id}`)}>
                    Abrir histórico de estoque
                  </Button>
                </div>
              )}
              {/* Protótipo: "Este produto não gerencia estoque (enable_stock = 0) — serviços e composições
                  entram assim." Fica só a 1ª frase: o nome da coluna não diz nada a quem usa a tela, e
                  produto composto também pode controlar estoque no cadastro. */}
              {abaAtiva === 'estoque' && !d.dados.controla_estoque && (
                <div data-contract="produto-detalhe-sem-estoque">
                  <TituloDaSecao>Detalhes de estoque</TituloDaSecao>
                  <p className="pb-help">Este produto não gerencia estoque.</p>
                </div>
              )}

              {abaAtiva === 'fiscal' && <TituloDaSecao>Dados fiscais</TituloDaSecao>}
              {abaAtiva === 'fiscal' && <ProntoParaNota f={d.fiscal} />}
              {abaAtiva === 'fiscal' && (
                <div className="pb-drawer-grid">
                  <Dt rotulo="NCM" valor={d.fiscal.ncm && d.fiscal.ncm !== '0' ? d.fiscal.ncm : ''} />
                  <Dt rotulo="CEST" valor={d.fiscal.cest} />
                  <Dt rotulo="CFOP dentro do estado" valor={d.fiscal.cfop_interno} />
                  <Dt rotulo="CFOP fora do estado" valor={d.fiscal.cfop_externo} />
                  <Dt rotulo="CST / CSOSN" valor={d.fiscal.cst_csosn} />
                  <Dt rotulo="CST PIS" valor={d.fiscal.cst_pis} />
                  <Dt rotulo="CST COFINS" valor={d.fiscal.cst_cofins} />
                  <Dt rotulo="CST IPI" valor={d.fiscal.cst_ipi} />
                  {/* Origem da mercadoria (UC-PIDX-25): a do próprio produto, a mesma que vai no `orig`
                      da nota. O imposto aplicável não se repete aqui: fica junto do preço, na aba Dados. */}
                  <Dt rotulo="Origem da mercadoria" valor={rotuloOrigem(d.fiscal.origem)} />
                  {/* UC-PIDX-31: só com o módulo Fiscal. */}
                  {d.fiscal.natureza && <Dt rotulo="Natureza fiscal" valor={rotuloNatureza(d.fiscal.natureza)} />}
                </div>
              )}
              {abaAtiva === 'fiscal' && d.fiscal.natureza?.natureza === 'pendente' && (
                <p className="pb-help mt-2.5 text-[var(--warn)]" data-contract="produto-detalhe-natureza-pendente">
                  O contador ainda não decidiu se este produto é mercadoria ou serviço. A NF-e comum sai como mercadoria; a emissão
                  separada (NF-e + NFS-e) fica bloqueada até a decisão.
                </p>
              )}
              {abaAtiva === 'fiscal' && (
                <div data-contract="produto-detalhe-fiscal-ajuda">
                  {!d.fiscal.origem_por_produto && (
                    <p className="pb-help mt-2.5">
                      A origem é a mesma em todas as notas: o cadastro ainda não guarda a origem de cada produto.
                    </p>
                  )}
                  {temNcm(d.fiscal) && <p className="pb-help mt-1.5">{ajudaFiscal(d.fiscal)}</p>}
                  {d.fiscal.link_modulo && (
                    <Button
                      variant="outline"
                      size="sm"
                      className={`mt-2 ${BOTAO_PEQUENO}`}
                      onClick={() => irPara(d.fiscal.link_modulo as string)}
                    >
                      Abrir no módulo Fiscal
                    </Button>
                  )}
                </div>
              )}

              {abaAtiva === 'prateleira' && <TituloDaSecao>Detalhes de prateleira</TituloDaSecao>}
              {abaAtiva === 'prateleira' &&
                (d.prateleiras.linhas.length === 0 ? (
                  <p className="pb-help">Nenhuma prateleira cadastrada para este produto.</p>
                ) : (
                  <table className="pb-tbl">
                    <caption className="sr-only">Prateleiras por local</caption>
                    <thead>
                      <tr>
                        <th>Local</th>
                        {d.prateleiras.colunas.prateleira && <th>Prateleira</th>}
                        {d.prateleiras.colunas.fileira && <th>Fileira</th>}
                        {d.prateleiras.colunas.posicao && <th>Posição</th>}
                      </tr>
                    </thead>
                    <tbody>
                      {d.prateleiras.linhas.map((r, i) => (
                        <tr key={`${r.local}-${i}`}>
                          <td>{r.local}</td>
                          {d.prateleiras.colunas.prateleira && <td className="m">{r.prateleira || '—'}</td>}
                          {d.prateleiras.colunas.fileira && <td className="m">{r.fileira || '—'}</td>}
                          {d.prateleiras.colunas.posicao && <td className="m">{r.posicao || '—'}</td>}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                ))}
            </div>

            <SheetFooter className="mt-0 flex-row flex-wrap justify-end gap-2 border-t border-[var(--border)] px-[18px] py-3 [&_button]:h-[30px] [&_button]:px-3 [&_button]:text-[12.5px]">
              {/* UC-PIDX-45: excluído não se edita aqui — restaura primeiro (decisão [F] 2026-11-11). */}
              {/* Ícones 13px como no protótipo (`<Ic size={13}>`). Só o `size={13}` do lucide não basta:
                  ele vira atributo `width`, e a regra `[&_svg:not([class*='size-'])]:size-4` do `Button`
                  vence o atributo e desenhava 16px. A classe `size-[13px]` tira o ícone daquela regra. */}
              {podeEditar && !d.excluido && (
                <Button size="sm" className={BOTAO_PRINCIPAL} onClick={() => irPara(`/products/${d.id}/edit`)}>
                  <Pencil size={13} className="size-[13px]" aria-hidden /> Editar produto
                </Button>
              )}
              {!podeEditar && podeArmazenagem && !d.excluido && d.dados.controla_estoque && (
                <Button size="sm" className={BOTAO_PRINCIPAL} onClick={() => irPara(`/products/${d.id}/edit`)}>
                  <Pencil size={13} className="size-[13px]" aria-hidden /> Locais de armazenagem
                </Button>
              )}
              {/* Sem "Comprar": a consulta não é a tela de compras (decisão [F] 2026-10-26, UC-PIDX-11). */}
              {podePrecos && !d.excluido && (
                <Button variant="outline" size="sm" className={BOTAO_CONTORNO} onClick={() => irPara(`/products/add-selling-prices/${d.id}`)}>
                  Preços por grupo
                </Button>
              )}
              <Button variant="outline" size="sm" className={BOTAO_CONTORNO} onClick={() => window.print()}>
                <Printer size={13} className="size-[13px]" aria-hidden /> Imprimir
              </Button>
              <Button variant="ghost" size="sm" className={BOTAO_FECHAR} onClick={aoFechar}>
                Fechar
              </Button>
            </SheetFooter>
          </>
        )}
      </SheetContent>
    </Sheet>
  );
}
