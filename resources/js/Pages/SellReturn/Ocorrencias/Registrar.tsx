// SellReturn/Ocorrencias/Registrar — registro de uma ocorrência de devolução de venda
// (/vendas/devolucoes/venda/{venda}). ADR 0465, onda 1, passo 3.
//
// O que a tela faz:
//   - mostra, por linha da venda, o SALDO (vendido − já voltou − reservado) e em qual ocorrência
//     cada parte já voltou ("já voltou 3 na DV-0001");
//   - motivo e depósito por item; o motivo sugere o depósito ("motivo → depósito" da empresa);
//   - salva o rascunho NO SERVIDOR (mesmo DV-xxxx a cada salvamento; ?rascunho= retoma);
//   - conclui: confirma e, com a mercadoria na mão, recebe (efetiva) num passo só.
//
// REGRA MESTRE: esta tela não decide valor nem estoque. O total ao lado é PRÉVIA (a mesma conta
// do ProductUtil::calculateInvoiceTotal); o que vale é o total que o servidor devolve ao salvar,
// e o saldo é conferido de novo no servidor, com as linhas da venda travadas.
// Layout do protótipo Devolução V3.2 (seções numeradas + painel lateral, "Itens e resolução").
// Refs: Registrar.charter.md · Registrar.casos.md (UC-DVREG-*) · ADR 0465 · ADR 0093

import { useEffect, useMemo, useRef, useState } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { CircleCheck, FileText, Info, Landmark, Package, TriangleAlert } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { AvisoConferencia, SecaoDevolucao } from '../_components/secao';
import { lerFila, urlDoRegistro } from '../_components/devolucaoFila';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { parseDecimalPtBR as numBR } from '@/Lib/numberPtBR';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { ESTADOS, enviar, fmtBRL } from './_components/ocorrencia';

// ──────────────────────────────────────────────────────────────
// TIPOS — paridade DevolucaoVendaController@registrar
// ──────────────────────────────────────────────────────────────
interface OcorrenciaDaLinha {
  id: number;
  numero: string;
  estado: string;
  quantidade: number;
}

interface Linha {
  sell_line_id: number;
  produto: string;
  sku: string | null;
  unidade: string;
  permite_decimal: boolean;
  preco_unitario: number;
  vendida: number;
  devolvida: number;
  reservada: number;
  saldo: number;
  ocorrencias: OcorrenciaDaLinha[];
}

interface Venda {
  id: number;
  numero: string;
  data: string;
  cliente: string | null;
  local: string | null;
  location_id: number;
  imposto: { nome: string; percentual: number } | null;
  desconto_sugerido: { tipo: 'fixed' | 'percentage'; valor: number };
  linhas: Linha[];
  cliente_aceita_vale: boolean; // US-VEST-021 — falso no "Cliente padrão"
  devolucao: { id: number; numero: string; total: number; pago: number; a_pagar: number; situacao: string } | null;
}

/** POST /vendas/devolucoes/venda/{venda}/previa — a conta do servidor (UC-DVREG-09). */
interface PreviaFinanceira {
  ocorrencia_total: number;
  acumulado_antes: number;
  total: number; // a devolução da venda depois desta ocorrência
  ja_pago_ao_cliente: number;
  devido_ao_cliente: number;
  financeiro: {
    tem_titulo: boolean;
    em_aberto_na_venda: number;
    ja_abatido: number;
    abate: number;
    credito: number;
  } | null;
}

interface Motivo {
  codigo: string;
  rotulo: string;
  destino_tipo: 'estoque' | 'perda';
  destino_location_id: number | null; // null = o local da venda
  padrao_tipo: string;
}

interface Rascunho {
  id: number;
  numero: string;
  motivo_geral: string | null;
  desconto_tipo: 'fixed' | 'percentage';
  desconto_valor: number;
  antes_imposto: number;
  total: number;
  itens: { sell_line_id: number; quantidade: number; motivo: string | null; destino_tipo: string; destino_location_id: number | null }[];
}

/** Onda 2 · a venda pode ter NF-e de devolução? Null = flag desligada ou sem permissão fiscal. */
interface NfeDaVenda {
  disponivel: boolean;
  motivo: string | null;
  modelo: string | null;
  numero: string | null;
  avisos: string[];
}

