// US-RB-072 — o bloco Contrato da assinatura: o que está combinado, o que entra na próxima fatura e as ações.
// Sem nenhuma função ligada na empresa o bloco não aparece, e a assinatura fica como sempre foi.

import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Grid, Inline, Stack } from '@/Components/layout';
import AcaoDoContratoDialog from './AcaoDoContratoDialog';
import { acoesDoContrato, type PlanoDoContrato } from './acoesDoContrato';
import { chamar, dia, centavosEmReais, type Acao, type Valores } from './contrato';

interface Lancamento { id: number; tipo: 'item' | 'unico' | 'desconto' | 'credito'; descricao: string; centavos: number; percentual: number | null; restam: number | null; espera: boolean }

export interface Contrato {
  funcoes: Record<string, boolean>;
  mensalidade: number; status: string; proxima: string | null; licencas: number | null; teste_ate: string | null;
  vigencia_fim: string | null; renovacao: string | null; vigencia_meses: number | null; fidelidade_ate: string | null; multa_fidelidade: number; multa_fidelidade_percentual: string | null;
  cancelar_em: string | null; reajuste_indice: string | null; reajuste_em: string | null; pedido_do_cliente: string | null; nivel_atendimento: string | null;
  valores_futuros: Array<{ a_partir_de: string; valor_centavos: number; por_licenca?: boolean }>; ofertas: Array<{ em: string; oferta: string; aceita: boolean }>;
  reajuste_percentual: string | null; reajuste_teto: string | null; preco_por_licenca_centavos: number | null; pagador_contact_id: number | null; revenda_contact_id: number | null; revenda: string | null;
  repasse_percentual: string | null; vendedor_id: number | null; comissao_percentual: string | null; vendedores: Array<{ id: number; nome: string }>;
  arquivo: string | null; pagador: string | null; principal: number | null; lancamentos: Lancamento[]; planos: PlanoDoContrato[]; link_do_cliente: string | null;
}

const TIPO = { item: 'todo mês', unico: 'uma vez', desconto: 'desconto', credito: 'crédito' } as const;
const MENSAGENS = [['cobranca', 'Cobrança'], ['renovacao', 'Renovação'], ['reajuste', 'Reajuste'], ['ficar', 'Quer sair']] as const;

async function copiar(texto: string, aviso: string) {
  try {
    await navigator.clipboard.writeText(texto);
    toast.success(aviso);
  } catch {
    toast.error('Não foi possível copiar. Selecione e copie à mão.');
  }
}

