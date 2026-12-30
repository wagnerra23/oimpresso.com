// Rota PÚBLICA sem login — cliente aceita o orçamento da gráfica ou pede ajuste (US-COMVIS-023)
// Charter: AceitePublico.charter.md · Casos: AceitePublico.casos.md
// Tier 0: a empresa vem do token (só o sha256 no banco), nunca da URL (ADR 0093)

import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Check, CheckCircle2, Download, FileText, MessageSquare } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline } from '@/Components/layout';
import { fmtDataBr } from '@/Lib/datetime-br';
import { totaisDaParte } from './_components/parteDoOrcamento';

interface Item {
  /** Só vem quando o cliente pode escolher as peças (US-COMVIS-030). */
  id?: number;
  descricao: string;
  largura_m: number;
  altura_m: number;
  quantidade: number;
  subtotal: number;
  // UC-CVACB-04: acabamentos da peça (ilhós, bainha, emenda...), já somados em valor_acabamentos.
  valor_acabamentos?: number;
  acabamentos?: Array<{ nome: string; valor: number }>;
  /** Letra caixa ou parte de veículo: preço por peça, sem medida (US-COMVIS-066). */
  por_peca?: boolean;
}

interface Orcamento {
  empresa: string;
  numero: string;
  data_emissao: string | null;
  data_validade: string | null;
  itens: Item[];
  subtotal: number;
  desconto: number;
  acabamentos?: number;
  extras: number;
  custo_instalacao: number;
  custo_entrega: number;
  total: number;
  situacao: 'aberto' | 'decidido' | 'vencido' | 'fora_da_validade' | 'indisponivel';
  decisao: 'aceito' | 'ajuste' | null;
  aceita_parte?: boolean;
  /** US-COMVIS-067 */
  por_conta_cliente?: string | null;
  opcoes?: { id: number; nome: string; total: number }[];
  opcao_id?: number | null;
  /** UC-CVACEP-15: o que esta página está mostrando; volta com a resposta e o servidor confere. */
  versao?: string;
  /** US-COMVIS-043: a empresa do cliente cadastrou quem pode aprovar. */
  pede_nome?: boolean;
  entregar_a?: string | null;
  entregar_endereco?: string | null;
  pedido_cliente?: string | null;
  /** UC-CVACEP-13: prazo, sinal e parcelas combinados. */
  data_prazo?: string | null;
  sinal_pct?: number;
  parcelas_dias?: number[];
  /** UC-CVACEP-14: depois do aceite, o que a OS espera do cliente. */
  proximos?: { arte: boolean; sinal: { pct: number; valor: number } | null } | null;
}

interface Props {
  token: string;
  orcamento: Orcamento;
  feito: string | null;
}

const brl = (v: number) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v);
const medida = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 3 });

/** "30", "30 e 60", "30, 60 e 90". */
const lista = (n: number[]) => (n.length < 2 ? String(n[0] ?? '') : `${n.slice(0, -1).join(', ')} e ${n[n.length - 1]}`);

const AVISO: Record<Exclude<Orcamento['situacao'], 'aberto'>, string> = {
  decidido: 'Este orçamento já foi respondido por este link.',
  vencido: 'Este link venceu. Peça um novo à gráfica.',
  fora_da_validade: 'A validade deste orçamento passou. Peça um novo à gráfica.',
  indisponivel: 'Este orçamento não está mais disponível.',
};

