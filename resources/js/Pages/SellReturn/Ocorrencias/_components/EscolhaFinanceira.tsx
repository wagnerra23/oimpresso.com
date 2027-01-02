// Onda 3 · bloco "Financeiro" do registro de devolução de venda: as parcelas da venda, o "caixa"
// (prazo de edição da empresa) e o que fazer com o valor desta ocorrência — abater (desde
// 2026-12-09: parcela a pagar que o Financeiro agrupa com a da venda; a parcela da venda não muda),
// crédito com validade, vale-troca, parcela a
// pagar (forma e vencimento), estorno na adquirente (venda no cartão) ou cobrar normalmente (venda
// sem nota). Protótipo Devolução V3.2, `blocoFinanceiro`.
//
// REGRA MESTRE: a tela não decide valor. As opções e os bloqueios vêm do servidor
// (FinanceiroDaDevolucao::situacao). O servidor confere a escolha de novo ao concluir.

import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Badge } from '@/Components/ui/badge';
import { Inline, Stack } from '@/Components/layout';
import { fmtDataBr as fmtData, hojeLocal } from '@/Lib/datetime-br';
import { fmtBRL } from './ocorrencia';
import { parcelasEmAberto, previaDoAgrupamento } from './regrasDaEscolha';

export type OpcaoFinanceira = 'abater' | 'credito' | 'vale' | 'parcela' | 'estorno' | 'cobrar' | 'devolver';

export interface ParcelaDaVenda {
  titulo_id: number;
  numero: string;
  vencimento: string;
  valor: number;
  aberto: number;
  status: string;
  /** Número do agrupamento em que a parcela entrou: não foi paga, virou outra conta da lista (UC-DVREG-35). */
  agrupada_em?: string | null;
  boleto: boolean;
  boleto_a_reemitir: { valor_boleto: number; valor_aberto: number } | null;
}

/** DevolucaoVendaController@registrar → `financeiro` (FinanceiroDaDevolucao::situacao). */
export interface SituacaoFinanceira {
  opcoes: { valor: OpcaoFinanceira; rotulo: string; descricao: string; bloqueio: string | null }[];
  padrao: OpcaoFinanceira | null;
  parcelas: ParcelaDaVenda[];
  em_aberto: number;
  prazo: { aberto: boolean; dias: number | null; ate: string | null };
  cartao_estornavel: number;
  sem_nota: boolean;
  credito: { meses: number; vence_em: string };
  formas_parcela: { valor: string; rotulo: string }[];
  /** Chave `devolver_na_hora`: quanto da venda entrou em dinheiro e em que formas pode voltar. Nulo = desligada. */
  devolver?: { disponivel: number; formas: { valor: string; rotulo: string }[] } | null;
}

/** Parcela na prévia do servidor: o abatimento desta devolução em cada uma. */
export interface ParcelaNaPrevia {
  titulo_id: number;
  numero: string;
  vencimento: string;
  aberto: number;
  abate: number;
  depois: number;
  boleto: boolean;
}

export interface Escolha {
  opcao: OpcaoFinanceira | null;
  forma: string;
  vencimento: string;
  autorizacao: string;
  /** "Devolver o dinheiro agora": em que forma ele volta. */
  metodo: string;
  /** "Abater": de qual parcela a receber sai o abatimento (decisão 8). O servidor confere. */
  parcela: number | null;
}

interface Props {
  situacao: SituacaoFinanceira;
  escolha: Escolha;
  onChange: (e: Escolha) => void;
  /** Total desta ocorrência (prévia da tela; o servidor confere). */
  valor: number;
  receberAgora: boolean;
}

