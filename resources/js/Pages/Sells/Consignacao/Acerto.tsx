// Sells/Consignacao/Acerto — acerto da remessa em consignação (/vendas/consignacoes/{id}/acerto).
// Roteiro Devolução V3.2, onda 8. Protótipo: `renderAcerto`/`fecharAc` (prototipo-ui/cowork/Wagner/
// devolucao-v3-2.html). Por item: Saiu · Já acertado · Em poder · Vendeu · Volta · Fica com ele ·
// A cobrar; "Tudo volta" / "Tudo vendido"; Vendeu + Volta ≤ Em poder. Conferência (nada informado,
// remessa continua aberta ou será encerrada, com ou sem NF-e de venda), painel "A cobrar do
// revendedor" e Financeiro (dinheiro, PIX, a prazo, crédito do revendedor).
// Decisões do Luiz (2026-12-14): o vendido vira venda normal em nome do revendedor; vale o preço da
// remessa; o crédito é o crédito do cliente (onda 3); o que faltar fica a receber.
// Na condicional (`tipo=condicional`, UC-VLOJ-106 a 115) a pessoa marca o que voltou e o botão "O que não voltou vira
// venda" preenche o resto. Sem `tipo`, nada muda.
// REGRA MESTRE: os números aqui são prévia; o servidor (ConsignacaoDaVenda) confere e grava.
// Refs: Acerto.charter.md · Acerto.casos.md (UC-CONSAC-*) · ADR 0465 · ADR 0093

