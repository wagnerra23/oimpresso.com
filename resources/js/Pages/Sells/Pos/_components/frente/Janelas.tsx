// As janelas curtas da venda: cor e tamanho, desconto, cliente, suspender, cancelar e consultar preço.
import { useEffect, useState } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/utils';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import { campo, deCentavos, descontoPorUnidade, limiteDe, matrizDe, type Cliente, type Item, type Matriz, type Peca, type Produto } from './carrinho';
import { Botoes, CampoDaJanela, Faixa, Foto, Janela, Opcao } from './Janela';
import { acharClientes, lerProdutos, type ClienteAchado, type Onde } from './servidor';
import { brl } from '../pos';

const numero = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });

/** Cor e tamanho num toque só. */
export function EscolherPeca({ produto, noCarrinho, vendeSemSaldo, onEscolher, onFechar }: {
  produto: Produto; noCarrinho: Map<number, number>; vendeSemSaldo: boolean; onEscolher: (v: Peca) => void; onFechar: () => void;
}) {
  const m = matrizDe(produto.pecas);
  const precos = produto.pecas.map((v) => v.preco);
  const menor = Math.min(...precos);
  const umPreco = menor === Math.max(...precos);
  const sobra = (v: Peca) => limiteDe({ controla: produto.controla_estoque, saldo: v.saldo }, vendeSemSaldo) - (noCarrinho.get(v.id) ?? 0);
  const estoque = (v: Peca) => (!produto.controla_estoque ? '' : Number.isFinite(sobra(v)) ? (sobra(v) > 0 ? `${numero(sobra(v))} un` : 'sem') : `${numero(v.saldo)} un`);
  const botao = (v: Peca | undefined, rotulo: string, chave: string) => (v === undefined
    ? <span key={chave} />
    : (
      <Opcao key={chave} className="min-h-15 text-base font-semibold" disabled={sobra(v) <= 0} aria-label={`${v.nome || produto.nome}, ${estoque(v) || 'disponível'}${umPreco ? '' : `, ${brl.format(v.preco)}`}`} onClick={() => onEscolher(v)}>
        {rotulo}<small className="text-xs font-normal text-muted-foreground">{umPreco ? estoque(v) : brl.format(v.preco)}</small>
      </Opcao>
    ));
  return (
    <Janela titulo={produto.nome} larga onFechar={onFechar}>
      <Inline gap={4}>
        <Foto src={produto.foto} className="size-18 rounded-lg" />
        <span><strong className="block text-2xl font-semibold tabular-nums">{!umPreco && <small className="text-base font-normal">a partir de </small>}{brl.format(menor)}</strong>
          {produto.controla_estoque && <span className="text-sm text-muted-foreground">{numero(produto.pecas.reduce((n, v) => n + Math.max(0, v.saldo), 0))} em estoque</span>}</span>
      </Inline>
      {m ? <GradeDeCores m={m} botao={botao} /> : <Grid cols={2} gap={2} className="sm:grid-cols-3">{produto.pecas.map((v) => botao(v, v.nome || produto.nome, String(v.id)))}</Grid>}
    </Janela>
  );
}

function GradeDeCores({ m, botao }: { m: Matriz; botao: (v: Peca | undefined, rotulo: string, chave: string) => React.ReactNode }) {
  const semCor = m.cores.length === 1 && m.cores[0] === '';
  return (
    <Stack gap={2} align="stretch">
      {m.cores.map((cor) => (
        <Grid key={cor} gap={2} role="group" aria-label={cor || 'Tamanhos'} className="items-center" style={{ gridTemplateColumns: `${semCor ? '' : 'minmax(4.5rem, 7rem) '}repeat(${m.tamanhos.length}, minmax(0, 1fr))` }}>
          {!semCor && <span className="leading-tight font-medium break-words">{cor}</span>}
          {m.tamanhos.map((t) => botao(m.peca(cor, t), t, `${cor}|${t}`))}
        </Grid>
      ))}
    </Stack>
  );
}

