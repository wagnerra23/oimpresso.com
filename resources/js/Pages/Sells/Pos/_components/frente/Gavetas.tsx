// O que não é a venda do momento: suspensas, vendas recentes, troca, caixa do dia e despesa.
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { formatDecimalPtBR, parseDecimalPtBR } from '@/Lib/numberPtBR';
import { printSaleReceipt } from '@/Lib/printSaleReceipt';
import { quantas } from './carrinho';
import { Botoes, CampoDaJanela, Faixa, Janela, LinhaDeValor, Opcao } from './Janela';
import { ler, postarDevolucao, diaEHora, type Recente, type Suspensa, type Turno, type VendaDaTroca } from './servidor';
import { brl } from '../pos';

const lerValor = (t: string) => { const n = parseDecimalPtBR(t); return t.trim() !== '' && Number.isFinite(n) ? Math.round(n * 100) / 100 : null; };
const Falhou = ({ texto }: { texto: string }) => <p role="alert" className="text-sm text-destructive">{texto}</p>;

export function Suspensas({ lista, erro, retomando, onRetomar, onFechar }: { lista: Suspensa[] | null; erro: string; retomando: boolean; onRetomar: (id: number) => void; onFechar: () => void }) {
  return (
    <Janela titulo="Vendas suspensas" lado onFechar={onFechar}>
      {erro && <Falhou texto={erro} />}
      {lista === null ? !erro && <p className="text-muted-foreground">Buscando…</p> : lista.length === 0 ? <p className="text-muted-foreground">Nenhuma venda suspensa nesta loja.</p> : (
        <ul className="divide-y divide-border">
          {lista.map((v) => (
            <Inline key={v.id} gap={3} asChild><li className="py-3">
              <span className="min-w-0 flex-1"><strong className="block truncate font-semibold">{v.nome || 'Sem nome'}</strong><small className="block text-sm text-muted-foreground">{diaEHora(v.quando)} · {quantas(v.pecas)} · {brl.format(v.total)}{v.quem && ` · ${v.quem}`}</small></span>
              <Button type="button" variant="outline" className="h-11" disabled={retomando} aria-label={`Retomar ${v.nome || 'venda sem nome'}`} onClick={() => onRetomar(v.id)}>Retomar</Button>
            </li></Inline>
          ))}
        </ul>
      )}
    </Janela>
  );
}

/** As vendas recentes, para reimprimir ou trocar. `soTroca` abre pela ação Troca. */
export function Recentes({ soTroca, podeTrocar, podeImprimir, onTrocar, onFechar }: { soTroca: boolean; podeTrocar: boolean; podeImprimir: boolean; onTrocar: (id: number) => void; onFechar: () => void }) {
  const [q, setQ] = useState('');
  const [vendas, setVendas] = useState<Recente[] | null>(null);
  const [erro, setErro] = useState('');
  useEffect(() => {
    const corta = new AbortController();
    const t = window.setTimeout(() => {
      ler<{ vendas: Recente[] }>(`/loja/frente-de-caixa/recentes?${new URLSearchParams({ q: q.trim() }).toString()}`, corta.signal)
        .then((r) => { setVendas(r.vendas); setErro(''); }).catch(() => { if (!corta.signal.aborted) setErro('Não deu para buscar as vendas. Confira a internet.'); });
    }, q === '' ? 0 : 250);
    return () => { window.clearTimeout(t); corta.abort(); };
  }, [q]);
  return (
    <Janela titulo={soTroca ? 'Troca: de qual venda?' : 'Vendas recentes'} lado onFechar={onFechar}>
      <CampoDaJanela rotulo="Número da venda ou nome do cliente" autoFocus value={q} onChange={(e) => setQ(e.target.value)} />
      {erro && <Falhou texto={erro} />}
      {vendas !== null && vendas.length === 0 && !erro && <p className="text-muted-foreground">Nenhuma venda encontrada.</p>}
      <ul className="divide-y divide-border">
        {(vendas ?? []).map((v) => (
          <Inline key={v.id} wrap asChild><li className="py-3">
            <span className="min-w-40 flex-1"><strong className="block font-semibold">{v.numero} · {brl.format(v.total)}</strong><small className="block text-sm text-muted-foreground">{diaEHora(v.data)} · {v.cliente}</small></span>
            {podeTrocar && <Button type="button" variant="outline" className="h-11" aria-label={`Trocar peça da venda ${v.numero}`} onClick={() => onTrocar(v.id)}>Trocar</Button>}
            {!soTroca && podeImprimir && <Button type="button" variant="outline" className="h-11" aria-label={`Imprimir a venda ${v.numero}`} onClick={() => { void printSaleReceipt({ printUrl: `/sells/${v.id}/print`, invoiceNo: v.numero }).catch(() => setErro('Não deu para imprimir. Tente de novo.')); }}>Imprimir</Button>}
          </li></Inline>
        ))}
      </ul>
    </Janela>
  );
}