import { useMemo, useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import SubNav from '@/Components/shared/SubNav';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { enviar, fmtBRL } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import { fmtQtdC, lerNumero, navDe, novaChave, textosDe, type AcertoResumo, type Local, type RemessaCabecalho, type RemessaItem, type TipoDaRemessa } from './_components/consignacao';

interface Props {
  remessa: RemessaCabecalho;
  itens: RemessaItem[];
  acertos: AcertoResumo[];
  depositos: Local[];
  credito: number;
  formas: { value: string; label: string }[];
  hoje: string;
  vencimento_padrao: string;
  /** Só na condicional. */
  tipo?: TipoDaRemessa;
}

interface Linha {
  vendeu: string;
  volta: string;
}

const dicasDe = (quem: string): Record<string, string> => ({
  dinheiro: 'Recebido agora; entra no caixa de hoje.',
  pix: 'Recebido agora; entra no caixa de hoje.',
  cartao_credito: 'Recebido agora na maquininha; entra no turno como cartão.',
  cartao_debito: 'Recebido agora na maquininha; entra no turno como cartão.',
  prazo: 'Gera conta a receber com vencimento.',
  credito: `Baixa do saldo de crédito do ${quem}.`,
});

const r4 = (n: number) => Math.round(n * 10000) / 10000;

export default function ConsignacaoAcerto({ remessa, itens, acertos, depositos, credito, formas, hoje, vencimento_padrao, tipo }: Props) {
  const tx = textosDe(tipo);
  const condicional = tipo === 'condicional';
  const dicas = dicasDe(tx.quem);
  const [linhas, setLinhas] = useState<Record<number, Linha>>(() => Object.fromEntries(itens.map((i) => [i.id, { vendeu: '0', volta: '0' }])));
  const [deposito, setDeposito] = useState(String(remessa.location_id));
  const [observacao, setObservacao] = useState(tx.observacaoPadrao);
  // Uma chave por envio: só troca quando o servidor respondeu. Se a rede caiu, o reenvio leva a mesma e não vira outra venda.
  const [chave, setChave] = useState(novaChave);
  const [forma, setForma] = useState('dinheiro');
  const [vencimento, setVencimento] = useState(vencimento_padrao);
  const [emitirNfe, setEmitirNfe] = useState(false);
  const [enviando, setEnviando] = useState(false);

  const calc = useMemo(() => {
    const porItem = itens.map((i) => {
      const l = linhas[i.id] ?? { vendeu: '0', volta: '0' };
      const vendeu = lerNumero(l.vendeu);
      const volta = lerNumero(l.volta);
      return { item: i, vendeu, volta, fica: r4(i.em_poder - vendeu - volta), acima: vendeu + volta > i.em_poder + 0.00001, cobrar: Math.round(vendeu * i.preco * 100) / 100 };
    });
    const T = porItem.reduce(
      (s, p) => ({
        ven: s.ven + p.vendeu,
        vol: s.vol + p.volta,
        fica: s.fica + Math.max(0, p.fica),
        vVen: s.vVen + p.vendeu * p.item.preco,
        vVol: s.vVol + p.volta * p.item.preco,
      }),
      { ven: 0, vol: 0, fica: 0, vVen: 0, vVol: 0 },
    );
    return { porItem, T: { ...T, vVen: Math.round(T.vVen * 100) / 100, vVol: Math.round(T.vVol * 100) / 100 }, erro: porItem.some((p) => p.acima) };
  }, [itens, linhas]);

  const { T } = calc;
  const nada = T.ven <= 0 && T.vol <= 0;
  const bloqueado = nada || calc.erro || enviando;
  const depositoNome = depositos.find((d) => String(d.id) === deposito)?.nome ?? remessa.local;

  const mudar = (id: number, campo: keyof Linha, valor: string) => setLinhas((m) => ({ ...m, [id]: { ...(m[id] ?? { vendeu: '0', volta: '0' }), [campo]: valor } }));
  // Vendeu preenche o resto em "Volta" (como no protótipo, enquanto a pessoa não mexeu na volta).
  // Na condicional não: a peça de que ninguém falou continua com o cliente.
  const mudarVendeu = (i: RemessaItem, valor: string) => {
    if (condicional) return mudar(i.id, 'vendeu', valor);
    const v = Math.min(Math.max(lerNumero(valor), 0), i.em_poder);
    setLinhas((m) => ({ ...m, [i.id]: { vendeu: valor, volta: String(r4(i.em_poder - v)).replace('.', ',') } }));
  };
  const tudo = (como: 'volta' | 'vendido') =>
    setLinhas(Object.fromEntries(itens.map((i) => [i.id, como === 'volta' ? { vendeu: '0', volta: fmtQtdC(i.em_poder) } : { vendeu: fmtQtdC(i.em_poder), volta: '0' }])));

  // Condicional: marcado o que voltou, o resto é o que o cliente levou.
  const restoViraVenda = () =>
    setLinhas((m) => Object.fromEntries(itens.map((i) => {
      const volta = m[i.id]?.volta ?? '0';
      return [i.id, { volta, vendeu: fmtQtdC(Math.max(0, r4(i.em_poder - lerNumero(volta)))) }];
    })));

  const efeito = (): [string, string] => {
    if (T.vVen <= 0) return ['Nada a cobrar.', 'Tudo o que foi acertado volta ao estoque.'];
    if (forma === 'prazo') return [`Conta a receber nova: ${fmtBRL(T.vVen)}, vence em ${fmtData(vencimento)}.`, `Em nome de ${remessa.revendedor}, origem ${remessa.numero}.`];
    if (forma === 'credito') {
      const usa = Math.min(credito, T.vVen);
      const falta = Math.round((T.vVen - usa) * 100) / 100;
      return [
        `Baixa de ${fmtBRL(usa)} do crédito de ${remessa.revendedor} (saldo ${fmtBRL(credito)}).`,
        falta > 0 ? `O crédito não cobre: ${fmtBRL(falta)} viram conta a receber, vence em ${fmtData(vencimento)}.` : 'O crédito cobre o acerto inteiro.',
      ];
    }
    return [`Recebimento de ${fmtBRL(T.vVen)} no caixa de hoje.`, 'O título nasce e é baixado no mesmo acerto.'];
  };

  const fechar = async () => {
    setEnviando(true);
    const r = await enviar<{ ocorrencia: { numero: string }; remessa: { estado: string } }>(`${tx.base}/${remessa.id}/acerto`, 'POST', {
      itens: calc.porItem.filter((p) => p.vendeu > 0 || p.volta > 0).map((p) => ({ item_id: p.item.id, vendeu: p.vendeu, volta: p.volta })),
      deposito_location_id: Number(deposito),
      observacao,
      forma: T.vVen > 0 ? forma : null,
      vencimento: T.vVen > 0 && (forma === 'prazo' || forma === 'credito') ? vencimento : null,
      emitir_nfe: T.ven > 0 && emitirNfe,
      chave,
    });
    setEnviando(false);
    if (r.status !== 0) setChave(novaChave());
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    const enc = r.dados.remessa.estado === 'encerrada';
    toast.success(
      `Acerto ${r.dados.ocorrencia.numero} fechado: ${fmtBRL(T.vVen)} a cobrar, ${fmtQtdC(T.vol)} un de volta. ${tx.documento} ${remessa.numero}${enc ? ' encerrada.' : ' continua aberta.'}`,
    );
    router.visit(`${tx.base}?estado=todas&ver=${remessa.id}`);
  };

  const [ef1, ef2] = efeito();

  return (
    <>
      <Head title={`Acerto ${remessa.numero}`} />

      <div data-contract="cabecalho">
        <PageHeader
          title={tx.acerto}
          subtitle={`${remessa.numero} · ${remessa.revendedor}`}
          subnav={<SubNav items={navDe(tipo)} ariaLabel="Vendas e telas vinculadas" />}
          actions={
            <Button asChild variant="outline">
              <Link href={`${tx.base}?ver=${remessa.id}`}>{tx.voltar}</Link>
            </Button>
          }
        />
      </div>

      <Grid gap={4} className="mt-4 px-6 pb-6 lg:grid-cols-[minmax(0,1fr)_340px]">
        <Stack gap={4}>
          <Card data-contract="origem">
            <CardHeader>
              <CardTitle>1 · {tx.documento}</CardTitle>
              <CardDescription>De onde vem o acerto.</CardDescription>
            </CardHeader>
            <CardContent>
              <Grid gap={3} className="sm:grid-cols-3 text-sm">
                <Stack gap={0}>
                  <span className="text-xs uppercase tracking-wide text-muted-foreground">{tx.origem}</span>
                  <b className="font-mono">{remessa.numero}</b>
                  <span className="text-xs text-muted-foreground">
                    Saiu em {fmtData(remessa.saida_em)}
                    {remessa.devolver_ate ? ` · devolver até ${fmtData(remessa.devolver_ate)}` : ''}
                  </span>
                </Stack>
                <Stack gap={0}>
                  <span className="text-xs uppercase tracking-wide text-muted-foreground">{tx.Quem}</span>
                  <b>{remessa.revendedor}</b>
                  {remessa.rota && <span className="text-xs text-muted-foreground">{remessa.rota}</span>}
                </Stack>
                <Stack gap={0}>
                  <span className="text-xs uppercase tracking-wide text-muted-foreground">{condicional ? 'Com o cliente' : 'Em poder do revendedor'}</span>
                  <b className="font-mono">{fmtQtdC(itens.reduce((s, i) => s + i.em_poder, 0))} un</b>
                  <span className="text-xs text-muted-foreground">
                    {acertos.filter((a) => a.estado !== 'cancelada').length
                      ? `Acertos anteriores: ${acertos.filter((a) => a.estado !== 'cancelada').map((a) => a.numero).join(', ')}`
                      : 'Primeiro acerto'}
                  </span>
                </Stack>
              </Grid>
              <Grid gap={3} className="mt-4 sm:grid-cols-2">
                <Stack gap={1}>
                  <Label>{condicional ? 'Onde entra o que voltou' : 'Depósito de entrada do que sobrou'}</Label>
                  <Select value={deposito} onValueChange={setDeposito}>
                    <SelectTrigger aria-label={condicional ? 'Onde entra o que voltou' : 'Depósito de entrada do que sobrou'}>
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {depositos.map((d) => (
                        <SelectItem key={d.id} value={String(d.id)}>
                          {d.nome}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="obs-acerto">Observação</Label>
                  <Input id="obs-acerto" list="obs-acerto-lista" value={observacao} onChange={(e) => setObservacao(e.target.value)} maxLength={1000} />
                  <datalist id="obs-acerto-lista">
                    {tx.observacoes.map((o) => (
                      <option key={o} value={o} />
                    ))}
                  </datalist>
                </Stack>
              </Grid>
            </CardContent>
          </Card>

          <Card data-contract="itens">
            <CardHeader>
              <Inline justify="between" align="center" wrap gap={2}>
                <div>
                  <CardTitle>2 · {condicional ? 'O que voltou e o que ficou' : 'Acerto da remessa'}</CardTitle>
                  <CardDescription>{tx.acertoDescricao}</CardDescription>
                </div>
                <Inline gap={2}>
                  <Button type="button" variant="outline" size="sm" onClick={() => tudo('volta')}>{condicional ? 'Voltou tudo' : 'Tudo volta'}</Button>
                  <Button type="button" variant="outline" size="sm" onClick={() => (condicional ? restoViraVenda() : tudo('vendido'))}>{tx.tudoVendido}</Button>
                </Inline>
              </Inline>
            </CardHeader>
            <CardContent className="overflow-x-auto">
              <table className="w-full min-w-[760px] text-[12.5px]">
                <thead className="text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)]">
                  <tr>
                    <th className="py-1 text-left">Produto</th>
                    <th className="py-1 text-right">Saiu</th>
                    <th className="py-1 text-right">Já acertado</th>
                    <th className="py-1 text-right">{condicional ? 'Com o cliente' : 'Em poder'}</th>
                    <th className="py-1 text-right">{tx.vendeu}</th>
                    <th className="py-1 text-right">{condicional ? 'Voltou' : 'Volta'}</th>
                    <th className="py-1 text-right">{tx.fica}</th>
                    <th className="py-1 text-right">A cobrar</th>
                  </tr>
                </thead>
                <tbody>
                  {calc.porItem.map((p) => {
                    const i = p.item;
                    const l = linhas[i.id] ?? { vendeu: '0', volta: '0' };
                    return (
                      <tr key={i.id} className={`border-t border-[var(--border-2)] ${p.vendeu || p.volta ? '' : 'opacity-70'}`}>
                        <td className="py-1.5">
                          <b className="font-semibold">{i.produto}</b>
                          <span className="block text-xs text-muted-foreground">{i.sku} · {fmtBRL(i.preco)} /{i.unidade}</span>
                        </td>
                        <td className="py-1.5 text-right font-mono">{fmtQtdC(i.saiu)}</td>
                        <td className="py-1.5 text-right font-mono">{i.vendido || i.devolvido ? fmtQtdC(i.vendido + i.devolvido) : '—'}</td>
                        <td className="py-1.5 text-right font-mono font-semibold">{fmtQtdC(i.em_poder)}</td>
                        <td className="py-1.5 text-right">
                          <Input className="ml-auto h-8 w-20 text-right font-mono" inputMode="decimal" aria-label={condicional ? `Quantas ficaram de ${i.produto}` : `Quantidade vendida de ${i.produto}`} aria-invalid={p.acima || undefined}
                            disabled={i.em_poder <= 0} value={l.vendeu} onChange={(e) => mudarVendeu(i, e.target.value)} />
                        </td>
                        <td className="py-1.5 text-right">
                          <Input className="ml-auto h-8 w-20 text-right font-mono" inputMode="decimal" aria-label={condicional ? `Quantas voltaram de ${i.produto}` : `Quantidade que volta de ${i.produto}`} aria-invalid={p.acima || undefined}
                            disabled={i.em_poder <= 0} value={l.volta} onChange={(e) => mudar(i.id, 'volta', e.target.value)} />
                          {p.acima && <span className="block text-xs text-[var(--neg)]">até {fmtQtdC(i.em_poder)} no total</span>}
                        </td>
                        <td className="py-1.5 text-right font-mono">{p.fica > 0 ? fmtQtdC(p.fica) : '—'}</td>
                        <td className="py-1.5 text-right font-mono">{p.vendeu ? fmtBRL(p.cobrar) : '—'}</td>
                      </tr>
                    );
                  })}
                </tbody>
                <tfoot className="border-t border-[var(--border)] font-semibold">
                  <tr>
                    <td className="py-1.5">Total do acerto</td>
                    <td />
                    <td />
                    <td />
                    <td className="py-1.5 text-right font-mono">{fmtQtdC(T.ven)}</td>
                    <td className="py-1.5 text-right font-mono">{fmtQtdC(T.vol)}</td>
                    <td className="py-1.5 text-right font-mono">{fmtQtdC(T.fica)}</td>
                    <td className="py-1.5 text-right font-mono" data-contract="a-cobrar">{fmtBRL(T.vVen)}</td>
                  </tr>
                </tfoot>
              </table>
            </CardContent>
          </Card>

          <Card data-contract="conferencia">
            <CardHeader>
              <CardTitle>3 · Conferência</CardTitle>
              <CardDescription>Antes de fechar o acerto.</CardDescription>
            </CardHeader>
            <CardContent>
              <Stack gap={2} className="text-sm">
                {calc.erro && <p className="text-[var(--warn)]"><b>Quantidade acima do que está em poder.</b> {condicional ? 'Ficou + Voltou não passa do que o cliente levou.' : 'Vendeu + Volta não passa do que está com o revendedor.'}</p>}
                {nada ? (
                  <p className="text-[var(--neg)]"><b>Nada informado.</b> {condicional ? 'Informe o que voltou e o que ficou com o cliente.' : 'Informe quanto foi vendido e quanto volta.'}</p>
                ) : (
                  <p className="text-[var(--pos)]">
                    <b>Pronto para fechar o acerto.</b> {T.vol ? `${fmtQtdC(T.vol)} un voltam para ${depositoNome}. ` : ''}
                    {T.ven ? `${fmtQtdC(T.ven)} un vendidas geram cobrança de ${fmtBRL(T.vVen)}.` : 'Nada a cobrar.'}
                  </p>
                )}
                {!nada && T.fica > 0 && (
                  <p className="text-[var(--warn)]"><b>Ficam {fmtQtdC(T.fica)} un com {remessa.revendedor}.</b> A {tx.documento.toLowerCase()} {remessa.numero} continua aberta para o próximo acerto.</p>
                )}
                {!nada && T.fica <= 0 && (
                  <p className="text-[var(--pos)]"><b>A {tx.documento.toLowerCase()} {remessa.numero} será encerrada.</b> Tudo o que saiu foi vendido ou volta agora.</p>
                )}
                <p className="text-[var(--accent)]">
                  {emitirNfe && T.ven > 0 ? (
                    <><b>Sai NF-e de venda do que foi vendido.</b> A NF-e de venda (5.102) sai para {remessa.revendedor} com o vendido, pela venda do acerto; o que volta não tem nota.</>
                  ) : (
                    <><b>Sem documento fiscal.</b> O que volta só dá entrada no estoque; o vendido vira venda sem nota em nome do {tx.quem}.</>
                  )}
                </p>
              </Stack>
            </CardContent>
          </Card>
        </Stack>

        <Stack gap={4} className="h-fit">
          <Card data-contract="painel">
            <CardHeader>
              <CardTitle>{tx.acerto}</CardTitle>
              <CardDescription>{remessa.numero} · {remessa.revendedor}</CardDescription>
            </CardHeader>
            <CardContent>
              <Stack gap={3}>
                <div className="rounded-md border border-border bg-muted/40 p-3">
                  <span className="text-xs font-medium uppercase tracking-wide text-muted-foreground">A cobrar do {tx.quem}</span>
                  <b className="block font-mono text-2xl">{fmtBRL(T.vVen)}</b>
                  <small className="text-muted-foreground">{fmtQtdC(T.ven)} un vendidas</small>
                </div>
                <Inline justify="between" className="text-sm"><span>Volta ao estoque</span><span className="font-mono">{fmtQtdC(T.vol)} un · {fmtBRL(T.vVol)}</span></Inline>
                <Inline justify="between" className="text-sm"><span>{condicional ? 'Continua com o cliente' : 'Fica com o revendedor'}</span><span className="font-mono">{fmtQtdC(T.fica)} un</span></Inline>
                <Inline asChild align="start" className="text-sm">
                  <label htmlFor="emitir-nfe">
                    <Checkbox id="emitir-nfe" checked={emitirNfe} disabled={T.ven <= 0} onCheckedChange={(v) => setEmitirNfe(v === true)} />
                    <span>
                      Emitir NF-e de venda do vendido
                      <small className="block text-muted-foreground">Sem marcar, o vendido fica como venda sem nota. Marcada, a nota sai pela venda do acerto.</small>
                    </span>
                  </label>
                </Inline>
              </Stack>
            </CardContent>
          </Card>

          {T.vVen > 0 && (
            <Card data-contract="financeiro">
              <CardHeader>
                <CardTitle>Financeiro</CardTitle>
                <CardDescription>Cobrança do que foi vendido</CardDescription>
              </CardHeader>
              <CardContent>
                <Stack gap={2}>
                  <RadioGroup value={forma} onValueChange={setForma} aria-label="Forma de pagamento do acerto" className="gap-2">
                  {formas.map((f) => (
                    <Inline asChild key={f.value} align="start" className="text-sm">
                      <label htmlFor={`forma-${f.value}`}>
                        <RadioGroupItem id={`forma-${f.value}`} value={f.value} className="mt-1" />
                        <span>
                          {f.label}
                          {f.value === 'credito' && <span className="font-mono text-muted-foreground"> · saldo {fmtBRL(credito)}</span>}
                          <small className="block text-muted-foreground">{dicas[f.value]}</small>
                        </span>
                      </label>
                    </Inline>
                  ))}
                  </RadioGroup>
                  {(forma === 'prazo' || (forma === 'credito' && credito < T.vVen)) && (
                    <Stack gap={1} className="ml-6">
                      <Label htmlFor="venc">Vencimento</Label>
                      <Input id="venc" type="date" min={hoje} value={vencimento} onChange={(e) => setVencimento(e.target.value || vencimento)} />
                    </Stack>
                  )}
                  <div className="rounded-md border border-border p-2 text-sm" data-contract="efeito">
                    <b className="block">{ef1}</b>
                    <span className="text-muted-foreground">{ef2}</span>
                  </div>
                </Stack>
              </CardContent>
            </Card>
          )}

          <Card>
            <CardContent className="pt-6">
              <Stack gap={2}>
                <Inline justify="between" align="center">
                  <span className="text-xs uppercase tracking-wide text-muted-foreground">Acerto</span>
                  <b className="font-mono">{fmtBRL(T.vVen)}</b>
                </Inline>
                <Button type="button" size="lg" disabled={bloqueado} onClick={fechar}>
                  Fechar acerto
                </Button>
                <span className={`text-xs ${nada ? 'text-[var(--neg)]' : 'text-muted-foreground'}`}>
                  {nada ? (condicional ? 'Informe o que voltou e o que ficou.' : 'Informe o vendido e o que volta.') : 'Estoque e financeiro atualizados ao fechar.'}
                </span>
              </Stack>
            </CardContent>
          </Card>
        </Stack>
      </Grid>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
ConsignacaoAcerto.layout = (page: ReactNode) => {
  const { remessa, tipo } = dadosDaTela<Props>(page);
  const tx = textosDe(tipo);
  return (
    <AppShellV2
      title={`Acerto ${remessa.numero}`}
      breadcrumbItems={[{ label: 'Vendas' }, { label: tx.titulo, href: tx.base }, { label: 'Acerto' }]}
    >
      {page}
    </AppShellV2>
  );
};