export default function ContratoBloco({ subId, onMudou }: { subId: number; onMudou?: () => void }) {
  const [c, setC] = useState<Contrato | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [acao, setAcao] = useState<{ acao: Acao; iniciais?: Valores } | null>(null);
  const [texto, setTexto] = useState<string | null>(null);
  const [tipoDoTexto, setTipoDoTexto] = useState<string | null>(null);
  const [pensando, setPensando] = useState(false);

  const carregar = useCallback(async () => {
    const r = await chamar<Contrato>(`${subId}/contrato`);
    if (r.ok) setC(r.dados);
    setErro(r.ok ? null : r.msg);
  }, [subId]);

  useEffect(() => {
    setC(null);
    setTexto(null);
    void carregar();
  }, [carregar]);

  if (erro) return <p role="alert" className="text-xs text-destructive-fg">Contrato: {erro}</p>;
  if (!c?.funcoes || !Object.values(c.funcoes).some(Boolean)) return null;

  const cancelado = c.status === 'canceled';
  const todas = acoesDoContrato(c.planos, c);
  const abrir = (chave: string, iniciais?: Valores) => setAcao({ acao: todas[chave]!, iniciais });
  const visiveis = Object.values(todas).filter((a) => c.funcoes[a.funcao] && (a.chave === 'reabrir' ? cancelado
    : a.chave === 'desistir_do_cancelamento' ? !cancelado && c.cancelar_em !== null
      : a.chave === 'cancelar_no_fim' ? !cancelado && c.cancelar_em === null : !cancelado));
  const feito = () => { void carregar(); onMudou?.(); };

  async function lancamento(rota: 'aprovar' | 'encerrar_lancamento', id: number) {
    const r = await chamar(`${subId}/contrato/${rota}`, { lancamento: id });
    if (r.ok) { toast.success(r.dados?.msg ?? 'Feito.'); feito(); } else toast.error(r.msg);
  }

  async function anexar(arquivo: File) {
    const f = new FormData();
    f.append('arquivo', arquivo);
    const r = await chamar(`${subId}/contrato/arquivo`, f);
    if (r.ok) { toast.success(r.dados?.msg ?? 'Guardado.'); feito(); } else toast.error(r.msg);
  }

  async function mensagem(tipo: string, comIa = false) {
    setPensando(comIa);
    const r = await (comIa ? chamar<{ texto: string }>(`${subId}/contrato/mensagem/${tipo}/ia`, {}) : chamar<{ texto: string }>(`${subId}/contrato/mensagem/${tipo}`));
    setPensando(false);
    if (r.ok) { setTexto(r.dados?.texto ?? null); setTipoDoTexto(tipo); } else toast.error(r.msg);
  }

  const linhas: Array<[string, string | null]> = [
    ['Valor do contrato', centavosEmReais(c.mensalidade)],
    ['Licenças', c.licencas === null ? null : String(c.licencas)],
    ['Teste grátis até', dia(c.teste_ate) || null],
    ['Vai até', c.vigencia_fim && `${dia(c.vigencia_fim)}, ${c.renovacao === 'automatica' ? 'renova sozinho' : c.renovacao === 'encerra' ? 'não renova' : 'sem renovação definida'}`],
    ['Fidelidade até', c.fidelidade_ate && `${dia(c.fidelidade_ate)}${c.multa_fidelidade > 0 ? `, sair hoje custa ${centavosEmReais(c.multa_fidelidade)}` : ''}`],
    ['Reajuste', c.reajuste_em && `${dia(c.reajuste_em)}${c.reajuste_indice === 'ipca' ? ', IPCA' : c.reajuste_indice === 'igpm' ? ', IGP-M' : c.reajuste_percentual ? `, ${String(c.reajuste_percentual).replace('.', ',')}%` : ''}${c.reajuste_teto ? `, teto de ${String(c.reajuste_teto).replace('.', ',')}%` : ''}`],
    ['Cancela em', dia(c.cancelar_em) || null],
    ['Quem paga', c.pagador],
    ['Vendedor', c.vendedores.find((v) => v.id === c.vendedor_id)?.nome ?? null],
    ['Revenda', c.revenda],
    ['Contrato principal', c.principal === null ? null : `#${c.principal}`],
    ['Pedido do cliente', c.pedido_do_cliente],
    ['Atendimento', c.nivel_atendimento],
  ];

  return (
    <section aria-label="Contrato" data-contract="bloco-contrato" className="rounded-lg border border-border p-3">
      <Stack gap={3}>
        <h4 className="text-[11px] font-semibold uppercase tracking-wider text-foreground">Contrato</h4>
        <Grid asChild cols={2} gap={2}><dl className="text-xs">
          {linhas.filter(([, v]) => v).map(([rotulo, v]) => (
            <div key={rotulo} className="contents">
              <dt className="text-muted-foreground">{rotulo}</dt>
              <dd className="text-foreground">{v}</dd>
            </div>
          ))}
          {c.valores_futuros.map((f) => (
            <div key={f.a_partir_de} className="contents">
              <dt className="text-muted-foreground">A partir de {dia(f.a_partir_de)}</dt>
              <dd className="text-foreground">{centavosEmReais(f.valor_centavos)}{f.por_licenca ? ' por licença' : ''}</dd>
            </div>
          ))}
        </dl></Grid>

        {c.lancamentos.length > 0 && (
          <ul className="space-y-1.5 text-xs" aria-label="Lançamentos da próxima fatura">
            {c.lancamentos.map((l) => (
              <li key={l.id}>
                <Inline gap={2} className="justify-between">
                  <span className="min-w-0 text-foreground">
                    {l.descricao}
                    <span className="text-muted-foreground"> · {TIPO[l.tipo]}{l.restam !== null && l.restam > 1 ? `, ${l.restam} faturas` : ''}{l.espera ? ', espera aprovação' : ''}</span>
                  </span>
                  <Inline gap={2} className="shrink-0">
                    <span className="font-mono tabular-nums">{l.tipo === 'desconto' || l.tipo === 'credito' ? '-' : ''}{l.percentual !== null ? `${String(l.percentual).replace('.', ',')}%` : centavosEmReais(l.centavos)}</span>
                    {l.espera && <Button size="sm" variant="outline" className="h-6 px-2 text-[11px]" onClick={() => void lancamento('aprovar', l.id)}>Aprovar</Button>}
                    <Button size="sm" variant="ghost" className="h-6 px-2 text-[11px]" aria-label={`Encerrar ${l.descricao}`} onClick={() => void lancamento('encerrar_lancamento', l.id)}>Encerrar</Button>
                  </Inline>
                </Inline>
              </li>
            ))}
          </ul>
        )}

        <Inline gap={2} className="flex-wrap">
          {visiveis.map((a) => (
            <Button key={a.chave} size="sm" variant="outline" className="h-7 px-2 text-xs"
              onClick={() => abrir(a.chave, a.chave === 'combinar' ? { vigencia_fim: c.vigencia_fim, renovacao: c.renovacao, vigencia_meses: c.vigencia_meses, fidelidade_ate: c.fidelidade_ate,
                multa_fidelidade_percentual: c.multa_fidelidade_percentual, reajuste_indice: c.reajuste_indice, reajuste_em: c.reajuste_em, pedido_do_cliente: c.pedido_do_cliente,
                nivel_atendimento: c.nivel_atendimento, contrato_principal_id: c.principal, reajuste_percentual: c.reajuste_percentual, reajuste_teto: c.reajuste_teto,
                preco_por_licenca_centavos: c.preco_por_licenca_centavos, pagador_contact_id: c.pagador_contact_id, revenda_contact_id: c.revenda_contact_id, repasse_percentual: c.repasse_percentual,
                vendedor_id: c.vendedor_id === null ? null : String(c.vendedor_id), comissao_percentual: c.comissao_percentual } : undefined)}>
              {a.titulo}
            </Button>
          ))}
        </Inline>

        <Inline gap={3} className="flex-wrap text-xs">
          {c.arquivo && <a className="text-primary underline" href={`/recurring-billing/${subId}/contrato/arquivo`}>{c.arquivo}</a>}
          <label className="cursor-pointer text-primary underline">
            {c.arquivo ? 'Trocar contrato assinado' : 'Guardar contrato assinado'}
            <input type="file" accept=".pdf,.jpg,.jpeg,.png" className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; if (f) void anexar(f); e.target.value = ''; }} />
          </label>
          {c.link_do_cliente && (
            <button type="button" className="text-primary underline" onClick={() => void copiar(c.link_do_cliente!, 'Link do cliente copiado. Vale por 30 dias.')}>Copiar link do cliente</button>
          )}
          {c.link_do_cliente && (
            <a className="text-primary underline" href={c.link_do_cliente} target="_blank" rel="noreferrer">Ver a página do cliente</a>
          )}
        </Inline>

        <Inline gap={2} className="flex-wrap text-xs">
          <span className="text-muted-foreground">Preparar mensagem:</span>
          {MENSAGENS.map(([t, r]) => <button key={t} type="button" className="text-primary underline" onClick={() => void mensagem(t)}>{r}</button>)}
        </Inline>
        {texto && (
          <div className="rounded-md bg-muted p-2 text-xs text-foreground">
            <p className="whitespace-pre-line">{texto}</p>
            <Inline gap={2} className="mt-2">
              <Button size="sm" className="h-7 px-2 text-xs" onClick={() => void copiar(texto, 'Mensagem copiada. Nada foi enviado.')}>Copiar</Button>
              {c.funcoes.ia && tipoDoTexto && <Button size="sm" variant="outline" className="h-7 px-2 text-xs" disabled={pensando} onClick={() => void mensagem(tipoDoTexto, true)}>{pensando ? 'Escrevendo…' : 'Reescrever com IA'}</Button>}
              <Button size="sm" variant="ghost" className="h-7 px-2 text-xs" onClick={() => setTexto(null)}>Fechar</Button>
            </Inline>
          </div>
        )}
      </Stack>
      {acao && (
        <AcaoDoContratoDialog acao={acao.acao} iniciais={acao.iniciais} url={`${subId}/contrato/${acao.acao.chave}`} onClose={() => setAcao(null)} onFeito={feito} />
      )}
    </section>
  );
}