interface Props {
  venda: Venda;
  motivos: Motivo[];
  locais: { id: number; nome: string }[];
  rascunho: Rascunho | null;
  nfe: NfeDaVenda | null;
}

interface OcorrenciaSalva {
  id: number;
  numero: string;
  estado: string;
  antes_imposto: number;
  imposto: number;
  desconto: number;
  total: number;
}

interface ItemForm {
  quantidade: string;
  motivo: string;
  destino: string; // 'perda' | 'loc:<id>'
}

const SEM_MOTIVO = '__sem__';
const PERDA = 'perda';

const txt = (n: number): string => (n ? String(n).replace('.', ',') : '');

/** "já voltou 3 na DV-0001 e 2 na DV-0002" — e o que está reservado, esperando o recebimento. */
function jaVoltou(l: Linha): string | null {
  const efetivadas = l.ocorrencias.filter((o) => o.estado !== 'aguardando_recebimento');
  const reservadas = l.ocorrencias.filter((o) => o.estado === 'aguardando_recebimento');
  const partes: string[] = [];
  if (efetivadas.length) {
    partes.push(`já voltou ${efetivadas.map((o) => `${fmtQtd(o.quantidade)} na ${o.numero}`).join(' e ')}`);
  }
  if (reservadas.length) {
    partes.push(`${reservadas.map((o) => `${fmtQtd(o.quantidade)} reservado na ${o.numero}`).join(' e ')} (aguardando recebimento)`);
  }
  return partes.length ? partes.join(' · ') : null;
}

const rotulo = 'text-[10.5px] font-semibold uppercase tracking-[.04em] text-[var(--text-dim)]';