/** O que a escolha faz, em duas linhas (protótipo `efeitoFin`). */
function efeito(s: SituacaoFinanceira, e: Escolha, valor: number): [string, string] {
  const forma = s.formas_parcela.find((f) => f.valor === e.forma)?.rotulo ?? '';
  switch (e.opcao) {
    case 'cobrar':
      return ['Nada muda no contas a receber.', 'Use quando o valor do que voltou já está acertado na venda, por exemplo produto trocado ou avaria por conta do cliente.'];
    case 'credito':
      return [`Crédito de ${fmtBRL(valor)} para o cliente.`, `Aparece no caixa na próxima venda. Vence em ${fmtData(s.credito.vence_em)} (${s.credito.meses} meses).`];
    case 'vale':
      return [`Vale-troca de ${fmtBRL(valor)} no saldo do cliente.`, 'No pagamento da próxima venda, escolha Adiantamento. Não vence.'];
    case 'estorno':
      return [`Estorno de ${fmtBRL(valor)} na adquirente.`, `Pago no cartão nesta venda e ainda não estornado: ${fmtBRL(s.cartao_estornavel)}. Faça o estorno na maquininha ou no portal antes de concluir.`];
    case 'devolver': {
      const passa = valor > (s.devolver?.disponivel ?? 0) + 0.005;
      return passa
        ? [`Só ${fmtBRL(s.devolver?.disponivel ?? 0)} desta venda podem voltar em dinheiro.`, 'O resto foi pago com vale ou crédito, ou já voltou. Escolha crédito ou vale.']
        : [`Entregue ${fmtBRL(valor)} à cliente${e.metodo ? ` em ${s.devolver?.formas.find((f) => f.valor === e.metodo)?.rotulo ?? ''}` : ''}.`, 'Sai do seu caixa aberto. Com o caixa fechado, fica gravado na devolução e não entra em turno nenhum. Depois de concluir, não dá para cancelar.'];
    }
    case 'parcela':
      return [
        `Conta a pagar nova: ${fmtBRL(valor)}, vence em ${e.vencimento ? fmtData(e.vencimento) : '—'}.`,
        `${s.prazo.aberto ? '' : 'O caixa da venda continua fechado; a devolução entra no Financeiro de hoje. '}Forma: ${forma.toLowerCase()}.`,
      ];
    case 'abater': {
      // Decisão 8: o abatimento sai da parcela escolhida. Decisão 4 (2026-12-10): ao concluir, a
      // parcela a pagar já sai agrupada com ela (+aberto − valor), vencendo com ela; com boleto
      // registrado no banco, não agrupa sozinho (fica para o Financeiro).
      const primeira = `Parcela a pagar de ${fmtBRL(valor)} ao cliente, pela nota de entrada, agrupada com a parcela escolhida.`;
      const p = previaDoAgrupamento(parcelasEmAberto(s).find((x) => x.titulo_id === e.parcela), valor, hojeLocal());
      if (!p) return [primeira, 'Não há parcela em aberto para agrupar.'];
      if (p.comBoleto) {
        return [
          primeira,
          `A parcela ${p.numero} tem boleto registrado no banco, então não agrupa sozinho. O Financeiro agrupa depois de cancelar o boleto, senão o boleto antigo continua pagável.`,
        ];
      }
      const com = `Ao receber, agrupada com a parcela ${p.numero} (${fmtBRL(p.aberto)})`;
      const vence = p.vencimento ? `, vence em ${fmtData(p.vencimento).slice(0, 5)}` : '';
      if (p.saldo > 0.005) return [primeira, `${com}: fica ${fmtBRL(p.saldo)} a receber${vence}.`];
      if (p.saldo < -0.005) return [primeira, `${com}: sobra ${fmtBRL(-p.saldo)} a pagar ao cliente${vence}.`];
      return [primeira, `${com}: fica quitada, o cliente não paga mais nada por ela.`];
    }
    default:
      return ['Escolha o que fazer com o valor.', ''];
  }
}