/**
 * O que volta. A devolução é gravada na hora, como vale do cliente cadastrado, e o crédito entra na venda nova.
 * Venda sem cliente cadastrado ou ainda não paga vai para a devolução completa, que tem as outras saídas.
 */
export function Troca({ venda, loja, onPronta, onFechar }: { venda: number; loja: number; onPronta: (cliente: number, credito: number) => void; onFechar: () => void }) {
  const [v, setV] = useState<VendaDaTroca | null>(null);
  const [erro, setErro] = useState('');
  const [volta, setVolta] = useState<Record<number, string>>({});
  const [motivo, setMotivo] = useState('desistencia');
  const [previa, setPrevia] = useState<{ pedido: string; total: number } | null>(null);
  const [enviando, setEnviando] = useState(false);
  const indo = useRef(false);
  useEffect(() => {
    ler<VendaDaTroca>(`/vendas/devolucoes/venda/${venda}/pecas?loja=${loja}`).then((r) => {
      setV(r);
      const so = r.linhas.filter((l) => l.saldo > 0);
      if (so.length === 1 && so[0]) setVolta({ [so[0].sell_line_id]: '1' });
    }).catch(() => setErro('Não deu para abrir esta venda. Ela pode ser de outra loja ou de outra pessoa.'));
  }, [venda, loja]);

  const linhas = (v?.linhas ?? []).filter((l) => l.saldo > 0);
  const quantidade = (l: { sell_line_id: number; saldo: number; permite_decimal: boolean }) => { const n = parseDecimalPtBR(volta[l.sell_line_id] ?? ''); return Number.isFinite(n) && n > 0 && n <= l.saldo && (l.permite_decimal || Number.isInteger(n)) ? n : null; };
  const marcadas = linhas.filter((l) => volta[l.sell_line_id] !== undefined);
  const certas = marcadas.length > 0 && marcadas.every((l) => quantidade(l) !== null);
  const corpo = v && certas ? {
    itens: marcadas.map((l) => ({ sell_line_id: l.sell_line_id, quantidade: quantidade(l), resolucao: 'devolver', motivo, causa: null })),
    desconto_tipo: v.desconto.tipo, desconto_valor: v.desconto.valor, receber_agora: true, financeiro: { opcao: 'vale' },
  } : null;
  const pedido = corpo ? JSON.stringify(corpo) : '';
  useEffect(() => {
    if (pedido === '') return undefined;
    let vale = true;
    const t = window.setTimeout(() => {
      void postarDevolucao<{ ocorrencia_total: number }>(`/vendas/devolucoes/venda/${venda}/previa`, JSON.parse(pedido) as Record<string, unknown>).then((r) => {
        if (!vale) return;
        if (r.ok) { setPrevia({ pedido, total: r.dados.ocorrencia_total }); setErro(''); } else setErro(r.mensagem);
      });
    }, 200);
    return () => { vale = false; window.clearTimeout(t); };
  }, [pedido, venda]);
  const pronta = previa !== null && previa.pedido === pedido && previa.total > 0;
  const serve = v !== null && v.aceita_vale && v.paga;

  const concluir = async () => {
    if (!v || !corpo || !pronta || indo.current) return;
    indo.current = true;
    setEnviando(true);
    const r = await postarDevolucao<{ ocorrencia: { id: number } }>(`/vendas/devolucoes/venda/${venda}/concluir`, corpo);
    setEnviando(false);
    if (r.ok) { onPronta(v.contact_id, previa.total); return; }
    // Sem resposta clara não se sabe se gravou: não deixa repetir às cegas.
    if (!r.duvida) indo.current = false;
    setErro(r.duvida ? `${r.mensagem} Confira em Vendas recentes se a troca foi gravada antes de repetir.` : r.mensagem);
  };

  return (
    <Janela titulo={v ? `Venda ${v.numero}: o que volta?` : 'Troca'} descricao={v?.cliente ?? undefined} onFechar={onFechar} onEnviar={() => { void concluir(); }}>
      {erro && <Falhou texto={erro} />}
      {!v && !erro && <p className="text-muted-foreground">Buscando as peças…</p>}
      {v && !serve && (
        <>
          <p>{v.aceita_vale ? 'Esta venda ainda tem valor a receber. A troca dela é feita na devolução completa, que acerta a dívida.' : 'Esta venda foi feita sem cliente cadastrado. A troca dela é feita na devolução completa.'}</p>
          <Button asChild className="h-12"><a href={`/vendas/devolucoes/venda/${venda}`}>Abrir a devolução completa</a></Button>
        </>
      )}
      {serve && linhas.length === 0 && <p className="text-muted-foreground">Todas as peças desta venda já voltaram.</p>}
      {serve && linhas.length > 0 && (
        <>
          <ul className="divide-y divide-border">
            {linhas.map((l) => {
              const marcada = volta[l.sell_line_id] !== undefined;
              const id = `troca-${l.sell_line_id}`;
              return (
                <Inline key={l.sell_line_id} gap={3} asChild><li className="py-2.5">
                  <Checkbox id={id} checked={marcada} onCheckedChange={(c) => setVolta((a) => { const { [l.sell_line_id]: _sai, ...resto } = a; return c === true ? { ...resto, [l.sell_line_id]: '1' } : resto; })} />
                  <Label variant="shadcn" htmlFor={id} className="min-h-11 min-w-0 flex-1 cursor-pointer flex-col items-start justify-center gap-0"><strong className="font-medium">{l.produto}</strong><small className="text-sm font-normal text-muted-foreground">{brl.format(l.preco_unitario)} cada</small></Label>
                  {marcada && l.saldo !== 1 && <Input variant="shadcn" aria-label={`Quantas voltam de ${l.produto}`} aria-invalid={quantidade(l) === null} inputMode="decimal" className="h-11 w-16 text-center md:text-base" value={volta[l.sell_line_id]} onChange={(e) => setVolta((a) => ({ ...a, [l.sell_line_id]: e.target.value }))} />}
                </li></Inline>
              );
            })}
          </ul>
          <Stack gap={2} align="stretch">
            <Label variant="shadcn" htmlFor="troca-motivo">Motivo</Label>
            <Select value={motivo} onValueChange={setMotivo}>
              <SelectTrigger variant="shadcn" id="troca-motivo" className="h-11 w-full data-[size=default]:h-11"><SelectValue /></SelectTrigger>
              <SelectContent>{v.motivos.map((m) => <SelectItem key={m.codigo} value={m.codigo}>{m.rotulo}</SelectItem>)}</SelectContent>
            </Select>
          </Stack>
          <Faixa rotulo="Crédito da troca" valor={pronta ? brl.format(previa.total) : '—'} tom={pronta ? 'bom' : 'neutro'} vivo />
          <p className="text-sm text-muted-foreground">Ao confirmar, a peça volta para o estoque e o valor fica de crédito do cliente. Ele entra sozinho na venda nova.</p>
          <Botoes onVoltar={onFechar}><Button type="submit" className="h-12 flex-[2]" disabled={!pronta || enviando}>{enviando ? 'Gravando…' : 'Confirmar a troca'}</Button></Botoes>
        </>
      )}
    </Janela>
  );
}