export function DescontoDaPeca({ item, pode, onAplicar, onTirar, onFechar }: { item: Item; pode: boolean; onAplicar: (pct: number) => void; onTirar: () => void; onFechar: () => void }) {
  const [texto, setTexto] = useState(item.desconto ? item.desconto.toLocaleString('pt-BR') : '');
  const lido = parseDecimalPtBR(texto || '0');
  const pct = Number.isFinite(lido) ? Math.round(lido * 100) / 100 : -1;
  const certo = pct >= 0 && pct <= 100;
  const fica = item.quantidade * (item.preco - descontoPorUnidade({ preco: item.preco, desconto: certo ? pct : 0 }));
  return (
    <Janela titulo={item.nome} descricao={item.variacao || undefined} onFechar={onFechar} onEnviar={() => { if (certo) onAplicar(pct); }}>
      {pode && (
        <>
          <CampoDaJanela rotulo="Desconto nesta peça (%)" inputMode="decimal" autoFocus value={texto} placeholder="0" onFocus={(e) => e.currentTarget.select()} onChange={(e) => setTexto(e.target.value)} erro={certo ? undefined : 'Use um número de 0 a 100.'} />
          <Grid cols={4} gap={2}>{[0, 5, 10, 15].map((d) => <Opcao key={d} marcada={pct === d} onClick={() => setTexto(d ? String(d) : '')}>{d ? `${d}%` : 'Sem'}</Opcao>)}</Grid>
          <Faixa rotulo="Fica por" valor={brl.format(fica)} vivo />
        </>
      )}
      <Inline gap={2} align="stretch">
        <Button type="button" variant="outline" className="h-12 flex-1" onClick={onTirar}>Tirar do carrinho</Button>
        {pode && <Button type="submit" className="h-12 flex-1" disabled={!certo}>Aplicar</Button>}
      </Inline>
    </Janela>
  );
}

/** Em centavos, sempre em valor: o percentual é só um jeito de preencher. */
export function DescontoDaVenda({ soma, atual, children, onAplicar, onFechar }: { soma: number; atual: number; children?: React.ReactNode; onAplicar: (centavos: number) => void; onFechar: () => void }) {
  const [texto, setTexto] = useState(atual ? campo(atual) : '');
  const lido = parseDecimalPtBR(texto || '0');
  const valor = Number.isFinite(lido) ? Math.round(lido * 100) : -1;
  const certo = valor >= 0 && valor <= soma;
  return (
    <Janela titulo="Desconto na venda" onFechar={onFechar} onEnviar={() => { if (certo) onAplicar(valor); }}>
      <CampoDaJanela rotulo="Valor do desconto" grande autoFocus inputMode="decimal" placeholder="0,00" value={texto} onChange={(e) => setTexto(e.target.value)} erro={certo ? undefined : 'O desconto não pode passar do total.'} />
      <Grid cols={4} gap={2}>{[0, 5, 10, 15].map((d) => <Opcao key={d} onClick={() => setTexto(d ? campo(Math.round((soma * d) / 100)) : '')}>{d ? `${d}%` : 'Sem'}</Opcao>)}</Grid>
      <Faixa rotulo="Novo total" valor={deCentavos(soma - (certo ? valor : 0))} vivo />
      {children}
      <Botoes onVoltar={onFechar}><Button type="submit" className="h-12 flex-[2]" disabled={!certo}>Aplicar</Button></Botoes>
    </Janela>
  );
}