export default function AceitePublico({ token, orcamento, feito }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [pedindoAjuste, setPedindoAjuste] = useState(false);
  const aceite = useForm({});
  const todas = orcamento.itens.flatMap((i) => (i.id != null ? [i.id] : []));
  const [escolhidas, setEscolhidas] = useState<ReadonlySet<number>>(new Set(todas));
  const ajuste = useForm({ comentario: '' });
  const [quem, setQuem] = useState('');
  const [confirmando, setConfirmando] = useState(false);
  const ocupado = aceite.processing || ajuste.processing;
  const aberto = orcamento.situacao === 'aberto' && !feito;
  const escolhe = aberto && !!orcamento.aceita_parte;
  // Com todas marcadas valem os números gravados; com parte, a conta que o servidor confere antes de aceitar.
  const parte = escolhe && escolhidas.size < todas.length ? totaisDaParte(orcamento, escolhidas) : null;
  const total = parte?.total ?? orcamento.total;

  function aceitar() {
    aceite.transform(() => ({ ...(parte ? { itens: [...escolhidas], total_visto: parte.total } : {}), quem: quem.trim(), versao: orcamento.versao }));
    aceite.post(`/orcamento-cv/${token}/aceitar`, { preserveScroll: true });
  }

  const linhas: Array<[string, number]> = [
    // A soma dos valores mostrados acima: material e acabamento juntos, para o acabamento não parecer cobrado duas vezes.
    ['Peças com acabamento', (parte?.subtotal ?? orcamento.subtotal) + (parte?.acabamentos ?? orcamento.acabamentos ?? 0)],
    ['Instalação', orcamento.custo_instalacao],
    ['Entrega', orcamento.custo_entrega],
    ['Outros acréscimos', orcamento.extras],
    ['Desconto', -(parte?.desconto ?? orcamento.desconto)],
  ];

  const pctSinal = orcamento.sinal_pct ?? 0;
  const sinal = Math.round((Math.round(total * 100) * pctSinal) / 100) / 100;
  const parcelas = orcamento.parcelas_dias ?? [];
  const condicoes = [
    orcamento.data_prazo && `Entrega até ${fmtDataBr(orcamento.data_prazo)}.${pctSinal > 0 ? ' Se a arte ou o sinal demorar, o prazo anda os mesmos dias.' : ''}`,
    pctSinal > 0 && `Sinal de ${medida(pctSinal)}% para começar: ${brl(sinal)}.`,
    parcelas.length > 0 && `${pctSinal > 0 ? 'O que faltar' : 'Pagamento'} em ${lista(parcelas)} dias depois da entrega.`,
  ].filter((c): c is string => !!c);

  return (
    <Inline align="stretch" justify="center" gap={0} className="min-h-screen bg-muted/30 px-4 py-8">
      <Head title={`Orçamento ${orcamento.numero} · ${orcamento.empresa}`} />

      <main className="max-w-xl w-full space-y-4" data-contract="aceite-publico">
        <header className="text-center">
          <div className="inline-flex items-center justify-center size-12 rounded-full bg-primary/10 text-primary mb-3">
            <FileText className="size-6" aria-hidden="true" />
          </div>
          <p className="text-sm text-muted-foreground">{orcamento.empresa}</p>
          <h1 className="text-xl font-bold">Orçamento {orcamento.numero}</h1>
          {orcamento.pedido_cliente && <p className="text-sm text-muted-foreground">Seu pedido de compra: {orcamento.pedido_cliente}</p>}
          {(orcamento.entregar_a || orcamento.entregar_endereco) && <p className="text-sm text-muted-foreground">Entregar a {[orcamento.entregar_a, orcamento.entregar_endereco].filter(Boolean).join(', ')}</p>}
          {orcamento.data_validade && (
            <p className="text-sm text-muted-foreground mt-1">Válido até {fmtDataBr(orcamento.data_validade)}</p>
          )}
        </header>

        {feito && (
          <Alert data-contract="feito">
            <CheckCircle2 />
            <AlertTitle>Resposta enviada</AlertTitle>
            <AlertDescription>{feito}</AlertDescription>
          </Alert>
        )}
        {orcamento.proximos && (
          <section className="rounded-lg border bg-card p-5 shadow-sm" aria-labelledby="proximos-titulo" data-contract="proximos-passos">
            <h2 id="proximos-titulo" className="mb-2 font-semibold">Para o trabalho começar</h2>
            <ul className="list-disc space-y-1 pl-5 text-sm">
              {orcamento.proximos.arte && <li>Mande a arte para {orcamento.empresa}, ou aprove a que ela vai fazer.</li>}
              {orcamento.proximos.sinal && <li>Pague o sinal de {medida(orcamento.proximos.sinal.pct)}%: {brl(orcamento.proximos.sinal.valor)}. Combine a forma com {orcamento.empresa}.</li>}
            </ul>
          </section>
        )}
        {!feito && orcamento.situacao !== 'aberto' && !(orcamento.decisao === 'aceito' && orcamento.proximos) && (
          <Alert variant="destructive" data-contract="indisponivel">
            <AlertTriangle />
            <AlertTitle>Não dá para responder por este link</AlertTitle>
            <AlertDescription>{AVISO[orcamento.situacao]}</AlertDescription>
          </Alert>
        )}
        {errors.decisao && (
          <Alert variant="destructive">
            <AlertTriangle />
            <AlertDescription>{errors.decisao}</AlertDescription>
          </Alert>
        )}

        {aberto && (orcamento.opcoes?.length ?? 0) > 1 && (
          <section aria-label="Opções da proposta" data-contract="opcoes" className="space-y-2">
            <p className="text-sm text-muted-foreground">Esta proposta tem {orcamento.opcoes!.length} opções. Toque para comparar.</p>
            <Grid cols={1} gap={2} className="sm:grid-cols-3">
              {orcamento.opcoes!.map((o) => (
                <Button key={o.id} type="button" variant={o.id === orcamento.opcao_id ? 'default' : 'outline'} aria-pressed={o.id === orcamento.opcao_id} disabled={ocupado} className="h-auto flex-col items-start whitespace-normal py-3 text-left"
                  onClick={() => { if (o.id !== orcamento.opcao_id) { aceite.transform(() => ({ opcao: o.id })); aceite.post(`/orcamento-cv/${token}/opcao`, { preserveScroll: true, preserveState: false }); } }}>
                  <span className="font-semibold">{o.nome}</span><span className="tabular-nums">{brl(o.total)}</span>
                </Button>
              ))}
            </Grid>
          </section>
        )}

        <section className="bg-card rounded-lg border shadow-sm p-5" aria-labelledby="itens-titulo" data-contract="itens">
          <h2 id="itens-titulo" className="font-semibold text-sm uppercase text-muted-foreground tracking-wide mb-3">
            Itens
          </h2>
          {escolhe && <p className="mb-2 text-sm text-muted-foreground">Desmarque o que não quiser agora. A gráfica guarda o resto para depois.</p>}
          <ul className="divide-y">
            {orcamento.itens.map((item, i) => (
              <Inline asChild key={i} align="stretch" justify="between" gap={4} className="py-2 text-sm">
              <li>
                {escolhe && item.id != null && (
                  <Checkbox
                    className="mt-0.5"
                    aria-label={`Quero: ${item.descricao}`}
                    checked={escolhidas.has(item.id)}
                    onCheckedChange={(v) => {
                      const novo = new Set(escolhidas);
                      if (v === true) novo.add(item.id!);
                      else novo.delete(item.id!);
                      setEscolhidas(novo);
                    }}
                  />
                )}
                <div className={escolhe ? 'min-w-0 flex-1' : 'min-w-0'}>
                  <p className="font-medium break-words">{item.descricao}</p>
                  <p className="text-muted-foreground tabular-nums">
                    {item.por_peca ? '' : `${medida(item.largura_m)} × ${medida(item.altura_m)} m · `}{item.quantidade} un.
                  </p>
                  {(item.acabamentos ?? []).map((a, j) => (
                    <p key={j} className="text-muted-foreground tabular-nums" data-contract="acabamento-item">
                      + {a.nome}: {brl(a.valor)}
                    </p>
                  ))}
                </div>
                <span className="tabular-nums shrink-0">{brl(item.subtotal + (item.valor_acabamentos ?? 0))}</span>
              </li>
              </Inline>
            ))}
          </ul>

          <dl className="mt-3 pt-3 border-t space-y-1 text-sm">
            {linhas.filter(([, v]) => v !== 0).map(([rotulo, v]) => (
              <Inline key={rotulo} align="stretch" justify="between" gap={4}>
                <dt className="text-muted-foreground">{rotulo}</dt>
                <dd className="tabular-nums">{brl(v)}</dd>
              </Inline>
            ))}
            <Inline align="stretch" justify="between" gap={4} className="pt-2 border-t">
              <dt className="font-medium">Total</dt>
              <dd className="font-bold tabular-nums">{brl(total)}</dd>
            </Inline>
          </dl>
        </section>

        {condicoes.length > 0 && (
          <section className="bg-card rounded-lg border shadow-sm p-5" aria-labelledby="condicoes-titulo" data-contract="condicoes">
            <h2 id="condicoes-titulo" className="mb-1 text-sm font-semibold">Prazo e pagamento</h2>
            <ul className="space-y-1 text-sm">{condicoes.map((c) => <li key={c}>{c}</li>)}</ul>
          </section>
        )}

        {orcamento.por_conta_cliente && (
          <section className="bg-card rounded-lg border shadow-sm p-5" aria-labelledby="conta-titulo" data-contract="por-conta-do-cliente">
            <h2 id="conta-titulo" className="mb-1 text-sm font-semibold">Fica por sua conta</h2>
            <p className="whitespace-pre-wrap text-sm">{orcamento.por_conta_cliente}</p>
          </section>
        )}

        {aberto && !pedindoAjuste && !confirmando && (
          <Grid cols={2} gap={2} data-contract="acoes">
            <Button type="button" variant="outline" disabled={ocupado} onClick={() => setPedindoAjuste(true)}>
              <MessageSquare className="size-4 mr-1.5" aria-hidden="true" />
              Pedir ajuste
            </Button>
            <Button type="button" disabled={ocupado || (escolhe && escolhidas.size === 0)} onClick={() => setConfirmando(true)}>
              <Check className="size-4 mr-1.5" aria-hidden="true" />
              {parte ? `Aceitar ${escolhidas.size} de ${todas.length} peças` : 'Aceitar orçamento'}
            </Button>
          </Grid>
        )}

        {aberto && confirmando && (
          <form className="space-y-3 rounded-lg border bg-card p-5 shadow-sm" data-contract="quem-aprova" onSubmit={(e) => { e.preventDefault(); aceitar(); }}>
            <p className="text-sm">
              Você aceita {parte ? `${escolhidas.size} de ${todas.length} peças do` : 'o'} orçamento {orcamento.numero}, no total de <span className="font-semibold tabular-nums">{brl(total)}</span>. Depois de confirmar, mudança só falando com a gráfica.
            </p>
            <div className="space-y-1">
              <Label htmlFor="quem">Seu nome completo</Label>
              <Input id="quem" autoComplete="name" autoFocus maxLength={120} value={quem} onChange={(e) => setQuem(e.target.value)} />
              {orcamento.pede_nome && <p className="text-xs text-muted-foreground">Só pessoas autorizadas pela sua empresa podem aceitar.</p>}
            </div>
            <Grid cols={2} gap={2}>
              <Button type="button" variant="outline" disabled={ocupado} onClick={() => setConfirmando(false)}>Voltar</Button>
              <Button type="submit" disabled={ocupado || quem.trim() === ''}>{aceite.processing ? 'Enviando…' : 'Confirmar o aceite'}</Button>
            </Grid>
          </form>
        )}

        {aberto && pedindoAjuste && (
          <form
            className="bg-card rounded-lg border shadow-sm p-5 space-y-3"
            data-contract="ajuste"
            onSubmit={(e) => {
              e.preventDefault();
              ajuste.transform((d) => ({ ...d, versao: orcamento.versao }));
              ajuste.post(`/orcamento-cv/${token}/ajuste`, { preserveScroll: true });
            }}
          >
            <Label htmlFor="comentario">O que precisa mudar?</Label>
            <Textarea
              id="comentario"
              rows={4}
              maxLength={2000}
              value={ajuste.data.comentario}
              onChange={(e) => ajuste.setData('comentario', e.target.value)}
              aria-invalid={errors.comentario ? true : undefined}
              aria-describedby={errors.comentario ? 'comentario-erro' : undefined}
            />
            {errors.comentario && (
              <p id="comentario-erro" className="text-sm text-destructive">{errors.comentario}</p>
            )}
            <Grid cols={2} gap={2}>
              <Button type="button" variant="outline" disabled={ocupado} onClick={() => setPedindoAjuste(false)}>
                Voltar
              </Button>
              <Button type="submit" disabled={ocupado || ajuste.data.comentario.trim() === ''}>
                {ajuste.processing ? 'Enviando…' : 'Enviar pedido'}
              </Button>
            </Grid>
          </form>
        )}

        {/* UC-CVPDF-02: o mesmo orçamento em PDF, para guardar ou mandar a quem aprova. */}
        <Inline justify="center">
          <Button asChild variant="link" size="sm" data-contract="baixar-pdf">
            <a href={`/orcamento-cv/${token}/pdf`} target="_blank" rel="noreferrer">
              <Download className="size-4 mr-1.5" aria-hidden="true" />
              Baixar em PDF
            </a>
          </Button>
        </Inline>

        <p className="text-xs text-center text-muted-foreground">Link válido por 7 dias · oimpresso.com</p>
      </main>
    </Inline>
  );
}