export function Caixa({ pode, vendaAberta, onFechar }: { pode: { fechar: boolean; movimentar: boolean }; vendaAberta: boolean; onFechar: () => void }) {
  const [turno, setTurno] = useState<Turno | null | undefined>(undefined);
  const [erro, setErro] = useState('');
  const [contado, setContado] = useState('');
  const [nota, setNota] = useState('');
  const [mexe, setMexe] = useState<'sangria' | 'suprimento' | null>(null);
  const [enviando, setEnviando] = useState(false);
  const buscar = () => { ler<{ turno: Turno | null }>('/loja/frente-de-caixa/turno').then((r) => setTurno(r.turno)).catch(() => setErro('Não deu para ler o caixa. Confira a internet.')); };
  useEffect(buscar, []);
  if (mexe && turno) return <MovimentarCaixa tipo={mexe} turno={turno} onFeito={() => { setMexe(null); buscar(); }} onFechar={() => setMexe(null)} />;
  const valor = lerValor(contado);
  const diferenca = turno && valor !== null ? Math.round((valor - turno.esperado) * 100) / 100 : 0;
  const fechar = () => {
    if (!turno || valor === null || enviando || vendaAberta) return;
    setEnviando(true);
    router.post('/cash-register/close-register', {
      user_id: turno.user_id, cash_register_id: turno.id, closing_amount: formatDecimalPtBR(valor), total_card_slips: turno.cartoes, total_cheques: turno.cheques, closing_note: nota,
    }, { onFinish: () => setEnviando(false) });
  };
  return (
    <Janela titulo="Caixa de hoje" descricao={turno ? `${turno.loja} · aberto em ${diaEHora(turno.aberto_em)}` : undefined} lado onFechar={onFechar} onEnviar={fechar}>
      {erro && <Falhou texto={erro} />}
      {turno === undefined && !erro && <p className="text-muted-foreground">Buscando…</p>}
      {turno === null && <><p className="text-muted-foreground">Seu caixa não está aberto.</p><Button asChild className="h-12"><a href="/cash-register/create">Abrir o caixa</a></Button></>}
      {turno && (
        <>
          <Stack gap={2} align="stretch">
            <LinhaDeValor rotulo="Troco inicial" valor={brl.format(turno.troco_inicial)} />
            {turno.formas.map((f) => <LinhaDeValor key={f.chave} rotulo={f.rotulo} valor={brl.format(f.vendas)} />)}
            {turno.devolucoes !== 0 && <LinhaDeValor rotulo="Devolvido em dinheiro" valor={brl.format(-Math.abs(turno.devolucoes))} />}
            {turno.despesas !== 0 && <LinhaDeValor rotulo="Despesas em dinheiro" valor={brl.format(-Math.abs(turno.despesas))} />}
            {turno.movimentos !== 0 && <LinhaDeValor rotulo="Retiradas e reforços" valor={brl.format(turno.movimentos)} />}
          </Stack>
          <Faixa rotulo="Dinheiro na gaveta" valor={brl.format(turno.esperado)} />
          {pode.movimentar && <Grid cols={2} gap={2}><Opcao onClick={() => setMexe('sangria')}>Retirar dinheiro</Opcao><Opcao onClick={() => setMexe('suprimento')}>Pôr dinheiro</Opcao></Grid>}
          {pode.fechar && (turno.confere_por_forma
            ? <Button asChild className="h-12"><a href={`/cash-register/close-register/${turno.id}`}>Conferir e fechar o caixa</a></Button>
            : (
              <>
                <CampoDaJanela rotulo="Dinheiro contado" grande inputMode="decimal" placeholder="0,00" value={contado} onChange={(e) => setContado(e.target.value)} />
                {valor !== null && <Faixa rotulo={diferenca === 0 ? 'Confere' : diferenca < 0 ? 'Faltando' : 'Sobrando'} valor={brl.format(Math.abs(diferenca))} tom={diferenca === 0 ? 'bom' : 'ruim'} vivo />}
                <CampoDaJanela rotulo="Observação (opcional)" value={nota} maxLength={255} onChange={(e) => setNota(e.target.value)} />
                {vendaAberta && <p className="text-sm text-warning-fg">Termine ou suspenda a venda que está na tela antes de fechar.</p>}
                <Botoes onVoltar={onFechar}><Button type="submit" className="h-12 flex-[2]" disabled={valor === null || enviando || vendaAberta}>Fechar caixa</Button></Botoes>
              </>
            ))}
        </>
      )}
    </Janela>
  );
}