export function EscolhaFinanceira({ situacao: s, escolha, onChange, valor, receberAgora }: Props) {
  const mudar = (parcial: Partial<Escolha>) => onChange({ ...escolha, ...parcial });
  const vivas = s.parcelas.filter((p) => !p.agrupada_em);
  const pagas = vivas.filter((p) => p.aberto <= 0.005).length;
  const situacaoTitulo = vivas.length === 0 ? null : pagas === vivas.length ? 'Pago' : pagas > 0 ? 'Parcial' : 'Em aberto';
  const [ef1, ef2] = efeito(s, escolha, valor);
  const abertas = parcelasEmAberto(s);

  /* Os campos de cada opção aparecem dentro dela: soltos no fim da lista, o "Abater da parcela" lia-se como se
     fosse da última opção, "Parcela de devolução a pagar" (UC-DVREG-32). */
  const camposDaOpcao = (
    <>
      {escolha.opcao === 'parcela' && (
        <Inline gap={2} className="ml-6" data-contract="parcela-campos">
          <Stack gap={1}>
            <Label htmlFor="fin-vencimento" className="text-xs">
              Vencimento
            </Label>
            <Input id="fin-vencimento" type="date" className="h-[35px]" min={hojeLocal()} value={escolha.vencimento} onChange={(ev) => mudar({ vencimento: ev.target.value })} />
          </Stack>
          <Stack gap={1}>
            <Label className="text-xs">Forma</Label>
            <Select value={escolha.forma} onValueChange={(v) => mudar({ forma: v })}>
              <SelectTrigger className="h-[35px] w-48" aria-label="Forma de pagamento da parcela">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {s.formas_parcela.map((f) => (
                  <SelectItem key={f.valor} value={f.valor}>
                    {f.rotulo}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Stack>
        </Inline>
      )}

      {escolha.opcao === 'abater' && abertas.length > 0 && (
        <Stack gap={1} className="ml-6" data-contract="abater-parcela">
          <Label className="text-xs">Abater da parcela (vencimento e valor)</Label>
          <Select value={escolha.parcela === null ? undefined : String(escolha.parcela)} onValueChange={(v) => mudar({ parcela: Number(v) })}>
            <SelectTrigger className="h-[35px] w-full max-w-80 whitespace-nowrap [&>span]:truncate" aria-label="Parcela de onde sai o abatimento">
              <SelectValue placeholder="Escolha a parcela" />
            </SelectTrigger>
            <SelectContent>
              {abertas.map((p) => (
                <SelectItem key={p.titulo_id} value={String(p.titulo_id)}>
                  {`${p.numero} · ${fmtData(p.vencimento)} · ${fmtBRL(p.aberto)}`}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </Stack>
      )}

      {escolha.opcao === 'devolver' && (
        <Stack gap={1} className="ml-6" data-contract="devolver-campos">
          <Label className="text-xs">Como o dinheiro volta</Label>
          <Select value={escolha.metodo} onValueChange={(v) => mudar({ metodo: v })}>
            <SelectTrigger className="h-[35px] w-56!" aria-label="Como o dinheiro volta à cliente">
              <SelectValue placeholder="Escolha" />
            </SelectTrigger>
            <SelectContent>
              {s.devolver?.formas.map((f) => (
                <SelectItem key={f.valor} value={f.valor}>
                  {f.rotulo}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </Stack>
      )}

      {escolha.opcao === 'estorno' && (
        <Stack gap={1} className="ml-6" data-contract="estorno-campos">
          <Label htmlFor="fin-autorizacao" className="text-xs">
            Código da autorização do estorno
          </Label>
          <Input id="fin-autorizacao" className="h-[35px] w-56" maxLength={60} value={escolha.autorizacao} onChange={(ev) => mudar({ autorizacao: ev.target.value })} />
        </Stack>
      )}
    </>
  );

  return (
    <Stack gap={3} className="text-sm" data-contract="escolha-financeira">
      {s.parcelas.length > 0 ? (
        <Stack gap={1} data-contract="parcelas">
          <Inline justify="between" className="items-center">
            <span className="text-xs text-muted-foreground">Conta a receber da venda</span>
            <Inline gap={1}>
              {situacaoTitulo && <Badge variant={situacaoTitulo === 'Pago' ? 'success' : 'warning'}>{situacaoTitulo}</Badge>}
              <Badge variant={s.prazo.aberto ? 'success' : 'danger'} data-contract="caixa">
                {s.prazo.aberto ? 'Caixa aberto' : `Caixa fechado ${s.prazo.ate ? fmtData(s.prazo.ate) : ''}`}
              </Badge>
            </Inline>
          </Inline>
          {s.parcelas.map((p) => (
            <Inline key={p.titulo_id} justify="between" className={`text-xs ${p.aberto <= 0.005 ? 'text-muted-foreground line-through' : ''}`}>
              <span className="font-mono">{p.numero}</span>
              <span>{fmtData(p.vencimento)}</span>
              <span className="font-mono">{fmtBRL(p.aberto)}</span>
              <span>{p.agrupada_em ? `agrupada em ${p.agrupada_em}` : p.aberto <= 0.005 ? 'paga' : 'em aberto'}</span>
            </Inline>
          ))}
        </Stack>
      ) : (
        <span className="text-xs text-muted-foreground">A venda não tem conta a receber no Financeiro.</span>
      )}

      <span className="text-[10.5px] font-semibold uppercase tracking-[.04em] text-[var(--text-dim)]">O que fazer com {fmtBRL(valor)}</span>
      <RadioGroup value={escolha.opcao ?? ''} onValueChange={(v) => mudar({ opcao: v as OpcaoFinanceira })} className="gap-2" aria-label="O que fazer com o valor da devolução">
        {s.opcoes.map((o) => (
          <Stack key={o.valor} gap={2} data-contract={`opcao-${o.valor}`}>
            <Inline gap={2} className="items-start">
              <RadioGroupItem id={`fin-${o.valor}`} value={o.valor} disabled={o.bloqueio !== null} />
              <Label htmlFor={`fin-${o.valor}`} className={`font-normal ${o.bloqueio ? 'text-muted-foreground' : ''}`}>
                {/* Um filho só: o Label do DS é flex e poria o título e a explicação lado a lado. */}
                <span className="text-sm">
                  {o.rotulo}
                  <span className="block text-xs text-muted-foreground">{o.bloqueio ?? o.descricao}</span>
                </span>
              </Label>
            </Inline>
            {escolha.opcao === o.valor && camposDaOpcao}
          </Stack>
        ))}
      </RadioGroup>

      <div className="rounded-md border border-[var(--border)] bg-[var(--bg-2)] p-2" data-contract="efeito">
        <strong className="block">{ef1}</strong>
        {ef2 && <span className="text-xs text-muted-foreground">{ef2}</span>}
        {!receberAgora && <span className="block text-xs text-muted-foreground">Sem a mercadoria, nada muda no Financeiro agora: a escolha vale quando ela for recebida.</span>}
      </div>
    </Stack>
  );
}