export default function OcorrenciaRegistrar({ venda, motivos, locais, rascunho, nfe }: Props) {
  const localDaVenda = `loc:${venda.location_id}`;
  const destinoDoMotivo = (codigo: string): string => {
    const m = motivos.find((x) => x.codigo === codigo);
    if (!m) return localDaVenda;
    if (m.destino_tipo === 'perda') return PERDA;
    return m.destino_location_id ? `loc:${m.destino_location_id}` : localDaVenda;
  };

  const [itens, setItens] = useState<ItemForm[]>(() =>
    venda.linhas.map((l) => {
      const r = rascunho?.itens.find((i) => i.sell_line_id === l.sell_line_id);
      if (!r) return { quantidade: '', motivo: SEM_MOTIVO, destino: localDaVenda };
      return {
        quantidade: txt(r.quantidade),
        motivo: r.motivo ?? SEM_MOTIVO,
        destino: r.destino_tipo === PERDA ? PERDA : `loc:${r.destino_location_id ?? venda.location_id}`,
      };
    }),
  );
  const [descontoTipo, setDescontoTipo] = useState<'fixed' | 'percentage'>(rascunho?.desconto_tipo ?? venda.desconto_sugerido.tipo);
  const [descontoValor, setDescontoValor] = useState<string>(txt(rascunho ? rascunho.desconto_valor : venda.desconto_sugerido.valor));
  const [motivoGeral, setMotivoGeral] = useState(rascunho?.motivo_geral ?? '');
  const [receberAgora, setReceberAgora] = useState(true);
  // US-VEST-021 — pagar ao cliente depois (fica "A pagar" na lista) ou já como vale-troca.
  const [pagamento, setPagamento] = useState<'depois' | 'vale'>('depois');
  // Onda 2: a NF-e de devolução sai no recebimento, dentro do fluxo. Ligada por padrão quando a venda
  // tem nota; a devolução fica salva mesmo se a nota for recusada (dá para emitir pela gaveta).
  const [emitirNfe, setEmitirNfe] = useState(nfe?.disponivel ?? false);
  const [salva, setSalva] = useState<OcorrenciaSalva | null>(
    rascunho
      ? { id: rascunho.id, numero: rascunho.numero, estado: 'rascunho', antes_imposto: rascunho.antes_imposto, imposto: 0, desconto: rascunho.desconto_valor, total: rascunho.total }
      : null,
  );
  const [enviando, setEnviando] = useState(false);

  const mudar = (i: number, campo: keyof ItemForm, valor: string) =>
    setItens((xs) =>
      xs.map((x, j) => {
        if (j !== i) return x;
        // O motivo sugere o depósito ("motivo → depósito" da empresa); a pessoa pode trocar depois.
        if (campo === 'motivo') return { ...x, motivo: valor, destino: valor === SEM_MOTIVO ? x.destino : destinoDoMotivo(valor) };
        return { ...x, [campo]: valor };
      }),
    );

  // R1 na tela: até o saldo; fração só quando a unidade aceita. O servidor confere de novo.
  const erros = venda.linhas.map((l, i) => {
    const q = numBR(itens[i]?.quantidade ?? '');
    if (Number.isNaN(q) || q < 0) return 'Quantidade inválida.';
    if (q > l.saldo + 0.00001) return `Até ${fmtQtd(l.saldo)}.`;
    if (!l.permite_decimal && !Number.isInteger(q)) return 'Esta unidade não aceita fração.';
    return null;
  });
  const escolhidos = venda.linhas
    .map((l, i) => ({ l, f: itens[i]!, q: numBR(itens[i]?.quantidade ?? '') }))
    .filter((x) => x.q > 0 && !Number.isNaN(x.q));
  const semMotivo = escolhidos.filter((x) => x.f.motivo === SEM_MOTIVO).length;
  const valido = escolhidos.length > 0 && erros.every((e) => e === null) && !Number.isNaN(numBR(descontoValor));

  // Prévia: a conta do ProductUtil::calculateInvoiceTotal (subtotal − desconto + imposto sobre o líquido).
  const previa = useMemo(() => {
    const antes = escolhidos.reduce((s, x) => s + x.q * x.l.preco_unitario, 0);
    const dv = numBR(descontoValor) || 0;
    const desconto = descontoTipo === 'percentage' ? (dv / 100) * antes : dv;
    const imposto = venda.imposto ? (venda.imposto.percentual / 100) * (antes - desconto) : 0;
    return { antes, desconto, imposto, total: antes + imposto - desconto };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [itens, descontoTipo, descontoValor]);

  const pedido = () => ({
    rascunho_id: salva?.estado === 'rascunho' ? salva.id : null,
    itens: escolhidos.map(({ l, f, q }) => ({
      sell_line_id: l.sell_line_id,
      quantidade: q,
      motivo: f.motivo === SEM_MOTIVO ? null : f.motivo,
      destino_tipo: f.destino === PERDA ? 'perda' : 'estoque',
      destino_location_id: f.destino === PERDA ? null : Number(f.destino.replace('loc:', '')),
    })),
    desconto_tipo: descontoTipo,
    desconto_valor: numBR(descontoValor) || 0,
    motivo_geral: motivoGeral.trim() || null,
  });

  // UC-DVREG-09 · prévia financeira pelo servidor: total da ocorrência e o que a devolução da venda
  // faz no título dela (abate) ou vira crédito do cliente. Só leitura; a última resposta vale.
  const [previaFin, setPreviaFin] = useState<PreviaFinanceira | null>(null);
  const [previaErro, setPreviaErro] = useState<string | null>(null);
  const pedidoDaPrevia = valido ? JSON.stringify(pedido()) : '';
  const ultima = useRef(0);
  useEffect(() => {
    if (!pedidoDaPrevia) {
      setPreviaFin(null);
      setPreviaErro(null);
      return;
    }
    const vez = ++ultima.current;
    const espera = window.setTimeout(async () => {
      const r = await enviar<PreviaFinanceira>(`/vendas/devolucoes/venda/${venda.id}/previa`, 'POST', JSON.parse(pedidoDaPrevia));
      if (vez !== ultima.current) return;
      if (!r.ok || !r.dados) {
        setPreviaFin(null);
        setPreviaErro(r.mensagem);
        return;
      }
      setPreviaFin(r.dados);
      setPreviaErro(null);
    }, 400);
    return () => window.clearTimeout(espera);
  }, [pedidoDaPrevia, venda.id]);
  // Dupla prova à vista: o total da tela e o do servidor têm de bater.
  const totalDivergente = previaFin !== null && Math.abs(previaFin.ocorrencia_total - previa.total) > 0.005;
  const abateAgora = previaFin?.financeiro ? Math.max(0, previaFin.financeiro.abate - previaFin.financeiro.ja_abatido) : 0;

  const totalSaldo = venda.linhas.reduce((s, l) => s + l.saldo, 0);
  const devolverTudo = () =>
    setItens((xs) => xs.map((x, i) => ({ ...x, quantidade: txt(venda.linhas[i]?.saldo ?? 0) })));

  const salvarRascunho = async () => {
    if (!valido) return;
    setEnviando(true);
    const r = await enviar<{ ocorrencia: OcorrenciaSalva }>(`/vendas/devolucoes/venda/${venda.id}/rascunho`, 'POST', pedido());
    setEnviando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    setSalva(r.dados.ocorrencia);
    // Recarregar a página retoma o mesmo rascunho.
    const url = new URL(window.location.href);
    url.searchParams.set('rascunho', String(r.dados.ocorrencia.id));
    window.history.replaceState(window.history.state, '', url.toString());
    toast.success(`Rascunho ${r.dados.ocorrencia.numero} salvo.`);
  };

  const concluir = async () => {
    if (!valido) return;
    setEnviando(true);
    const r = await enviar<{
      ocorrencia: OcorrenciaSalva;
      mensagem: string;
      vale?: { ok: boolean; mensagem: string; valor: string | null };
      nfe?: { ok: boolean; mensagem: string };
    }>(`/vendas/devolucoes/venda/${venda.id}/concluir`, 'POST', {
      ...pedido(),
      receber_agora: receberAgora,
      vale_troca: receberAgora && pagamento === 'vale',
      emitir_nfe: receberAgora && emitirNfe && (nfe?.disponivel ?? false),
    });
    setEnviando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    const oc = r.dados.ocorrencia;
    toast.success(`${oc.numero}: ${r.mensagem} Total ${fmtBRL(oc.total)}.`);
    const vale = r.dados.vale;
    if (vale?.ok) toast.success(`Vale-troca de ${fmtBRL(Number(vale.valor))} no saldo do cliente.`);
    // A devolução já foi salva: o vale pode ser dado depois pela gaveta; o aviso diz o porquê.
    if (vale && !vale.ok) toast.error(`A devolução foi salva, mas o vale-troca não: ${vale.mensagem}`);
    const nota = r.dados.nfe;
    if (nota?.ok) toast.success(nota.mensagem);
    if (nota && !nota.ok) toast.error(`A devolução foi salva, mas a NF-e de devolução não: ${nota.mensagem} Dá para emitir pela gaveta.`);
    const fila = lerFila(window.location.search);
    if (fila.length) {
      toast.info(`Agora a venda seguinte — faltam ${fila.length}.`);
      router.visit(urlDoRegistro(fila));
    } else {
      router.visit(`/vendas/devolucoes?ver=${oc.id}`);
    }
  };

  const opcoesDestino = [
    ...locais.map((l) => ({ valor: `loc:${l.id}`, rotulo: l.id === venda.location_id ? `${l.nome} (local da venda)` : l.nome })),
    { valor: PERDA, rotulo: 'Perdas' },
  ];
  if (!locais.some((l) => l.id === venda.location_id)) {
    opcoesDestino.unshift({ valor: localDaVenda, rotulo: `${venda.local ?? 'Local da venda'} (local da venda)` });
  }
  const nomeDestino = (valor: string) => opcoesDestino.find((o) => o.valor === valor)?.rotulo ?? '—';

  return (
    <AppShellV2 title="Nova devolução de venda" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Devoluções', href: '/vendas/devolucoes' }, { label: 'Registrar' }]}>
      <Head title="Nova devolução de venda" />
      <div data-contract="cabecalho">
        <PageHeader
          title={salva ? `Devolução ${salva.numero}` : 'Nova devolução de venda'}
          subtitle={`Venda #${venda.numero} · ${venda.cliente ?? 'sem cliente'}`}
          actions={
            <Button asChild variant="outline">
              <Link href="/vendas/devolucoes">Voltar à lista</Link>
            </Button>
          }
        />
      </div>

      <Grid gap={4} className="mt-4 lg:grid-cols-[minmax(0,1fr)_336px]">
        <Stack gap={3} className="min-w-0">
          <SecaoDevolucao data-contract="venda-origem" passo={1} icone={<FileText />} titulo="Origem da devolução" sub="A venda finalizada que está voltando.">
            <Grid min="sm" gap={4} className="text-sm">
              <Stack gap={0}>
                <span className={rotulo}>Venda</span>
                <Link href={`/sells/${venda.id}`} className="font-mono font-semibold">
                  #{venda.numero}
                </Link>
                <span className="text-xs text-muted-foreground">Finalizada em {fmtData(venda.data)}</span>
              </Stack>
              <Stack gap={0}>
                <span className={rotulo}>Cliente</span>
                <strong className="break-words">{venda.cliente ?? '—'}</strong>
              </Stack>
              <Stack gap={0}>
                <span className={rotulo}>Entra no estoque de</span>
                <strong className="break-words">{venda.local ?? '—'}</strong>
                <span className="text-xs text-muted-foreground">Depois segue para o depósito de cada item</span>
              </Stack>
            </Grid>
            <Inline justify="end" className="mt-2">
              <Button asChild variant="ghost" size="sm">
                <Link href="/sell-return/create">Trocar venda</Link>
              </Button>
            </Inline>
          </SecaoDevolucao>

          <SecaoDevolucao
            data-contract="itens"
            passo={2}
            icone={<Package />}
            tom="success"
            titulo="Itens e resolução"
            sub="Quanto volta de cada item, por quê e para qual depósito. Limitado ao saldo da linha."
            semPadding
            direita={
              <Button type="button" variant="outline" size="sm" onClick={devolverTudo} disabled={totalSaldo <= 0} data-contract="devolver-tudo">
                Devolver todo o saldo
              </Button>
            }
          >
            <div className="overflow-x-auto">
              <table className="w-full text-[12.5px]" aria-label="Itens da venda, saldo e o que volta nesta devolução">
                <thead>
                  <tr className="border-b border-[var(--border)] bg-[var(--bg-2)] text-left text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)] [&>th]:font-semibold">
                    <th className="px-2.5 py-2">Item</th>
                    <th className="px-2.5 py-2 text-right">Saldo</th>
                    <th className="px-2.5 py-2 text-right">Volta agora</th>
                    <th className="px-2.5 py-2">Motivo → depósito</th>
                    <th className="px-2.5 py-2 text-right">Valor</th>
                  </tr>
                </thead>
                <tbody>
                  {venda.linhas.map((l, i) => {
                    const f = itens[i]!;
                    const q = numBR(f.quantidade);
                    const historico = jaVoltou(l);
                    return (
                      <tr key={l.sell_line_id} className="border-b border-[var(--border-2)] align-top" data-contract="linha">
                        <td className="px-2.5 py-2">
                          <strong className="block break-words">{l.produto}</strong>
                          <span className="text-xs text-muted-foreground">
                            {l.sku ? `${l.sku} · ` : ''}
                            {fmtBRL(l.preco_unitario)} /{l.unidade}
                          </span>
                          {historico && (
                            <span className="block text-xs text-[var(--text-dim)]" data-contract="ja-voltou">
                              {historico}
                            </span>
                          )}
                        </td>
                        <td className="px-2.5 py-2 text-right">
                          <strong className="font-mono">{fmtQtd(l.saldo)}</strong>
                          <span className="block text-xs text-muted-foreground">
                            de {fmtQtd(l.vendida)} · {fmtQtd(l.devolvida)} já dev.
                          </span>
                        </td>
                        <td className="px-2.5 py-2 text-right">
                          <Label htmlFor={`qtd-${l.sell_line_id}`} className="sr-only">
                            Quantidade de {l.produto} que volta agora
                          </Label>
                          <Input
                            id={`qtd-${l.sell_line_id}`}
                            inputMode="decimal"
                            className="ml-auto h-[35px] w-24 text-right font-mono"
                            value={f.quantidade}
                            disabled={l.saldo <= 0}
                            placeholder={l.saldo <= 0 ? '—' : '0'}
                            aria-invalid={erros[i] ? true : undefined}
                            onChange={(e) => mudar(i, 'quantidade', e.target.value)}
                          />
                          {erros[i] && <span className="block text-xs text-destructive">{erros[i]}</span>}
                        </td>
                        <td className="px-2.5 py-2">
                          <Stack gap={1}>
                            <Select value={f.motivo} onValueChange={(v) => mudar(i, 'motivo', v)} disabled={l.saldo <= 0}>
                              <SelectTrigger className="h-[35px] w-56" aria-label={`Motivo de ${l.produto}`}>
                                <SelectValue placeholder="Motivo" />
                              </SelectTrigger>
                              <SelectContent>
                                <SelectItem value={SEM_MOTIVO}>Sem motivo</SelectItem>
                                {motivos.map((m) => (
                                  <SelectItem key={m.codigo} value={m.codigo}>
                                    {m.rotulo}
                                  </SelectItem>
                                ))}
                              </SelectContent>
                            </Select>
                            <Select value={f.destino} onValueChange={(v) => mudar(i, 'destino', v)} disabled={l.saldo <= 0}>
                              <SelectTrigger className="h-[35px] w-56" aria-label={`Depósito de ${l.produto}`}>
                                <SelectValue placeholder="Depósito" />
                              </SelectTrigger>
                              <SelectContent>
                                {opcoesDestino.map((o) => (
                                  <SelectItem key={o.valor} value={o.valor}>
                                    → {o.rotulo}
                                  </SelectItem>
                                ))}
                              </SelectContent>
                            </Select>
                          </Stack>
                        </td>
                        <td className="px-2.5 py-2 text-right font-mono">{q > 0 ? fmtBRL(q * l.preco_unitario) : '—'}</td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </SecaoDevolucao>

          <SecaoDevolucao data-contract="conferencia" passo={3} icone={<CircleCheck />} titulo="Conferência" sub="O que esta devolução vai fazer.">
            <Stack gap={2}>
              {escolhidos.length === 0 ? (
                <AvisoConferencia tom="destructive" icone={<TriangleAlert />} titulo={totalSaldo > 0 ? 'Nenhum item com quantidade.' : 'Nada mais pode voltar.'}>
                  {totalSaldo > 0 ? 'Informe quanto de cada item está voltando.' : 'Tudo o que foi vendido já voltou ou está reservado em outra devolução.'}
                </AvisoConferencia>
              ) : (
                <AvisoConferencia tom="success" icone={<CircleCheck />} titulo={receberAgora ? 'Pronta para concluir.' : 'Pronta para confirmar.'}>
                  {escolhidos.map((x) => `${fmtQtd(x.q)} ${x.l.unidade} de ${x.l.produto} → ${nomeDestino(x.f.destino)}`).join('; ')}.
                </AvisoConferencia>
              )}
              {escolhidos.some((x) => x.f.destino === PERDA) && (
                <AvisoConferencia tom="info" icone={<Info />} titulo="Item vai para Perdas.">
                  Entra no estoque e sai num ajuste de perda: o estoque vendável não muda e a perda fica registrada.
                </AvisoConferencia>
              )}
              {semMotivo > 0 && (
                <AvisoConferencia tom="info" icone={<Info />} titulo={semMotivo === 1 ? 'Um item sem motivo.' : `${semMotivo} itens sem motivo.`}>
                  Sem motivo, o item volta para o depósito escolhido ao lado.
                </AvisoConferencia>
              )}
            </Stack>
          </SecaoDevolucao>
        </Stack>

        <Stack gap={3} data-contract="painel">
          <SecaoDevolucao titulo="Resultado da ocorrência" sub="Prévia; o servidor confere ao salvar.">
            <Stack gap={3} className="text-sm">
              <Grid asChild gap={1} className="grid-cols-[1fr_auto] gap-x-4">
              <dl data-contract="totais">
                <dt>Itens</dt>
                <dd className="text-right font-mono">{fmtBRL(previa.antes)}</dd>
                <dt>Desconto</dt>
                <dd className="text-right font-mono">− {fmtBRL(previa.desconto)}</dd>
                <dt>{venda.imposto ? `Imposto (${venda.imposto.nome})` : 'Imposto'}</dt>
                <dd className="text-right font-mono">{fmtBRL(previa.imposto)}</dd>
                <dt className="font-semibold">Valor que sai da venda</dt>
                <dd className="text-right font-mono font-semibold">{fmtBRL(previa.total)}</dd>
              </dl>
              </Grid>

              <Grid gap={2} className="grid-cols-[1fr_96px]">
                <Stack gap={1}>
                  <Label className={rotulo}>Desconto</Label>
                  <Select value={descontoTipo} onValueChange={(v) => setDescontoTipo(v as 'fixed' | 'percentage')}>
                    <SelectTrigger className="h-[35px]" aria-label="Tipo de desconto">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="fixed">Valor fixo</SelectItem>
                      <SelectItem value="percentage">Percentual</SelectItem>
                    </SelectContent>
                  </Select>
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="desconto-valor" className={rotulo}>
                    {descontoTipo === 'percentage' ? '%' : 'Valor'}
                  </Label>
                  <Input id="desconto-valor" inputMode="decimal" className="h-[35px] text-right font-mono" value={descontoValor} onChange={(e) => setDescontoValor(e.target.value)} />
                </Stack>
              </Grid>

              <Stack gap={1}>
                <Label htmlFor="motivo-geral" className={rotulo}>
                  Observação
                </Label>
                <Input id="motivo-geral" className="h-[35px]" value={motivoGeral} maxLength={255} onChange={(e) => setMotivoGeral(e.target.value)} placeholder="Opcional" />
              </Stack>

              {salva && (
                <p className="text-xs text-muted-foreground" data-contract="rascunho-salvo">
                  {ESTADOS[salva.estado]?.rotulo ?? salva.estado} {salva.numero} salvo no servidor · total {fmtBRL(salva.total)}
                </p>
              )}
            </Stack>
          </SecaoDevolucao>

          <SecaoDevolucao data-contract="previa-financeira" icone={<Landmark />} tom="info" titulo="Financeiro" sub="Conta a receber da venda e pagamento ao cliente">
            <Stack gap={2} className="text-sm">
              {!valido && <span className="text-muted-foreground">Informe o que volta para ver o efeito no Financeiro.</span>}
              {valido && previaErro && <span className="text-destructive">{previaErro}</span>}
              {valido && !previaErro && !previaFin && <span className="text-muted-foreground">Calculando…</span>}
              {valido && previaFin && (
                <>
                  {totalDivergente && (
                    <p className="text-destructive" data-contract="previa-divergente">
                      O servidor calculou {fmtBRL(previaFin.ocorrencia_total)} para esta ocorrência, diferente do total acima. Confira antes de concluir.
                    </p>
                  )}
                  {!receberAgora && (
                    <span className="text-muted-foreground">Sem a mercadoria, nada muda no Financeiro agora: o abatimento acontece quando ela for recebida.</span>
                  )}
                  {previaFin.acumulado_antes > 0 && (
                    <span>
                      A devolução da venda passa de {fmtBRL(previaFin.acumulado_antes)} para <strong>{fmtBRL(previaFin.total)}</strong>.
                    </span>
                  )}
                  {previaFin.ja_pago_ao_cliente > 0 && <span>Já pago ao cliente: {fmtBRL(previaFin.ja_pago_ao_cliente)}</span>}
                  {pagamento === 'depois' || !receberAgora ? (
                    previaFin.financeiro?.tem_titulo ? (
                      <>
                        <span>
                          Abate do título da venda: <strong>{fmtBRL(abateAgora)}</strong> (em aberto hoje:{' '}
                          {fmtBRL(Math.max(0, previaFin.financeiro.em_aberto_na_venda - previaFin.financeiro.ja_abatido))})
                        </span>
                        <span>
                          Crédito do cliente depois de concluir: <strong>{fmtBRL(previaFin.financeiro.credito)}</strong>
                          {previaFin.financeiro.credito > 0 && ' — fica "A pagar" na lista de devoluções'}
                        </span>
                      </>
                    ) : (
                      <span>
                        A venda não tem conta a receber em aberto no Financeiro: os <strong>{fmtBRL(previaFin.devido_ao_cliente)}</strong> ficam de crédito
                        para o cliente.
                      </span>
                    )
                  ) : (
                    <>
                      <span>
                        Vale-troca no saldo do cliente: <strong>{fmtBRL(previaFin.devido_ao_cliente)}</strong>
                      </span>
                      {previaFin.financeiro?.tem_titulo && (
                        <span className="text-xs text-muted-foreground">
                          O vale não abate o que o cliente deve: a venda continua com {fmtBRL(previaFin.financeiro.em_aberto_na_venda)} em aberto no Financeiro.
                        </span>
                      )}
                    </>
                  )}
                </>
              )}
              {receberAgora && (
                <RadioGroup value={pagamento} onValueChange={(v) => setPagamento(v as 'depois' | 'vale')} className="gap-2" data-contract="pagamento">
                  <Inline gap={2} className="items-start">
                    <RadioGroupItem id="pagar-depois" value="depois" />
                    <Label htmlFor="pagar-depois" className="font-normal">
                      Pagar depois — a devolução fica &quot;A pagar&quot; na lista
                    </Label>
                  </Inline>
                  <Inline gap={2} className="items-start">
                    <RadioGroupItem id="pagar-vale" value="vale" disabled={!venda.cliente_aceita_vale} />
                    <Label htmlFor="pagar-vale" className="font-normal">
                      Vale-troca — o que falta pagar vira saldo do cliente, para usar no caixa como Adiantamento
                      {!venda.cliente_aceita_vale && (
                        <span className="block text-xs text-muted-foreground">Indisponível: a venda é do Cliente padrão.</span>
                      )}
                    </Label>
                  </Inline>
                </RadioGroup>
              )}
            </Stack>
          </SecaoDevolucao>

          <Stack gap={2} data-contract="acoes">
            <Inline gap={2} className="items-start text-sm">
              <Checkbox id="receber-agora" checked={receberAgora} onCheckedChange={(v) => setReceberAgora(v === true)} />
              <Stack gap={0}>
                <Label htmlFor="receber-agora">A mercadoria já está aqui</Label>
                <span className="text-xs text-muted-foreground">
                  {receberAgora ? 'Concluir já devolve ao estoque e abate da venda.' : 'Fica aguardando o recebimento: reserva o saldo, sem mexer no estoque.'}
                </span>
              </Stack>
            </Inline>
            {nfe && (
              <Inline gap={2} className="items-start text-sm" data-contract="emitir-nfe">
                <Checkbox
                  id="emitir-nfe"
                  checked={receberAgora && emitirNfe && nfe.disponivel}
                  disabled={!receberAgora || !nfe.disponivel}
                  onCheckedChange={(v) => setEmitirNfe(v === true)}
                />
                <Stack gap={0}>
                  <Label htmlFor="emitir-nfe">Emitir a NF-e de devolução ao concluir</Label>
                  <span className="text-xs text-muted-foreground">
                    {!nfe.disponivel
                      ? nfe.motivo
                      : receberAgora
                        ? `Referencia a ${nfe.modelo === '65' ? 'NFC-e' : 'NF-e'} ${nfe.numero} da venda. A prévia fica na gaveta.`
                        : 'A nota sai quando a mercadoria for recebida.'}
                  </span>
                  {nfe.disponivel &&
                    nfe.avisos.map((a) => (
                      <span key={a} className="text-xs text-warning-fg" data-contract="emitir-nfe-aviso">
                        {a}
                      </span>
                    ))}
                </Stack>
              </Inline>
            )}
            <Button onClick={concluir} disabled={!valido || enviando} data-contract="concluir">
              {receberAgora ? 'Concluir ocorrência' : 'Confirmar e aguardar recebimento'}
            </Button>
            <Button variant="outline" onClick={salvarRascunho} disabled={!valido || enviando} data-contract="salvar-rascunho">
              Salvar rascunho
            </Button>
            {!valido && escolhidos.length > 0 && <span className="text-xs text-destructive">Corrija os pontos marcados nos itens.</span>}
          </Stack>
        </Stack>
      </Grid>
    </AppShellV2>
  );
}