function MovimentarCaixa({ tipo, turno, onFeito, onFechar }: { tipo: 'sangria' | 'suprimento'; turno: Turno; onFeito: () => void; onFechar: () => void }) {
  const [texto, setTexto] = useState('');
  const [motivo, setMotivo] = useState('');
  const [erro, setErro] = useState('');
  const [enviando, setEnviando] = useState(false);
  const chave = useRef(novaChaveDeEnvio()); // reenviar o mesmo movimento conta uma vez
  const tira = tipo === 'sangria';
  const valor = lerValor(texto) ?? 0;
  const fica = Math.round((turno.esperado + (tira ? -valor : valor)) * 100) / 100;
  const certo = valor > 0 && fica >= 0 && motivo.trim() !== '';
  const enviar = () => {
    if (!certo || enviando) return;
    setEnviando(true);
    router.post(`/financeiro/caixa/${turno.id}/movimentos`, { tipo, valor, motivo: motivo.trim(), idempotency_key: chave.current }, {
      preserveScroll: true, preserveState: true, onSuccess: onFeito, onError: (e) => setErro(Object.values(e)[0] ?? 'Não foi possível registrar.'), onFinish: () => setEnviando(false),
    });
  };
  return (
    <Janela titulo={tira ? 'Retirar dinheiro do caixa' : 'Pôr dinheiro no caixa'} descricao="Fica registrado com a hora e o seu nome." onFechar={onFechar} onEnviar={enviar}>
      <LinhaDeValor rotulo="Na gaveta agora" valor={brl.format(turno.esperado)} />
      <CampoDaJanela rotulo="Valor" grande autoFocus inputMode="decimal" placeholder="0,00" value={texto} onChange={(e) => setTexto(e.target.value)} />
      <CampoDaJanela rotulo="Motivo" maxLength={255} placeholder={tira ? 'Ex.: levado ao cofre' : 'Ex.: troco'} value={motivo} onChange={(e) => setMotivo(e.target.value)} />
      <Faixa rotulo={fica < 0 ? 'Passa do que há na gaveta' : 'Fica na gaveta'} valor={brl.format(Math.abs(fica))} tom={fica < 0 ? 'ruim' : 'neutro'} vivo />
      {erro && <Falhou texto={erro} />}
      <Botoes onVoltar={onFechar}><Button type="submit" className="h-12 flex-[2]" disabled={!certo || enviando}>{tira ? 'Retirar' : 'Pôr no caixa'}</Button></Botoes>
    </Janela>
  );
}

