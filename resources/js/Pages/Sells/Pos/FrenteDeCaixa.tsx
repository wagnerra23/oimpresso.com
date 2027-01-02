// Frente de caixa (/pos/create com a regra `frente_de_caixa`), US-SELL-090. Protótipo: prototipo-ui/cowork/Wagner/pdv-frente-de-caixa.html
// Tela cheia, sem o menu. A venda é gravada pelo `POST /pos` de sempre, e o servidor confere preço, limite, estoque e caixa.
import '../../../../css/cockpit.css';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Clock, Pause, Receipt, Tag, Wallet } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Grid, Inline, Stack } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { useAuth, useBusiness } from '@/Hooks/usePageProps';
import { enviarJson } from '@/Lib/enviarJson';
import { buscarDevido } from '@/Lib/multaEJuros';
import ReceberDividaDialog from '@/Pages/Cliente/_show/ReceberDividaDialog';
import { TemaDoCockpit } from '@/Pages/Fluxos/_components/Cadeia';
import { creditoAbatido } from '../_components/adiantamentoSugerido';
import { camposDosDescontosDaLoja, useDescontosDaLoja, type DescontosDaLojaProps } from '../_components/descontosDaLoja';
import { CampoDoCupom, LinhasDosDescontosDaLoja } from '../_components/DescontosDaLojaNaVenda';
import FilaSemInternet from '../_components/FilaSemInternet';
import LiberarDesconto from '../_components/LiberarDesconto';
import QuickAddCustomerSheet from '../_components/QuickAddCustomerSheet';
import ReceberPix from '../_components/ReceberPix';
import { chaveDaFila, chaveDoEnvio, guardarPecas, guardarVenda, impedimento, sessaoDeOutro, temInternet, type Envio } from '../_components/semInternet';
import { tabelaDaLoja, type PrecoDaLojaProps } from '../_components/tabelaPorLoja';
import { agoraDaVenda, comPrecosDe, deCentavos, descontoPorUnidade, fazerConta, itemDe, limiteDe, pedidoDaVenda, type Acao, type Cliente, type Forma, type Item, type Peca, type Produto } from './_components/frente/carrinho';
import Conclusao, { type Concluida, type VendaSalva } from './_components/frente/Conclusao';
import { Caixa, Despesa, Recentes, Suspensas, Troca } from './_components/frente/Gavetas';
import { Cancelar, ConsultarPreco, DescontoDaPeca, DescontoDaVenda, ClienteDaVenda, EscolherPeca, Suspender } from './_components/frente/Janelas';
import LadoDoCarrinho from './_components/frente/LadoDoCarrinho';
import Produtos from './_components/frente/Produtos';
import Receber, { type Recebimento } from './_components/frente/Receber';
import { ler, lerCliente, lerProdutos, type CarrinhoGuardado, type Suspensa } from './_components/frente/servidor';

interface Opcao { id: number; nome: string }
export interface FrenteDeCaixaProps {
  lojas: Opcao[]; lojaInicial: number | null; consumidor: { id: number; name: string } | null; formas: Record<string, string>; categorias: Opcao[]; marcas: Opcao[]; vendedoras: Opcao[];
  tabelaInicial: number | null; precoDaLoja: PrecoDaLojaProps | null; descontosDaLoja: DescontosDaLojaProps | null; pixNoCaixa: { podeLiberar: boolean } | null;
  vendaSemInternet: boolean; crediario: { maxParcelas: number } | null; vendeSemSaldo: boolean; vendaSalva: VendaSalva | null;
  permissoes: { desconto: boolean; receber: boolean; trocar: boolean; despesa: boolean; caixa: boolean; movimentar: boolean; cliente: boolean; imprimir: boolean };
}

type Janela =
  | { nome: 'preco' | 'suspensas' | 'caixa' | 'despesa' | 'desconto' | 'suspender' | 'cancelar' | 'divida' }
  | { nome: 'cliente'; depois?: 'prazo' } | { nome: 'cadastro'; prefixo: string; depois?: 'prazo' }
  | { nome: 'recentes'; troca: boolean } | { nome: 'troca'; venda: number } | { nome: 'item'; i: number } | { nome: 'grade'; produto: Produto };
interface Aberta { itens: Item[]; cliente: Cliente; loja: number; tabela: number | null; desconto: number; vendedora: number | null; cpf: string; cupom: string; usarCredito: boolean }
/** O que fica nesta aba do navegador: atualizar a página não perde o carrinho, e reenviar leva a mesma chave. */
interface Rascunho { aberta: Aberta; envio: Envio | null; enviando: Pick<Concluida, 'troco' | 'texto' | 'telefone' | 'total'> | null }

const SEM_VENDEDORA = 'nenhuma';
const lerRascunho = (chave: string): Rascunho | null => { try { return JSON.parse(sessionStorage.getItem(chave) ?? 'null') as Rascunho | null; } catch { return null; } };
const guardarRascunho = (chave: string, r: Rascunho | null) => { try { if (r) sessionStorage.setItem(chave, JSON.stringify(r)); else sessionStorage.removeItem(chave); } catch { /* sem espaço: segue sem rascunho */ } };