export function ClienteDaVenda({ consumidor, obrigatorio, podeCadastrar, onEscolher, onCadastrar, onFechar }: {
  consumidor: Cliente | null; /** A prazo e vale: o consumidor não serve. */ obrigatorio: boolean; podeCadastrar: boolean;
  onEscolher: (id: number) => void; onCadastrar: (nome: string) => void; onFechar: () => void;
}) {
  const [q, setQ] = useState('');
  const [achados, setAchados] = useState<{ q: string; lista: ClienteAchado[]; erro: boolean }>({ q: '', lista: [], erro: false });
  const termo = q.trim();
  useEffect(() => {
    const corta = new AbortController();
    const t = window.setTimeout(() => {
      acharClientes(termo, corta.signal).then((lista) => setAchados({ q: termo, lista, erro: false }))
        .catch(() => { if (!corta.signal.aborted) setAchados({ q: termo, lista: [], erro: true }); });
    }, termo === '' ? 0 : 250);
    return () => { window.clearTimeout(t); corta.abort(); };
  }, [termo]);
  const lista = achados.lista.filter((c) => c.id !== consumidor?.id);
  const pronto = achados.q === termo;
  return (
    <Janela
      titulo="Cliente" descricao={obrigatorio ? 'Escolha quem vai ficar devendo.' : undefined} onFechar={onFechar}
      onEnviar={() => { const primeiro = lista[0]; if (pronto && termo && primeiro) onEscolher(primeiro.id); }}
    >
      <CampoDaJanela rotulo="Nome, telefone ou CPF" autoFocus value={q} onChange={(e) => setQ(e.target.value)} />
      <ul className="max-h-80 divide-y divide-border overflow-y-auto" aria-busy={!pronto}>
        {!obrigatorio && consumidor && termo === '' && <li><LinhaDeCliente nome={consumidor.nome} detalhe="Venda sem cliente cadastrado" onClick={() => onEscolher(consumidor.id)} /></li>}
        {lista.map((c) => <li key={c.id}><LinhaDeCliente nome={c.text} detalhe={c.mobile ?? ''} onClick={() => onEscolher(c.id)} /></li>)}
      </ul>
      {pronto && achados.erro && <p role="alert" className="text-sm text-destructive">Não deu para buscar os clientes. Confira a internet.</p>}
      {pronto && !achados.erro && lista.length === 0 && termo !== '' && <p className="text-sm text-muted-foreground">Ninguém com esse nome.</p>}
      {podeCadastrar && <Button type="button" variant="outline" className="h-12" onClick={() => onCadastrar(termo)}>{termo ? `Cadastrar "${termo}"` : 'Cadastrar cliente novo'}</Button>}
    </Janela>
  );
}

function LinhaDeCliente({ nome, detalhe, onClick }: { nome: string; detalhe: string; onClick: () => void }) {
  return <button type="button" className="min-h-12 w-full rounded-md px-1 py-2 text-left hover:text-primary" onClick={onClick}><strong className="block font-semibold">{nome}</strong>{detalhe && <small className="block text-sm text-muted-foreground">{detalhe}</small>}</button>;
}

export function Suspender({ nome, enviando, erro, onSuspender, onFechar }: { nome: string; enviando: boolean; erro?: string; onSuspender: (nome: string) => void; onFechar: () => void }) {
  const [texto, setTexto] = useState(nome);
  return (
    <Janela titulo="Suspender venda" descricao="A venda sai da tela e fica guardada em Suspensas. Nada é cobrado nem baixado do estoque." onFechar={onFechar} onEnviar={() => { if (!enviando) onSuspender(texto.trim()); }}>
      <CampoDaJanela rotulo="Como você vai achar depois?" autoFocus maxLength={60} placeholder="Ex.: moça do provador 2" value={texto} onChange={(e) => setTexto(e.target.value)} erro={erro} />
      <Botoes onVoltar={onFechar}><Button type="submit" className="h-12 flex-[2]" disabled={enviando}>Suspender</Button></Botoes>
    </Janela>
  );
}

export function Cancelar({ onCancelar, onFechar }: { onCancelar: () => void; onFechar: () => void }) {
  return (
    <Janela titulo="Cancelar esta venda?" descricao="Tudo sai do carrinho. Para atender outra pessoa e voltar depois, use Suspender." onFechar={onFechar} onEnviar={onCancelar}>
      <Inline gap={2} align="stretch">
        <Button type="button" variant="outline" autoFocus className="h-12 flex-1" onClick={onFechar}>Continuar vendendo</Button>
        <Button type="submit" variant="destructive" className="h-12 flex-1">Cancelar venda</Button>
      </Inline>
    </Janela>
  );
}