/** Despesa paga com o dinheiro da gaveta: a mesma rota do Financeiro, já com o pagamento em dinheiro. */
export function Despesa({ loja, onFeita, onFechar }: { loja: number; onFeita: (msg: string) => void; onFechar: () => void }) {
  const [oque, setOque] = useState('');
  const [texto, setTexto] = useState('');
  const [erro, setErro] = useState('');
  const [enviando, setEnviando] = useState(false);
  const chave = useRef(novaChaveDeEnvio());
  const valor = lerValor(texto) ?? 0;
  const enviar = async () => {
    if (enviando) return;
    if (oque.trim() === '' || valor <= 0) { setErro(valor <= 0 ? 'Informe o valor.' : 'Escreva o que foi pago.'); return; }
    setEnviando(true);
    setErro('');
    const agora = new Date();
    agora.setMinutes(agora.getMinutes() - agora.getTimezoneOffset());
    const v = valor.toFixed(2).replace('.', ',');
    const corpo = new URLSearchParams({
      location_id: String(loja), transaction_date: agora.toISOString().slice(0, 16), final_total: v, additional_notes: oque.trim(), idempotency_key: chave.current,
      'payment[0][method]': 'cash', 'payment[0][amount]': v, 'payment[0][note]': '',
    });
    try {
      const r = await fetch('/expenses', {
        method: 'POST', credentials: 'same-origin', body: corpo,
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '', 'Content-Type': 'application/x-www-form-urlencoded' },
      });
      const j = (await r.json().catch(() => null)) as { success?: number | boolean; msg?: string } | null;
      if (r.ok && j?.success) { onFeita(j.msg ?? 'Despesa lançada.'); return; }
      setErro(j?.msg ?? 'Não deu para lançar a despesa.');
    } catch { setErro('A internet caiu no meio. Tente de novo: a mesma despesa não entra duas vezes.'); }
    setEnviando(false);
  };
  return (
    <Janela titulo="Lançar despesa" descricao="Sai do dinheiro da gaveta e aparece no fechamento." onFechar={onFechar} onEnviar={() => { void enviar(); }}>
      <CampoDaJanela rotulo="O que foi pago" autoFocus maxLength={255} placeholder="Ex.: entrega do motoboy" value={oque} onChange={(e) => setOque(e.target.value)} />
      <CampoDaJanela rotulo="Valor" grande inputMode="decimal" placeholder="0,00" value={texto} onChange={(e) => setTexto(e.target.value)} />
      {erro && <Falhou texto={erro} />}
      <Inline gap={2} align="stretch"><Button type="button" variant="outline" className="h-12 flex-1" onClick={onFechar}>Voltar</Button><Button type="submit" className="h-12 flex-[2]" disabled={enviando}>Lançar</Button></Inline>
    </Janela>
  );
}