export default function FrenteDeCaixa(props: FrenteDeCaixaProps) {
  const auth = useAuth();
  const business = useBusiness();
  const empresa = business?.id ?? 0;
  const pessoa = auth?.user?.id ?? 0;
  const chaveDoRascunho = `oimpresso.frente.${empresa}.${pessoa}`;
  const { permissoes: pode } = props;

  const consumidor = useMemo<Cliente>(() => ({ id: props.consumidor?.id ?? 0, nome: props.consumidor?.name ?? 'Escolha o cliente', telefone: '', consumidor: true, credito: 0, tabela: null, aviso: '' }), [props.consumidor]);
  const lojaInicial = props.lojaInicial ?? props.lojas[0]?.id ?? 0;
  const nova = useCallback((loja = lojaInicial): Aberta => ({
    itens: [], cliente: consumidor, loja, tabela: tabelaDaLoja(props.precoDaLoja?.tabelaPorLoja, loja, props.tabelaInicial), desconto: 0, vendedora: null, cpf: '', cupom: '', usarCredito: true,
  }), [consumidor, lojaInicial, props.precoDaLoja, props.tabelaInicial]);

  const [inicio] = useState(() => lerRascunho(chaveDoRascunho));
  const [v, setV] = useState<Aberta>(() => nova());
  const [concluida, setConcluida] = useState<Concluida | null>(() => (props.vendaSalva ? { venda: props.vendaSalva, troco: 0, texto: '', telefone: '', total: 0, ...(inicio?.enviando ?? {}) } : null));
  const [janela, setJanela] = useState<Janela | null>(null);
  const [forma, setForma] = useState<Forma | null>(null);
  const [verCarrinho, setVerCarrinho] = useState(false);
  const [ultimo, setUltimo] = useState<number | null>(null);
  const [salvando, setSalvando] = useState(false);
  const [trocando, setTrocando] = useState(false);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [pix, setPix] = useState<{ r: Recebimento; centavos: number } | null>(null);
  const [divida, setDivida] = useState(0);
  const [suspensas, setSuspensas] = useState<{ lista: Suspensa[] | null; erro: string }>({ lista: null, erro: '' });
  const [mexendoSuspensa, setMexendoSuspensa] = useState(false);
  const [versao, setVersao] = useState(0);
  const [versaoDaFila, setVersaoDaFila] = useState(0);
  const campo = useRef<HTMLInputElement>(null);
  const envio = useRef<Envio | null>(inicio?.envio ?? null);
  const indo = useRef(false);
  const pixOk = useRef<{ id: number | null; centavos: number } | null>(null);
  const ultimoRecebimento = useRef<Recebimento | null>(null);
  const atual = useRef(v);
  useEffect(() => { atual.current = v; }, [v]);

  // ── Conta ────────────────────────────────────────────────────────────────────────────────
  const linhasDaLoja = useMemo(() => v.itens.map((i) => ({ variation_id: i.variation_id, quantity: i.quantidade, unit_price: i.preco, discount: descontoPorUnidade(i), discount_type: 'fixed' as const })), [v.itens]);
  const daLoja = useDescontosDaLoja(props.descontosDaLoja, {
    products: linhasDaLoja, location_id: v.loja, price_group_id: v.tabela, contact_id: v.cliente.id, discount_type: 'fixed', discount_amount: v.desconto / 100, cupom_codigo: v.cupom,
  });
  const outros = Math.round((daLoja.levePague + daLoja.cupom) * 100);
  const conta = useMemo(() => fazerConta(v.itens, v.desconto, outros), [v.itens, v.desconto, outros]);
  const descontoDaVenda = Math.min(v.desconto, Math.max(0, conta.soma - outros));
  const credito = Math.round(creditoAbatido(v.cliente.credito, conta.total / 100, v.usarCredito && pode.receber) * 100);
  const restante = conta.total - credito;
  const noCarrinho = useMemo(() => new Map(v.itens.map((i) => [i.variation_id, i.quantidade])), [v.itens]);
  const ocupado = salvando || trocando || daLoja.calculando;
  const pixMetodo = Object.entries(props.formas).find(([, nome]) => /\bpix\b/i.test(nome))?.[0] ?? null;
  const formas = useMemo<Forma[]>(() => [
    ...('cash' in props.formas ? ['dinheiro' as const] : []), ...('card' in props.formas ? ['cartao' as const] : []), ...(pixMetodo ? ['pix' as const] : []), 'prazo', ...(Object.keys(props.formas).filter((k) => k !== 'advance').length > 1 ? ['dividir' as const] : []),
  ], [props.formas, pixMetodo]);
  const onde = useMemo(() => ({ loja: v.loja, tabela: v.tabela, cliente: v.cliente.id }), [v.loja, v.tabela, v.cliente.id]);

  useEffect(() => {
    // Com o envio no ar, quem guarda é `enviar`, que anota também o troco.
    if (!indo.current) guardarRascunho(chaveDoRascunho, v.itens.length > 0 ? { aberta: v, envio: envio.current, enviando: null } : null);
  }, [v, chaveDoRascunho]);

  // ── Cliente, loja e preço ────────────────────────────────────────────────────────────────
  /** Troca cliente ou loja e só então mostra: preço e saldo vêm juntos, ou nada muda. */
  const mudarPara = useCallback(async (para: { cliente?: number; loja?: number; itens?: Item[]; base?: Partial<Aberta>; creditoMinimo?: number }): Promise<boolean> => {
    const antes = atual.current;
    const loja = para.loja ?? antes.loja;
    const id = para.cliente ?? antes.cliente.id;
    setTrocando(true);
    try {
      let cliente = id === consumidor.id ? consumidor : await lerCliente(id);
      // Quem não pode ver saldo de cliente usa o crédito da troca que acabou de fazer.
      if (para.creditoMinimo) cliente = { ...cliente, credito: Math.max(cliente.credito, para.creditoMinimo) };
      const tabela = cliente.tabela ?? tabelaDaLoja(props.precoDaLoja?.tabelaPorLoja, loja, props.tabelaInicial);
      const itens = para.itens ?? antes.itens;
      const r = itens.length === 0 ? { itens, saiu: [] } : comPrecosDe(itens, (await lerProdutos({ loja, tabela, cliente: id }, { variacoes: itens.map((i) => i.variation_id) })).produtos);
      setV({ ...antes, ...para.base, cliente, loja, tabela, itens: r.itens, usarCredito: true });
      setErros({});
      if (r.saiu.length > 0) toast.warning(`Saiu do carrinho, porque a loja não tem: ${r.saiu.join(', ')}.`, { duration: 8000 });
      return true;
    } catch {
      toast.error('Não deu para buscar os preços. Nada mudou na venda: confira a internet e tente de novo.');
      return false;
    } finally { setTrocando(false); }
  }, [consumidor, props.precoDaLoja, props.tabelaInicial]);

  const primeira = useRef(true);
  useEffect(() => {
    if (!primeira.current) return;
    primeira.current = false;
    // Venda já gravada não volta como rascunho; o resto volta com o preço de agora.
    if (props.vendaSalva) { guardarRascunho(chaveDoRascunho, null); envio.current = null; return; }
    const a = inicio?.aberta;
    if (!a || a.itens.length === 0 || !props.lojas.some((l) => l.id === a.loja)) return;
    void mudarPara({ cliente: a.cliente.id, loja: a.loja, itens: a.itens, base: { desconto: a.desconto, vendedora: a.vendedora, cpf: a.cpf, cupom: a.cupom } }).then((ok) => { if (!ok) setV(a); });
  }, [chaveDoRascunho, inicio, mudarPara, props.lojas, props.vendaSalva]);

  const clienteId = v.cliente.consumidor ? 0 : v.cliente.id;
  const lerDivida = useCallback(() => {
    setDivida(0);
    if (clienteId === 0 || !pode.receber) return undefined;
    let vale = true;
    buscarDevido(`/payments/pay-contact-due/${clienteId}?type=sell`).then((d) => { if (vale) setDivida(Number(d?.total ?? 0) || 0); }).catch(() => undefined);
    return () => { vale = false; };
  }, [clienteId, pode.receber]);
  useEffect(() => lerDivida(), [lerDivida, versao]);

  const lerSuspensas = useCallback(() => {
    ler<{ vendas: Suspensa[] }>(`/loja/frente-de-caixa/suspensas?location_id=${v.loja}`).then((r) => setSuspensas({ lista: r.vendas, erro: '' }))
      .catch(() => setSuspensas((s) => ({ ...s, erro: 'Não deu para buscar as suspensas. Confira a internet.' })));
  }, [v.loja]);
  useEffect(() => { if (v.loja) lerSuspensas(); }, [lerSuspensas, v.loja]);
  useEffect(() => { if (props.vendaSemInternet && empresa && v.loja) void guardarPecas(empresa, v.loja, v.tabela); }, [props.vendaSemInternet, empresa, v.loja, v.tabela]);

  // ── Peças ────────────────────────────────────────────────────────────────────────────────
  const focar = () => { if (window.matchMedia?.('(min-width: 1024px)').matches) campo.current?.focus(); };
  const por = (p: Produto, peca: Peca): boolean => {
    const a = atual.current;
    const n = a.itens.findIndex((i) => i.variation_id === peca.id);
    const achado = a.itens[n];
    const novo = achado ? { ...achado, saldo: peca.saldo, quantidade: achado.quantidade + 1 } : itemDe(p, peca);
    if (novo.quantidade > limiteDe(novo, props.vendeSemSaldo)) { toast.error(`${p.nome}${peca.nome ? `, ${peca.nome}` : ''}: não há mais no estoque desta loja.`); return false; }
    const proxima = { ...a, itens: achado ? a.itens.map((i, k) => (k === n ? novo : i)) : [...a.itens, novo] };
    // O leitor pode mandar duas peças antes de a tela redesenhar.
    atual.current = proxima;
    setV(proxima);
    setUltimo(peca.id);
    setConcluida(null);
    return true;
  };
  const tocar = (p: Produto) => { const so = p.pecas[0]; if (p.pecas.length === 1 && so) { if (por(p, so)) setJanela(null); } else if (p.pecas.length > 1) setJanela({ nome: 'grade', produto: p }); };
  const bipar = async (codigo: string, listados: Produto[]) => {
    const igual = (s: string) => s.toLowerCase() === codigo.toLowerCase();
    try {
      const r = await lerProdutos({ loja: atual.current.loja, tabela: atual.current.tabela, cliente: atual.current.cliente.id }, { codigo });
      const exata = r.produtos.flatMap((p) => p.pecas.map((x) => ({ p, x }))).find(({ x }) => igual(x.sku) || igual(x.ean));
      if (exata) { por(exata.p, exata.x); return; }
      const so = r.produtos.length === 1 ? r.produtos[0] : r.produtos.length === 0 && listados.length === 1 ? listados[0] : undefined;
      if (so) tocar(so); else toast.error(listados.length > 1 ? 'Há mais de um produto com esse texto. Toque no certo.' : `Nada com o código ${codigo}.`);
    } catch { toast.error(`Não deu para buscar o código ${codigo}. Bipe de novo.`); }
  };
  const quantidade = (i: number, q: number) => {
    const a = atual.current;
    const item = a.itens[i];
    if (!item) return;
    if (q <= 0) {
      const sem = { ...a, itens: a.itens.filter((_, k) => k !== i) };
      setV(sem.itens.length === 0 ? { ...sem, desconto: 0, cupom: '' } : sem);
      toast(`${item.nome} saiu do carrinho.`, { action: { label: 'Desfazer', onClick: () => setV((x) => (x.itens.some((k) => k.variation_id === item.variation_id) ? x : { ...x, itens: [...x.itens.slice(0, i), item, ...x.itens.slice(i)], desconto: x.desconto || a.desconto })) } });
      return;
    }
    const max = limiteDe(item, props.vendeSemSaldo);
    if (q > max) toast.error(`Só há ${max.toLocaleString('pt-BR')} de ${item.nome} em estoque.`);
    const certa = Math.min(q, max);
    if (certa > 0) setV({ ...a, itens: a.itens.map((x, k) => (k === i ? { ...x, quantidade: certa } : x)) });
  };
  const limpar = (loja = atual.current.loja) => {
    const limpa = nova(loja);
    atual.current = limpa;
    setV(limpa); setForma(null); setJanela(null); setErros({}); setUltimo(null); setVerCarrinho(false);
    envio.current = null; pixOk.current = null; ultimoRecebimento.current = null;
    guardarRascunho(chaveDoRascunho, null);
  };
  const novaVenda = () => { setConcluida(null); window.setTimeout(focar, 0); };

  // ── Gravar ───────────────────────────────────────────────────────────────────────────────
  const enviar = async (r: Recebimento, orcamento = false) => {
    if (indo.current || v.itens.length === 0) return;
    if (v.cliente.id === 0) { setJanela({ nome: 'cliente' }); return; }
    const digitos = v.cpf.replace(/\D/g, '').length;
    if (!orcamento && digitos !== 0 && digitos !== 11 && digitos !== 14) { setErros({ cpf_nota: 'O CPF tem 11 números e o CNPJ, 14.' }); return; }
    const centavosNoPix = orcamento || !pixMetodo ? 0 : r.pagamentos.filter((p) => p.metodo === pixMetodo).reduce((s, p) => s + p.centavos, 0);
    if (props.pixNoCaixa && centavosNoPix > 0 && pixOk.current?.centavos !== centavosNoPix) { setPix({ r, centavos: centavosNoPix }); return; }
    ultimoRecebimento.current = r;
    indo.current = true;
    setSalvando(true);
    setErros({});
    const pedido = pedidoDaVenda({
      loja: v.loja, cliente: v.cliente, tabela: v.tabela, itens: v.itens, descontoDaVenda, vendedora: v.vendedora, cpf: v.cpf, total: conta.total, credito, pagamentos: r.pagamentos, orcamento, agora: agoraDaVenda(),
      parcelas: r.parcelas, venceEmDias: r.venceEmDias, campanhas: camposDosDescontosDaLoja(props.descontosDaLoja, daLoja.conta),
      pix: props.pixNoCaixa && centavosNoPix > 0 ? pixOk.current?.id ?? 'sem_confirmacao' : undefined,
    });
    // A mesma venda, salva de novo, leva a mesma chave: a hora não conta, senão nunca seria a mesma.
    envio.current = chaveDoEnvio(envio.current, JSON.stringify({ ...pedido, transaction_date: '' }));
    const uuid = envio.current.uuid;
    const resumo = { troco: r.troco, texto: r.texto, telefone: v.cliente.telefone, total: conta.total };
    guardarRascunho(chaveDoRascunho, { aberta: v, envio: envio.current, enviando: resumo });
    const parou = () => { indo.current = false; setSalvando(false); guardarRascunho(chaveDoRascunho, { aberta: v, envio: envio.current, enviando: null }); };
    const guardar = () => {
      parou();
      const nao = impedimento(pedido) ?? (props.pixNoCaixa && centavosNoPix > 0 ? 'Sem internet o banco não confirma o Pix. Receba em dinheiro ou cartão.' : null);
      if (nao) { toast.error(nao, { duration: 8000 }); return; }
      const ok = guardarVenda(chaveDaFila(empresa, pessoa), { uuid, vendidaEm: new Date().toISOString(), payload: pedido, cliente: v.cliente.nome, total: conta.total / 100, pecas: conta.pecas, horaAutomatica: true });
      if (!ok) { toast.error('Este navegador está sem espaço para guardar a venda. Anote e lance quando a internet voltar.', { duration: 10000 }); return; }
      limpar(v.loja);
      setVersaoDaFila((n) => n + 1);
      setConcluida({ venda: null, guardada: true, ...resumo });
    };
    if (props.vendaSemInternet) {
      const rede = await temInternet();
      if (sessaoDeOutro(rede, chaveDaFila(empresa, pessoa))) { parou(); toast.error('Outra pessoa entrou no sistema neste computador. Esta venda não foi salva: entre com o seu usuário.', { duration: 10000 }); return; }
      if (!rede.ok) { guardar(); return; }
    }
    router.post('/pos', { ...pedido, envio_uuid: uuid, data_automatica: 1 } as Parameters<typeof router.post>[1], {
      preserveScroll: true, preserveState: true,
      onNetworkError: () => {
        if (props.vendaSemInternet) { guardar(); return false; }
        parou();
        toast.error('A internet caiu no meio. A venda continua na tela: conclua de novo, e ela não entra duas vezes.', { duration: 10000 });
        return false;
      },
      onHttpException: () => { parou(); },
      onCancel: parou,
      onError: (e) => {
        parou();
        setErros(e);
        if (e.cpf_nota) return;
        // Recusa da venda ou de uma peça: volta ao carrinho, com o motivo à vista.
        setForma(null);
        setVerCarrinho(true);
        const motivo = e.venda ?? Object.values(e)[0];
        if (motivo) toast.error(motivo, { id: 'venda-recusada', duration: 8000 });
      },
      onSuccess: (page) => {
        const salva = (page.props as unknown as Partial<FrenteDeCaixaProps>).vendaSalva;
        if (page.component !== 'Sells/Pos/FrenteDeCaixa' || !salva) { parou(); return; }
        indo.current = false;
        setSalvando(false);
        limpar(v.loja);
        setConcluida({ venda: salva, ...resumo });
        setVersao((n) => n + 1);
      },
    });
  };
  const semReceber = () => { void enviar({ pagamentos: [], troco: 0, texto: credito > 0 ? 'Crédito do cliente' : '' }); };

  // ── Ações ────────────────────────────────────────────────────────────────────────────────
  const abrirForma = (f: Forma) => {
    if (v.itens.length === 0 || restante <= 0 || ocupado || !pode.receber || !formas.includes(f)) return;
    if (f === 'prazo' && v.cliente.consumidor) { setJanela({ nome: 'cliente', depois: 'prazo' }); return; }
    setErros({});
    setForma(f);
  };
  const escolherCliente = async (id: number, depois?: 'prazo') => { setJanela(null); if (await mudarPara({ cliente: id }) && depois) setForma(depois); };
  const acao = (a: Acao) => {
    if (a === 'troca') setJanela({ nome: 'recentes', troca: true });
    else if (a === 'orcamento') void enviar({ pagamentos: [], troco: 0, texto: '' }, true);
    else setJanela({ nome: a });
  };
  const suspender = async (nome: string): Promise<boolean> => {
    const a = atual.current;
    setMexendoSuspensa(true);
    const carrinho: CarrinhoGuardado = { itens: a.itens, desconto: a.desconto, vendedora: a.vendedora };
    const r = await enviarJson('/loja/frente-de-caixa/suspensas', {
      location_id: a.loja, contact_id: a.cliente.id || null, nome, total: conta.total / 100, pecas: Math.max(1, Math.round(conta.pecas)), carrinho,
    });
    setMexendoSuspensa(false);
    if (!r.ok) { setErros({ suspender: Object.values(r.erros)[0] ?? '' }); return false; }
    limpar(a.loja);
    lerSuspensas();
    return true;
  };
  const retomar = async (id: number) => {
    const a = atual.current;
    const tinha = a.itens.length > 0;
    if (tinha && !(await suspender(a.cliente.consumidor ? 'Venda em andamento' : a.cliente.nome))) { setSuspensas((s) => ({ ...s, erro: 'Não deu para suspender a venda que está na tela. Nada mudou.' })); return; }
    setMexendoSuspensa(true);
    const r = await enviarJson<{ location_id: number; contact_id: number | null; carrinho: CarrinhoGuardado }>(`/loja/frente-de-caixa/suspensas/${id}/retomar`, {});
    setMexendoSuspensa(false);
    lerSuspensas();
    if (!r.ok) { setSuspensas((s) => ({ ...s, erro: Object.values(r.erros)[0] ?? '' })); return; }
    setJanela(null);
    setConcluida(null);
    const { carrinho, contact_id, location_id } = r.dados;
    const base = { desconto: carrinho.desconto, vendedora: carrinho.vendedora };
    // A venda já saiu da lista: se os preços não vierem, ela entra com os que tinha, e o servidor confere ao gravar.
    if (!(await mudarPara({ cliente: contact_id ?? consumidor.id, loja: location_id, itens: carrinho.itens, base }))) setV({ ...nova(location_id), itens: carrinho.itens, ...base });
    setVerCarrinho(true);
    toast.success(tinha ? 'Venda retomada. A que estava aberta foi suspensa.' : 'Venda retomada.');
  };

  const teclas = useRef<(e: KeyboardEvent) => void>(() => undefined);
  teclas.current = (e) => {
    if (janela || pix || e.defaultPrevented || document.querySelector('[role="dialog"]')) return;
    const digitando = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target as HTMLElement | null)?.tagName ?? '');
    // Venda concluída: o leitor de código já começa a próxima.
    if (concluida) { if (e.key.length === 1 && e.key !== ' ' && !e.ctrlKey && !e.metaKey && !e.altKey) { setConcluida(null); campo.current?.focus(); } return; }
    if (forma && e.key === 'Escape') { e.preventDefault(); if (!salvando) setForma(null); return; }
    const f = ({ F6: 'dinheiro', F7: 'cartao', F8: 'pix', F9: 'prazo', F10: 'dividir' } as Record<string, Forma>)[e.key];
    if (f) { e.preventDefault(); abrirForma(f); return; }
    if (forma) return;
    const abre = ({ F1: 'preco', F4: 'cliente', ...(v.itens.length > 0 ? { F3: 'suspender' } : {}) } as Record<string, 'preco' | 'cliente' | 'suspender'>)[e.key];
    if (abre) { e.preventDefault(); setJanela({ nome: abre }); return; }
    if (e.key === 'F3') { e.preventDefault(); return; }
    if (e.key === 'F2') { e.preventDefault(); [...document.querySelectorAll<HTMLInputElement>('[data-quantidade]')].at(-1)?.focus(); return; }
    if (e.key === '/' && !digitando) { e.preventDefault(); campo.current?.focus(); }
  };
  useEffect(() => { const h = (e: KeyboardEvent) => teclas.current(e); window.addEventListener('keydown', h); return () => window.removeEventListener('keydown', h); }, []);

  const fechar = () => { setJanela(null); setErros((e) => { const { suspender: _s, ...resto } = e; return resto; }); };
  const errosDasPecas = Object.fromEntries(Object.entries(erros).filter(([k]) => k.startsWith('item.')).map(([k, m]) => [Number(k.slice(5)), m]));
  const nomeDaLoja = props.lojas.find((l) => l.id === v.loja)?.nome ?? '';
  const itemAberto = janela?.nome === 'item' ? v.itens[janela.i] : undefined;
  const nSuspensas = suspensas.lista?.length ?? 0;
  const topo = [
    { id: 'preco', nome: 'Consultar preço', Icone: Tag, mostra: true }, { id: 'suspensas', nome: 'Suspensas', Icone: Pause, mostra: true }, { id: 'recentes', nome: 'Vendas recentes', Icone: Clock, mostra: true },
    { id: 'despesa', nome: 'Despesa', Icone: Receipt, mostra: pode.despesa }, { id: 'caixa', nome: 'Caixa', Icone: Wallet, mostra: true },
  ] as const;

  return (
    <TemaDoCockpit>
      <Head title="Frente de caixa" />
      <Stack gap={0} className="h-dvh overflow-hidden bg-muted/40 text-foreground">
        <Inline gap={0} className="sm:gap-1" asChild><header className="h-13 shrink-0 bg-[var(--sb-bg)] px-1.5 text-[var(--sb-text)] lg:px-3">
          <Button asChild variant="ghost" size="icon" className="size-11 hover:bg-[var(--sb-hover)] hover:text-[var(--sb-text-hi)]"><a href="/sells" aria-label="Voltar para Vendas"><ArrowLeft /></a></Button>
          <h1 className="sr-only px-1 text-base sm:not-sr-only sm:px-1 font-semibold text-[var(--sb-text-hi)]">PDV</h1>
          {props.lojas.length > 1 ? (
            <Select value={String(v.loja)} disabled={ocupado || forma !== null} onValueChange={(x) => { void mudarPara({ loja: Number(x) }); }}>
              <SelectTrigger variant="shadcn" aria-label="Loja" className="h-10 max-w-28 border-transparent sm:max-w-44 bg-transparent text-[var(--sb-text)] shadow-none hover:bg-[var(--sb-hover)] data-[size=default]:h-10"><SelectValue /></SelectTrigger>
              <SelectContent>{props.lojas.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.nome}</SelectItem>)}</SelectContent>
            </Select>
          ) : <span className="hidden min-w-0 truncate xl:inline">{nomeDaLoja}</span>}
          <span className="hidden min-w-0 truncate 2xl:inline">· {auth?.user?.name}</span>
          <span className="flex-1" />
          {topo.filter((t) => t.mostra).map(({ id, nome, Icone }) => (
            <Button
              key={id} type="button" variant="ghost" aria-label={nome} className="relative h-10 min-w-10 gap-2 px-0 font-normal hover:bg-[var(--sb-hover)] hover:text-[var(--sb-text-hi)] lg:px-3"
              onClick={() => { if (id === 'suspensas') lerSuspensas(); setJanela(id === 'recentes' ? { nome: 'recentes', troca: false } : { nome: id }); }}
            >
              <Icone className="size-4.5" /><span className="hidden lg:inline">{nome}</span>
              {id === 'suspensas' && nSuspensas > 0 && <b className="absolute top-0 right-0 min-w-5 lg:static rounded-full bg-[var(--sb-accent)] px-1.5 text-xs leading-5 font-semibold text-[var(--sb-text-hi)]">{nSuspensas}</b>}
            </Button>
          ))}
        </header></Inline>
        {props.vendaSemInternet && <FilaSemInternet empresa={empresa} pessoa={pessoa} versao={versaoDaFila} />}
        <Grid gap={0} className="grid-rows-[minmax(0,1fr)] lg:grid-cols-[clamp(25rem,38vw,34rem)_minmax(0,1fr)]" asChild><main className="min-h-0 flex-1">
          <LadoDoCarrinho
            visivel={verCarrinho && !forma && !concluida} cliente={v.cliente} itens={v.itens} conta={conta} credito={credito} usarCredito={v.usarCredito} restante={restante} divida={divida}
            formas={formas} formaAberta={forma} ocupado={ocupado} ultimo={ultimo} suspensas={nSuspensas} erros={errosDasPecas} pode={pode}
            campanhas={<>
              {descontoDaVenda > 0 && <Inline justify="between" className="text-success-fg"><span>Desconto</span><span>−{deCentavos(descontoDaVenda)}</span></Inline>}
              <LinhasDosDescontosDaLoja conta={daLoja.conta} erro={daLoja.erro} />
            </>}
            vendedora={props.vendedoras.length > 0 && (
              <Select value={v.vendedora === null ? SEM_VENDEDORA : String(v.vendedora)} onValueChange={(x) => setV((a) => ({ ...a, vendedora: x === SEM_VENDEDORA ? null : Number(x) }))}>
                <SelectTrigger variant="shadcn" aria-label="Quem vendeu" className="h-11 w-32 data-[size=default]:h-11"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem value={SEM_VENDEDORA}>Vendedor</SelectItem>{props.vendedoras.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome}</SelectItem>)}</SelectContent>
              </Select>
            )}
            onVoltar={() => setVerCarrinho(false)} onCliente={() => setJanela({ nome: 'cliente' })} onReceberDivida={() => setJanela({ nome: 'divida' })} onUsarCredito={() => setV((a) => ({ ...a, usarCredito: !a.usarCredito }))}
            onItem={(i) => setJanela({ nome: 'item', i })} onQuantidade={quantidade} onAcao={acao} onForma={abrirForma} onConcluirSemReceber={semReceber} onSuspensas={() => setJanela({ nome: 'suspensas' })}
          />
          {concluida ? <Conclusao c={concluida} podeImprimir={pode.imprimir} onNova={novaVenda} /> : forma && (
            <Receber
              key={`${forma}-${restante}`} forma={forma} total={restante} cliente={v.cliente} divida={divida} formas={props.formas} pixMetodo={pixMetodo} crediario={props.crediario} pixConfirmado={props.pixNoCaixa !== null}
              cpf={v.cpf} erroCpf={erros.cpf_nota} salvando={salvando} onCpf={(cpf) => setV((a) => ({ ...a, cpf }))} onFechar={() => setForma(null)} onConcluir={(r) => { void enviar(r); }}
            />
          )}
          <Stack gap={0} hidden={concluida !== null || forma !== null} className={cn('min-h-0 min-w-0', verCarrinho && 'max-lg:hidden')}>
            <Produtos visivel onde={onde} versao={versao} categorias={props.categorias} marcas={props.marcas} noCarrinho={noCarrinho} vendeSemSaldo={props.vendeSemSaldo} campo={campo} onToque={tocar} onCodigo={(c, l) => { void bipar(c, l); }} />
            <Inline gap={4} asChild><footer className="border-t border-border bg-card px-4 py-2 text-xs text-muted-foreground max-lg:hidden">
              {[['/', 'Buscar'], ['F2', 'Quantidade da última peça'], ['F3', 'Suspender'], ['F1', 'Consultar preço']].map(([k, t]) => <span key={k} className="last-of-type:hidden xl:last-of-type:inline"><kbd className="rounded border border-border bg-muted px-1.5 py-0.5">{k}</kbd> {t}</span>)}
              <a href="/pos/create?completa=1" className="ml-auto underline underline-offset-4 hover:text-foreground">Abrir a venda completa</a>
            </footer></Inline>
            <Button type="button" className="m-3 h-14 justify-between px-4 text-base lg:hidden" onClick={() => setVerCarrinho(true)}><span>{v.itens.length === 0 ? 'Carrinho vazio' : `Ver carrinho (${conta.pecas.toLocaleString('pt-BR')})`}</span><span className="tabular-nums">{deCentavos(restante)}</span></Button>
          </Stack>
        </main></Grid>
      </Stack>

      {janela?.nome === 'grade' && <EscolherPeca produto={janela.produto} noCarrinho={noCarrinho} vendeSemSaldo={props.vendeSemSaldo} onFechar={fechar} onEscolher={(x) => { if (por(janela.produto, x)) { setJanela(null); window.setTimeout(focar, 0); } }} />}
      {janela?.nome === 'item' && itemAberto && <DescontoDaPeca item={itemAberto} pode={pode.desconto} onFechar={fechar} onTirar={() => { setJanela(null); quantidade(janela.i, 0); }} onAplicar={(d) => { setV((a) => ({ ...a, itens: a.itens.map((x, k) => (k === janela.i ? { ...x, desconto: d } : x)) })); setJanela(null); }} />}
      {janela?.nome === 'desconto' && (
        <DescontoDaVenda soma={Math.max(0, conta.soma - outros)} atual={descontoDaVenda} onFechar={fechar} onAplicar={(c) => { setV((a) => ({ ...a, desconto: c })); setJanela(null); }}>
          {props.descontosDaLoja?.cupom && <CampoDoCupom props={props.descontosDaLoja} codigo={v.cupom} conta={daLoja.conta} calculando={daLoja.calculando} finalizada onChange={(cupom) => setV((a) => ({ ...a, cupom }))} />}
        </DescontoDaVenda>
      )}
      {janela?.nome === 'cliente' && (
        <ClienteDaVenda
          consumidor={props.consumidor ? consumidor : null} obrigatorio={janela.depois === 'prazo'} podeCadastrar={pode.cliente} onFechar={fechar}
          onEscolher={(id) => { void escolherCliente(id, janela.depois); }} onCadastrar={(prefixo) => setJanela({ nome: 'cadastro', prefixo, depois: janela.depois })}
        />
      )}
      <QuickAddCustomerSheet
        open={janela?.nome === 'cadastro'} prefillName={janela?.nome === 'cadastro' ? janela.prefixo : ''} onClose={() => setJanela((j) => (j?.nome === 'cadastro' ? null : j))}
        onCreated={(c) => { void escolherCliente(Number(c.id), janela?.nome === 'cadastro' ? janela.depois : undefined); }}
      />
      {janela?.nome === 'suspender' && <Suspender nome={v.cliente.consumidor ? '' : v.cliente.nome} enviando={mexendoSuspensa} erro={erros.suspender} onFechar={fechar} onSuspender={(n) => { void suspender(n).then((ok) => { if (ok) toast.success('Venda suspensa.'); }); }} />}
      {janela?.nome === 'cancelar' && <Cancelar onFechar={fechar} onCancelar={() => { const antes = v; limpar(); toast('Venda cancelada.', { action: { label: 'Desfazer', onClick: () => setV((a) => (a.itens.length === 0 ? antes : a)) } }); }} />}
      {janela?.nome === 'preco' && <ConsultarPreco onde={onde} onFechar={fechar} onPor={tocar} />}
      {janela?.nome === 'suspensas' && <Suspensas lista={suspensas.lista} erro={suspensas.erro} retomando={mexendoSuspensa} onFechar={fechar} onRetomar={(id) => { void retomar(id); }} />}
      {janela?.nome === 'recentes' && <Recentes soTroca={janela.troca} podeTrocar={pode.trocar} podeImprimir={pode.imprimir} onFechar={fechar} onTrocar={(id) => setJanela({ nome: 'troca', venda: id })} />}
      {janela?.nome === 'troca' && (
        <Troca
          venda={janela.venda} loja={v.loja} onFechar={fechar}
          onPronta={(cliente, valor) => {
            setJanela(null);
            setVersao((n) => n + 1);
            toast.success(`Troca gravada. O cliente tem ${deCentavos(Math.round(valor * 100))} de crédito: passe a peça nova.`, { duration: 8000 });
            void mudarPara({ cliente, creditoMinimo: valor }).then(focar);
          }}
        />
      )}
      {janela?.nome === 'caixa' && <Caixa pode={{ fechar: pode.caixa, movimentar: pode.movimentar }} vendaAberta={v.itens.length > 0} onFechar={fechar} />}
      {janela?.nome === 'despesa' && <Despesa loja={v.loja} onFechar={fechar} onFeita={(m) => { setJanela(null); toast.success(m); }} />}
      {janela?.nome === 'divida' && !v.cliente.consumidor && <ReceberDividaDialog contactId={v.cliente.id} contactName={v.cliente.nome} onClose={fechar} onSuccess={() => { setJanela(null); toast.success('Recebido.'); lerDivida(); }} />}
      {pix && props.pixNoCaixa && (
        <ReceberPix
          valor={pix.centavos / 100} loja={v.loja} cliente={v.cliente.id || null} podeLiberar={props.pixNoCaixa.podeLiberar} onFechar={() => setPix(null)}
          onConfirmado={(id) => { pixOk.current = { id, centavos: pix.centavos }; setPix(null); void enviar(pix.r); }} onSemConfirmacao={() => { pixOk.current = { id: null, centavos: pix.centavos }; setPix(null); void enviar(pix.r); }}
        />
      )}
      <LiberarDesconto pedido={erros.precisa_da_gerente} motivo={erros.venda} salvarDeNovo={() => { if (ultimoRecebimento.current) void enviar(ultimoRecebimento.current); }} />
    </TemaDoCockpit>
  );
}