export function ConsultarPreco({ onde, onPor, onFechar }: { onde: Onde; onPor: (p: Produto) => void; onFechar: () => void }) {
  const [q, setQ] = useState('');
  const [achados, setAchados] = useState<{ q: string; lista: Produto[]; erro: boolean }>({ q: '', lista: [], erro: false });
  const [visto, setVisto] = useState<Produto | null>(null);
  const termo = q.trim();
  useEffect(() => {
    if (termo === '') return undefined;
    const corta = new AbortController();
    const t = window.setTimeout(() => {
      lerProdutos(onde, { q: termo }, corta.signal).then((r) => setAchados({ q: termo, lista: r.produtos.slice(0, 8), erro: false }))
        .catch(() => { if (!corta.signal.aborted) setAchados({ q: termo, lista: [], erro: true }); });
    }, 250);
    return () => { window.clearTimeout(t); corta.abort(); };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [termo]);
  // O leitor manda Enter na hora: procura pelo código exato, sem esperar a lista.
  const bipou = () => {
    if (termo === '') return;
    lerProdutos(onde, { codigo: termo }).then(async (r) => {
      const lista = r.produtos.length > 0 ? r.produtos : (await lerProdutos(onde, { q: termo })).produtos;
      if (lista.length === 1 && lista[0]) setVisto(lista[0]); else setAchados({ q: termo, lista: lista.slice(0, 8), erro: false });
    })
      .catch(() => setAchados({ q: termo, lista: [], erro: true }));
  };
  const pronto = achados.q === termo;
  return (
    <Janela titulo="Consultar preço" descricao="A venda aberta fica como está." onFechar={onFechar} onEnviar={bipou}>
      <CampoDaJanela rotulo="Bipe ou digite o nome" autoFocus value={q} onChange={(e) => { setQ(e.target.value); setVisto(null); }} />
      {visto ? <PrecoDoProduto p={visto} onPor={() => onPor(visto)} /> : termo !== '' && pronto && (
        achados.erro ? <p role="alert" className="text-sm text-destructive">Não deu para buscar. Confira a internet.</p>
          : achados.lista.length === 0 ? <p className="text-sm text-muted-foreground">Nada com esse nome ou código.</p>
            : <ul className="divide-y divide-border">{achados.lista.map((p) => <li key={p.id}><LinhaDeCliente nome={p.nome} detalhe={`${brl.format(Math.min(...p.pecas.map((v) => v.preco)))}${p.controla_estoque ? ` · ${numero(p.pecas.reduce((n, v) => n + Math.max(0, v.saldo), 0))} em estoque` : ''}`} onClick={() => setVisto(p)} /></li>)}</ul>
      )}
    </Janela>
  );
}

function PrecoDoProduto({ p, onPor }: { p: Produto; onPor: () => void }) {
  const m = matrizDe(p.pecas);
  const precos = p.pecas.map((v) => v.preco);
  const menor = Math.min(...precos);
  const cheio = p.pecas.find((v) => v.preco === menor)?.cheio ?? null;
  const celula = (v: Peca | undefined) => (v === undefined ? '' : numero(Math.max(0, v.saldo)));
  return (
    <Stack gap={4} align="stretch">
      <div>
        <p className="font-medium">{p.nome}</p>
        <p className="text-4xl leading-tight font-bold tabular-nums">{brl.format(menor)}{Math.max(...precos) > menor && <small className="text-base font-normal"> a {brl.format(Math.max(...precos))}</small>}</p>
        <p className="text-sm text-muted-foreground">{p.sku}{cheio !== null && cheio > menor && ` · de ${brl.format(cheio)}, em promoção`}</p>
      </div>
      {p.controla_estoque && (m ? (
        <table className="w-full border-collapse text-center tabular-nums">
          <thead><tr className="text-sm text-muted-foreground"><th scope="col" className="py-2 text-left font-medium">Em estoque</th>{m.tamanhos.map((t) => <th key={t} scope="col" className="py-2 font-medium">{t}</th>)}</tr></thead>
          <tbody>{m.cores.map((c) => <tr key={c} className="border-t border-border"><th scope="row" className="py-2 text-left font-medium">{c || 'Loja'}</th>{m.tamanhos.map((t) => { const v = m.peca(c, t); return <td key={t} className={cn('py-2', (v?.saldo ?? 0) <= 0 && 'text-muted-foreground')}>{celula(v)}</td>; })}</tr>)}</tbody>
        </table>
      ) : (
        <ul className="divide-y divide-border">{p.pecas.map((v) => <Inline key={v.id} gap={3} align="stretch" justify="between" asChild><li className="py-2"><span>{v.nome || 'Em estoque'}</span><span className="tabular-nums">{celula(v)}</span></li></Inline>)}</ul>
      ))}
      <Button type="button" className="h-12" onClick={onPor}>Pôr no carrinho</Button>
    </Stack>
  );
}
